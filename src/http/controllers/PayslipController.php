<?php

declare(strict_types=1);

namespace FinTrack\Http\Controllers;

use FinTrack\Domain\Payslips\PayslipReviewService;
use FinTrack\Domain\Payslips\PayslipValidationException;
use FinTrack\Domain\Finance\SalaryValidationException;
use FinTrack\Http\Middleware\AuthMiddleware;
use FinTrack\Http\Response;
use FinTrack\Http\Router;
use FinTrack\Support\HttpException;
use Throwable;

final class PayslipController
{
    private const MAX_FILE_BYTES = 10 * 1024 * 1024;

    public function __construct(
        private readonly PayslipReviewService $service,
        private readonly bool $uploadsEnabled,
        private readonly AuthMiddleware $authMiddleware = new AuthMiddleware()
    ) {
    }

    public function registerRoutes(Router $router): void
    {
        $router->get('/payslips', fn (array $parameters, array $context): Response => $this->guarded(
            fn (): Response => $this->show($context)
        ));
        $router->post('/payslips', fn (array $parameters, array $context): Response => $this->guarded(
            fn (): Response => $this->upload($context)
        ));
        $router->get(
            '/payslips/{id}/review',
            fn (array $parameters, array $context): Response => $this->guarded(
                fn (): Response => $this->review($parameters['id'], $context)
            )
        );
        $router->put(
            '/payslips/{id}/review',
            fn (array $parameters, array $context): Response => $this->guarded(
                fn (): Response => $this->saveReview($parameters['id'], $context)
            )
        );
        $router->post(
            '/payslips/{id}/approval',
            fn (array $parameters, array $context): Response => $this->guarded(
                fn (): Response => $this->approve($parameters['id'], $context)
            )
        );
        $router->delete(
            '/payslips/{id}/source',
            fn (array $parameters, array $context): Response => $this->guarded(
                fn (): Response => $this->deleteSource($parameters['id'], $context)
            )
        );
    }

    /**
     * @param array<string, mixed> $context
     */
    private function show(array $context): Response
    {
        $this->ownerId($context);

        return $this->render(null, $this->csrfToken($context));
    }

