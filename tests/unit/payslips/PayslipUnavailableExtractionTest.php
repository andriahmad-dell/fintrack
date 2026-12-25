<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Payslips;

use DateTimeImmutable;
use DateTimeZone;
use FinTrack\Domain\Finance\SalaryService;
use FinTrack\Domain\Payslips\PayslipDocumentExtractorInterface;
use FinTrack\Domain\Payslips\PayslipDocumentText;
use FinTrack\Domain\Payslips\PayslipExtractionFailedException;
use FinTrack\Domain\Payslips\PayslipExtractionService;
use FinTrack\Domain\Payslips\PayslipExtractionUnavailableException;
use FinTrack\Domain\Payslips\PayslipFileService;
use FinTrack\Domain\Payslips\LocalPayslipDocumentExtractor;
use FinTrack\Domain\Payslips\PayslipReview;
use FinTrack\Domain\Payslips\PayslipReviewService;
use FinTrack\Persistence\PayslipReviewRepository;
use PHPUnit\Framework\TestCase;

final class PayslipUnavailableExtractionTest extends TestCase
{
    private string $root;
    private string $uploadPath;
    private string $sourceReference = '';

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fintrack-payslip-unavailable-' . bin2hex(random_bytes(12));
        $this->uploadPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fintrack-payslip-input-' . bin2hex(random_bytes(12));
        mkdir($this->root . DIRECTORY_SEPARATOR . 'public', 0700, true);
        file_put_contents(
            $this->uploadPath,
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j8n8AAAAASUVORK5CYII=', true)
        );
    }

    protected function tearDown(): void
    {
        if ($this->sourceReference !== '') {
            (new PayslipFileService(
                $this->root . DIRECTORY_SEPARATOR . 'private',
                $this->root . DIRECTORY_SEPARATOR . 'public'
            ))->deleteSourceMaterial($this->sourceReference);
        }

        if (is_file($this->uploadPath)) {
            unlink($this->uploadPath);
        }

        $this->removeDirectory($this->root);
    }

    public function testUnavailableLocalExtractionSavesNoSalaryAndDoesNotBlockManualEntry(): void
    {
        $this->assertNoSalarySavedAfterExtractionFailure(
            new PayslipExtractionUnavailableException('Local extraction is unavailable.'),
            'unavailable'
        );
    }

    public function testFailedLocalExtractionSavesNoSalaryAndDoesNotBlockManualEntry(): void
    {
        $this->assertNoSalarySavedAfterExtractionFailure(
            new PayslipExtractionFailedException('Local extraction failed.'),
            'failed'
        );
    }

    public function testLocalOcrFailsClosedWithoutAConfiguredBinary(): void
    {
        $extractor = new LocalPayslipDocumentExtractor(
            $this->root . DIRECTORY_SEPARATOR . 'missing-tesseract.exe',
            $this->root . DIRECTORY_SEPARATOR . 'missing-pdftoppm.exe'
        );

        $this->expectException(PayslipExtractionUnavailableException::class);
        $extractor->extract($this->uploadPath, 'image/png', $this->root);
    }

    private function assertNoSalarySavedAfterExtractionFailure(
        \Throwable $failure,
        string $expectedStatus
    ): void {
        $repository = $this->getMockBuilder(PayslipReviewRepository::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['create', 'saveExtraction'])
            ->getMock();
        $repository->expects(self::once())
            ->method('create')
            ->willReturnCallback(function (
                string $ownerId,
                string $fileName,
                string $fileHash,
                string $sourceFileReference,
                string $retentionChoice,
                DateTimeImmutable $now
            ): PayslipReview {
                self::assertSame('42', $ownerId);
                self::assertSame('synthetic.png', $fileName);
                self::assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $fileHash);
                self::assertSame('delete', $retentionChoice);
                $this->sourceReference = $sourceFileReference;

                return $this->review($sourceFileReference, 'uploaded');
            });
        $repository->expects(self::once())
            ->method('saveExtraction')
            ->willReturnCallback(function (
                string $ownerId,
                string $reviewId,
                string $status,
                array $fields,
                array $lineItems,
                array $scores,
                array $unknownFields,
                ?string $sourceTextReference,
                DateTimeImmutable $now
            ) use ($expectedStatus): PayslipReview {
                self::assertSame(['42', '12', $expectedStatus], [$ownerId, $reviewId, $status]);
                self::assertSame([], $fields);
                self::assertSame([], $lineItems);
                self::assertSame([], $scores);
                self::assertNull($sourceTextReference);

                return $this->review($this->sourceReference, $expectedStatus, $unknownFields);
            });
        $salaryService = $this->createMock(SalaryService::class);
        $salaryService->expects(self::never())->method('createWithinTransaction');
        $extractor = new class ($failure) implements PayslipDocumentExtractorInterface {
            public function __construct(private readonly \Throwable $failure)
            {
            }

            public function extract(string $filePath, string $mimeType, string $workingDirectory): PayslipDocumentText
            {
                throw $this->failure;
            }
        };
        $now = new DateTimeImmutable('2026-01-01 12:00:00', new DateTimeZone('UTC'));
        $files = new PayslipFileService(
            $this->root . DIRECTORY_SEPARATOR . 'private',
            $this->root . DIRECTORY_SEPARATOR . 'public'
        );
        $service = new PayslipReviewService(
            $repository,
            $files,
            new PayslipExtractionService($extractor),
            $salaryService,
            static fn (): DateTimeImmutable => $now
        );

        $review = $service->createFromUpload('42', $this->uploadPath, 'synthetic.png', 'delete');

        self::assertSame('extraction_' . $expectedStatus, $review->visibleState());
        self::assertSame('pending', $review->approvalStatus);
        self::assertNull($review->salaryRecordId);
        self::assertSame('temporary', $review->sourceStatus);
    }

    private function review(string $sourceReference, string $status, array $unknownFields = []): PayslipReview
    {
        return new PayslipReview(
            id: '12',
            ownerId: '42',
            salaryRecordId: null,
            fileName: $status === 'uploaded' ? 'synthetic.png' : null,
            fileHash: null,
            sourceFileReference: $sourceReference,
            sourceRetentionChoice: 'delete',
            extractionStatus: $status,
            extractedFields: [],
            lineItems: [],
            reviewedFields: [],
            confidenceByField: [],
            unknownFields: $unknownFields,
            corrections: [],
            approvalStatus: 'pending',
            sourceStatus: 'temporary',
            sourceTextReference: null,
            createdAt: new DateTimeImmutable('2026-01-01 12:00:00', new DateTimeZone('UTC')),
            draftExpiresAt: new DateTimeImmutable('2026-01-02 12:00:00', new DateTimeZone('UTC')),
            approvedAt: null,
            retentionExpiresAt: null
        );
    }

    private function removeDirectory(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }

        foreach (new \DirectoryIterator($path) as $entry) {
            if ($entry->isDot()) {
                continue;
            }

            if ($entry->isDir() && !$entry->isLink()) {
                $this->removeDirectory($entry->getPathname());
                continue;
            }

            unlink($entry->getPathname());
        }

        rmdir($path);
    }
}
