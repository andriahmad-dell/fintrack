<?php

declare(strict_types=1);

namespace FinTrack\Tests\Contract;

use DateTimeImmutable;
use DateTimeZone;
use FinTrack\Domain\Finance\IncomeRecord;
use FinTrack\Domain\Payslips\PayslipReview;
use FinTrack\Domain\Payslips\PayslipReviewService;
use FinTrack\Http\Controllers\PayslipController;
use FinTrack\Http\Middleware\SecurityMiddleware;
use FinTrack\Http\Router;
use FinTrack\Support\ErrorHandler;
use FinTrack\Support\HttpException;
use PHPUnit\Framework\TestCase;

final class PayslipReviewContractTest extends TestCase
{
    private const OWNER_ID = '42';
    private const CSRF_TOKEN = 'f3a8152f40f8c66ad7955bed8b749e8a10c0e7b5f9c0f2e8d2f0e8b3a7d6f1c2';

    public function testUploadsAreExplicitlyDisabledUntilLocalAndProductionGatesAreVerified(): void
    {
        $service = $this->createMock(PayslipReviewService::class);
        $service->expects(self::never())->method('createFromUpload');

        $response = $this->router($service, false)->dispatch(
            'POST',
            '/payslips',
            $this->context([], [], ['payslip' => ['error' => UPLOAD_ERR_OK]])
        );

        self::assertSame(503, $response->status());
        self::assertStringContainsString('uploads are unavailable', $response->body());
    }

    public function testReviewContractReturnsOnlyReviewedOwnersDraftAndEvidence(): void
    {
        $service = $this->createMock(PayslipReviewService::class);
        $service->expects(self::once())
            ->method('getReview')
            ->with(self::OWNER_ID, '12')
            ->willReturn($this->reviewPayload());

        $response = $this->router($service)->dispatch(
            'GET',
            '/payslips/12/review',
            $this->context()
        );

        self::assertSame(200, $response->status());
        self::assertStringContainsString('Synthetic source evidence', $response->body());
        self::assertStringContainsString('I reviewed this value', $response->body());
        self::assertStringNotContainsString('source_file_reference', $response->body());
        self::assertStringNotContainsString('file_hash', $response->body());
        self::assertSame('no-store', $response->headers()['Cache-Control']);
    }

    public function testReviewReadAndEditRejectExpiredDraftsEvenBeforeCleanup(): void
    {
        $service = $this->createMock(PayslipReviewService::class);
        $service->expects(self::once())
            ->method('getReview')
            ->with(self::OWNER_ID, '12')
            ->willThrowException(new HttpException(410, 'The payslip review has expired.'));
        $service->expects(self::never())->method('saveReview');

        $response = $this->router($service)->dispatch(
            'GET',
            '/payslips/12/review',
            $this->context()
        );

        self::assertSame(410, $response->status());
        self::assertStringContainsString('expired', $response->body());
    }

    public function testCorrectionAndApprovalRejectExpiredDraftsBeforeCleanup(): void
    {
        $service = $this->createMock(PayslipReviewService::class);
        $service->expects(self::once())
            ->method('saveReview')
            ->with(self::OWNER_ID, '12', ['amount' => '8500000'], ['amount'])
            ->willThrowException(new HttpException(410, 'The payslip review has expired.'));
        $service->expects(self::once())
            ->method('approve')
            ->with(self::OWNER_ID, '12', true)
            ->willThrowException(new HttpException(410, 'The payslip review has expired.'));
        $router = $this->router($service);

        $correction = $router->dispatch(
            'PUT',
            '/payslips/12/review',
            $this->context([
                'corrections' => ['amount' => '8500000'],
                'reviewed_fields' => ['amount'],
            ])
        );
        $approval = $router->dispatch(
            'POST',
            '/payslips/12/approval',
            $this->context(['confirmed' => true])
        );

        self::assertSame(410, $correction->status());
        self::assertSame(410, $approval->status());
    }

    public function testCorrectionContractUsesAuthenticatedOwnerAndCannotApprove(): void
    {
        $corrections = ['amount' => '8500000'];
        $reviewedFields = ['amount'];
        $service = $this->createMock(PayslipReviewService::class);
        $service->expects(self::once())
            ->method('saveReview')
            ->with(self::OWNER_ID, '12', $corrections, $reviewedFields)
            ->willReturn($this->review());
        $service->expects(self::never())->method('approve');

        $response = $this->router($service)->dispatch(
            'PUT',
            '/payslips/12/review',
            $this->context([
                'corrections' => $corrections,
                'reviewed_fields' => $reviewedFields,
            ])
        );

        self::assertSame(200, $response->status());
        self::assertSame('needs_review', json_decode($response->body(), true, flags: JSON_THROW_ON_ERROR)['review']['state']);
    }

    public function testRepeatedApprovalReturnsSameSalaryWithOkAndNoSecondCreation(): void
    {
        $service = $this->createMock(PayslipReviewService::class);
        $service->expects(self::once())
            ->method('approve')
            ->with(self::OWNER_ID, '12', true)
            ->willReturn([
                'income' => $this->income(),
                'created' => false,
                'source_cleanup_pending' => false,
            ]);

        $response = $this->router($service)->dispatch(
            'POST',
            '/payslips/12/approval',
            $this->context(['confirmed' => true])
        );

        self::assertSame(200, $response->status());
        self::assertSame(
            '91',
            json_decode($response->body(), true, flags: JSON_THROW_ON_ERROR)['income']['id']
        );
    }