    /**
     * @param array<string, mixed> $context
     */
    private function upload(array $context): Response
    {
        $ownerId = $this->ownerId($context);

        if (!$this->uploadsEnabled) {
            throw new HttpException(503, 'Payslip uploads are unavailable until local processing and cleanup are verified.');
        }

        $body = $this->requestBody($context);

        foreach (array_keys($body) as $key) {
            if ($key !== 'source_retention_choice') {
                throw new PayslipValidationException('request', 'The request contains an unsupported field.');
            }
        }

        $retentionChoice = $body['source_retention_choice'] ?? 'delete';

        if (!is_string($retentionChoice) || !in_array($retentionChoice, ['delete', 'retain'], true)) {
            throw new PayslipValidationException('source_retention_choice', 'Choose a valid original-retention option.');
        }

        $file = $this->uploadedPayslip($context);
        $review = $this->service->createFromUpload(
            $ownerId,
            $file['temporary_path'],
            $file['file_name'],
            $retentionChoice
        );

        return Response::json(['review' => $review->toArray()], 201, [
            'Location' => '/payslips/' . rawurlencode($review->id) . '/review',
        ]);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function review(string $reviewId, array $context): Response
    {
        $review = $this->service->getReview($this->ownerId($context), $reviewId);

        return $this->render($review, $this->csrfToken($context));
    }

    /**
     * @param array<string, mixed> $context
     */
    private function saveReview(string $reviewId, array $context): Response
    {
        $body = $this->requestBody($context);
        $this->assertAllowedKeys($body, ['corrections', 'reviewed_fields']);
        $corrections = $body['corrections'] ?? [];
        $reviewedFields = $body['reviewed_fields'] ?? [];

        if (!is_array($corrections) || !is_array($reviewedFields)) {
            throw new PayslipValidationException('review', 'The review corrections are invalid.');
        }

        $review = $this->service->saveReview(
            $this->ownerId($context),
            $reviewId,
            $corrections,
            $reviewedFields
        );

        return Response::json(['review' => $review->toArray()]);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function approve(string $reviewId, array $context): Response
    {
        $body = $this->requestBody($context);
        $this->assertAllowedKeys($body, ['confirmed']);
        $confirmed = ($body['confirmed'] ?? null) === true || ($body['confirmed'] ?? null) === '1';
        $result = $this->service->approve($this->ownerId($context), $reviewId, $confirmed);

        return Response::json([
            'income' => $result['income']->toArray(),
            'source_cleanup_pending' => $result['source_cleanup_pending'],
        ], $result['created'] ? 201 : 200);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function deleteSource(string $reviewId, array $context): Response
    {
        $this->service->deleteSource($this->ownerId($context), $reviewId);

        return new Response(204, [
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ], '');
    }

    /**
     * @param array<string, mixed> $context
     * @return array{temporary_path: string, file_name: string}
     */
    private function uploadedPayslip(array $context): array
    {
        $files = $context['files'] ?? [];
        $file = is_array($files) ? ($files['payslip'] ?? null) : null;

        if (!is_array($file)) {
            throw new PayslipValidationException('file', 'Choose a payslip PDF, JPEG, or PNG file.');
        }

        $error = $file['error'] ?? UPLOAD_ERR_NO_FILE;

        if (!is_int($error) || $error !== UPLOAD_ERR_OK) {
            throw new PayslipValidationException('file', 'The payslip upload did not complete.');
        }

        $temporaryPath = $file['tmp_name'] ?? null;
        $fileName = $file['name'] ?? null;
        $size = $file['size'] ?? null;

        if (
            !is_string($temporaryPath)
            || !is_string($fileName)
            || !is_int($size)
            || $size < 1
            || $size > self::MAX_FILE_BYTES
            || !is_uploaded_file($temporaryPath)
        ) {
            throw new PayslipValidationException('file', 'Choose a valid payslip up to 10 MB.');
        }

        return ['temporary_path' => $temporaryPath, 'file_name' => $fileName];
    }

    /**
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    private function requestBody(array $context): array
    {
        $body = $context['body'] ?? [];

        if (!is_array($body)) {
            throw new HttpException(400, 'The request body is invalid.');
        }

        unset($body['_csrf'], $body['csrf_token']);

        return $body;
    }

    /**
     * @param array<string, mixed> $context
     */
    private function ownerId(array $context): string
    {
        $session = $context['session'] ?? null;

        if ($session !== null && !is_array($session)) {
            throw new HttpException(401, 'Authentication is required.');
        }

        return $this->authMiddleware->requireAuthenticatedUser($session);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function csrfToken(array $context): string
    {
        $token = $context['csrf_token'] ?? ($context['session']['csrf_token'] ?? null);

        if (!is_string($token) || preg_match('/\A[a-f0-9]{64}\z/', $token) !== 1) {
            throw new HttpException(500, 'Request protection is unavailable.');
        }

        return $token;
    }

    private function guarded(callable $operation): Response
    {
        try {
            return $operation();
        } catch (PayslipValidationException|SalaryValidationException $exception) {
            return Response::json([
                'error' => [
                    'field' => $exception->field,
                    'message' => $exception->getMessage(),
                ],
            ], 422);
        }
    }

    /**
     * @param array<string, mixed> $body
     * @param list<string> $allowed
     */
    private function assertAllowedKeys(array $body, array $allowed): void
    {
        foreach (array_keys($body) as $key) {
            if (!is_string($key) || !in_array($key, $allowed, true)) {
                throw new PayslipValidationException('request', 'The request contains an unsupported field.');
            }
        }
    }

    /**
     * @param array<string, mixed>|null $review
     */
    private function render(?array $review, string $csrfToken): Response
    {
        $projectRoot = dirname(__DIR__, 3);
        $pageTitle = 'Payslip review';
        $currentPage = 'payslips';
        $uploadEnabled = $this->uploadsEnabled;
        $contentRenderer = static function () use (
            $projectRoot,
            $review,
            $csrfToken,
            $uploadEnabled
        ): void {
            require $projectRoot . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR
                . 'http' . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . 'payslip-review.php';
        };
        ob_start();

        try {
            require $projectRoot . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR
                . 'http' . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . 'layout.php';
            $content = (string) ob_get_clean();
        } catch (Throwable $exception) {
            ob_end_clean();
            throw $exception;
        }

        return new Response(200, [
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ], $content);
    }
}
