<?php

declare(strict_types=1);

namespace FinTrack\Http\Controllers;

use FinTrack\Domain\Profile\PasswordService;
use FinTrack\Domain\Profile\ProfileService;
use FinTrack\Domain\Profile\ProfileValidationException;
use FinTrack\Http\Middleware\AuthMiddleware;
use FinTrack\Http\Middleware\ProfileSession;
use FinTrack\Http\Response;
use FinTrack\Http\Router;
use FinTrack\Support\HttpException;
use Throwable;

final class ProfileController
{
    public function __construct(
        private readonly ProfileService $profiles,
        private readonly PasswordService $passwords,
        private readonly AuthMiddleware $auth,
        private readonly ProfileSession $session
    ) {
    }

    public function registerRoutes(Router $router): void
    {
        $router->get('/profile', fn (array $p, array $c): Response => $this->show($c));
        $router->get('/profile/photo', fn (array $p, array $c): Response => $this->photo($c));
        $router->post('/profile/photo', fn (array $p, array $c): Response => $this->upload($c));
        $router->delete('/profile/photo', fn (array $p, array $c): Response => $this->remove($c));
        $router->post('/profile/photo/removal', fn (array $p, array $c): Response => $this->remove($c));
        $router->post('/profile/password', fn (array $p, array $c): Response => $this->password($c));
    }

    /** @param array<string, mixed> $context */
    private function show(array $context, ?ProfileValidationException $error = null): Response
    {
        $owner = $this->owner($context);
        $profile = $this->profiles->profile($owner);
        $session = $context['session'] ?? null;
        $csrfToken = is_array($session) ? ($session['csrf_token'] ?? null) : null;
        if (!is_string($csrfToken) || preg_match('/\A[a-f0-9]{64}\z/', $csrfToken) !== 1) {
            throw new HttpException(500, 'Request protection is unavailable.');
        }
        $query = $context['query'] ?? [];
        $cleanupPending = is_array($query) && ($query['photo_cleanup'] ?? null) === 'pending';
        $pageTitle = 'Profile';
        $currentPage = 'profile';
        $view = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . 'profile.php';
        $contentRenderer = static function () use ($view, $profile, $csrfToken, $error, $cleanupPending): void {
            require $view;
        };
        ob_start();
        try {
            require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'views' . DIRECTORY_SEPARATOR . 'layout.php';
            $content = (string) ob_get_clean();
        } catch (Throwable $exception) {
            ob_end_clean();
            throw $exception;
        }
        return new Response($error === null ? 200 : 422, [
            'Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff',
        ], $content);
    }

    /** @param array<string, mixed> $context */
    private function photo(array $context): Response
    {
        $photo = $this->profiles->photo($this->owner($context));
        return new Response(200, [
            'Content-Type' => $photo['mime_type'], 'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff', 'Content-Disposition' => 'inline',
        ], $photo['bytes']);
    }

    /** @param array<string, mixed> $context */
    private function upload(array $context): Response
    {
        $owner = $this->owner($context);
        $this->body($context, []);
        try {
            $files = $context['files'] ?? null;
            $file = is_array($files) ? ($files['photo'] ?? null) : null;
            if (!is_array($file) || ($file['error'] ?? null) !== UPLOAD_ERR_OK
                || !is_string($file['tmp_name'] ?? null) || !is_int($file['size'] ?? null)
                || $file['size'] < 1 || $file['size'] > 5242880 || !is_uploaded_file($file['tmp_name'])) {
                throw new ProfileValidationException('photo', 'Choose a JPEG, PNG, or WebP photo up to 5 MiB.');
            }
            $bytes = @file_get_contents($file['tmp_name']);
            if (!is_string($bytes)) {
                throw new ProfileValidationException('photo', 'The photo upload could not be read.');
            }
            return $this->photoRedirect($this->profiles->replace($owner, $bytes));
        } catch (ProfileValidationException $exception) {
            return $this->show($context, $exception);
        }
    }

    /** @param array<string, mixed> $context */
    private function remove(array $context): Response
    {
        $owner = $this->owner($context);
        $body = $this->body($context, ['confirm']);
        if (($body['confirm'] ?? null) !== '1' && ($body['confirm'] ?? null) !== true) {
            return $this->show($context, new ProfileValidationException('photo', 'Confirm photo removal.'));
        }
        return $this->photoRedirect($this->profiles->remove($owner));
    }

    /** @param array<string, mixed> $context */
    private function password(array $context): Response
    {
        $owner = $this->owner($context);
        $body = $this->body($context, ['current_password', 'new_password', 'confirm_password']);
        try {
            $this->passwords->change(
                $owner,
                $body['current_password'] ?? null,
                $body['new_password'] ?? null,
                $body['confirm_password'] ?? null
            );
        } catch (ProfileValidationException $exception) {
            return $this->show($context, $exception);
        }
        $this->session->invalidate();
        return new Response(303, ['Location' => '/login', 'Cache-Control' => 'no-store'], '');
    }

    private function photoRedirect(bool $cleanupComplete): Response
    {
        return new Response(303, [
            'Location' => $cleanupComplete ? '/profile' : '/profile?photo_cleanup=pending',
            'Cache-Control' => 'no-store',
        ], '');
    }

    /** @param array<string, mixed> $context */
    private function owner(array $context): string
    {
        $session = $context['session'] ?? null;
        if ($session !== null && !is_array($session)) {
            throw new HttpException(401, 'Authentication is required.');
        }
        return $this->auth->requireAuthenticatedUser($session);
    }

    /** @param array<string, mixed> $context
     *  @param list<string> $allowed
     *  @return array<string, mixed>
     */
    private function body(array $context, array $allowed): array
    {
        $body = $context['body'] ?? [];
        if (!is_array($body)) {
            throw new HttpException(400, 'The request body is invalid.');
        }
        unset($body['_csrf'], $body['csrf_token']);
        if (array_diff(array_keys($body), $allowed) !== []) {
            throw new HttpException(422, 'The request contains unsupported fields.');
        }
        return $body;
    }
}