    public function testApprovalRequiresExplicitOwnerConfirmation(): void
    {
        $service = $this->createMock(PayslipReviewService::class);
        $service->expects(self::once())
            ->method('approve')
            ->with(self::OWNER_ID, '12', false)
            ->willThrowException(new HttpException(422, 'Confirm that you reviewed the payslip values.'));

        $response = $this->router($service)->dispatch(
            'POST',
            '/payslips/12/approval',
            $this->context(['confirmed' => false])
        );

        self::assertSame(422, $response->status());
    }

    public function testSourceDeletionReturnsNoContentForTheAuthenticatedOwner(): void
    {
        $service = $this->createMock(PayslipReviewService::class);
        $service->expects(self::once())->method('deleteSource')->with(self::OWNER_ID, '12');

        $response = $this->router($service)->dispatch(
            'DELETE',
            '/payslips/12/source',
            $this->context()
        );

        self::assertSame(204, $response->status());
        self::assertSame('', $response->body());
        self::assertSame('no-store', $response->headers()['Cache-Control']);
    }

    public function testSourceDeletionFailureIsReportedForRetry(): void
    {
        $service = $this->createMock(PayslipReviewService::class);
        $service->expects(self::once())
            ->method('deleteSource')
            ->with(self::OWNER_ID, '12')
            ->willThrowException(new HttpException(503, 'The payslip source could not be removed; cleanup will retry.'));

        $response = $this->router($service)->dispatch(
            'DELETE',
            '/payslips/12/source',
            $this->context()
        );

        self::assertSame(503, $response->status());
        self::assertStringContainsString('retry', $response->body());
    }

    private function router(PayslipReviewService $service, bool $uploadsEnabled = true): Router
    {
        $router = new Router(new ErrorHandler(static function (): void {
        }), new SecurityMiddleware());
        (new PayslipController($service, $uploadsEnabled))->registerRoutes($router);

        return $router;
    }

    /**
     * @param array<string, mixed> $body
     * @param array<string, mixed> $query
     * @param array<string, mixed> $files
     * @return array<string, mixed>
     */
    private function context(array $body = [], array $query = [], array $files = []): array
    {
        $body['_csrf'] = self::CSRF_TOKEN;

        return [
            'session' => ['user_id' => self::OWNER_ID, 'csrf_token' => self::CSRF_TOKEN],
            'csrf_token' => self::CSRF_TOKEN,
            'csrf_request_token' => self::CSRF_TOKEN,
            'body' => $body,
            'query' => $query,
            'files' => $files,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function reviewPayload(): array
    {
        return [
            'id' => '12',
            'state' => 'needs_review',
            'extraction_status' => 'extracted',
            'approval_status' => 'pending',
            'source_status' => 'temporary',
            'draft_expires_at' => '2026-01-02 12:00:00',
            'approved_at' => null,
            'retention_expires_at' => null,
            'salary_record_id' => null,
            'extracted_fields' => ['amount' => '8500000', 'earning_period' => '2026-04'],
            'line_items' => [],
            'reviewed_fields' => [],
            'confidence_by_field' => [],
            'unknown_fields' => [],
            'corrections' => [],
            'source_text' => 'Synthetic source evidence',
            'native_ocr_word_confidence' => [],
        ];
    }

    private function review(): PayslipReview
    {
        return new PayslipReview(
            id: '12',
            ownerId: self::OWNER_ID,
            salaryRecordId: null,
            fileName: 'synthetic.pdf',
            fileHash: str_repeat('a', 64),
            sourceFileReference: str_repeat('b', 64),
            sourceRetentionChoice: 'delete',
            extractionStatus: 'extracted',
            extractedFields: ['amount' => '8500000', 'earning_period' => '2026-04'],
            lineItems: [],
            reviewedFields: [],
            confidenceByField: [],
            unknownFields: [],
            corrections: [],
            approvalStatus: 'pending',
            sourceStatus: 'temporary',
            sourceTextReference: str_repeat('c', 64),
            createdAt: new DateTimeImmutable('2026-01-01 12:00:00', new DateTimeZone('UTC')),
            draftExpiresAt: new DateTimeImmutable('2026-01-02 12:00:00', new DateTimeZone('UTC')),
            approvedAt: null,
            retentionExpiresAt: null
        );
    }

    private function income(): IncomeRecord
    {
        return new IncomeRecord(
            id: '91',
            ownerId: self::OWNER_ID,
            incomeType: 'salary',
            sourceId: null,
            amount: '8500000',
            earningPeriod: '2026-04',
            receivedDate: null,
            sourceName: 'Synthetic employer',
            notes: null,
            fiscalYear: null,
            fiscalQuarter: null,
            transactionId: null,
            seedSourceKey: null,
            seedPayloadHash: null,
            components: []
        );
    }
}
