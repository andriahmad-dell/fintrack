<?php

declare(strict_types=1);

namespace FinTrack\Tests\Integration;

use DateTimeImmutable;
use DateTimeZone;
use FinTrack\Domain\Finance\SalaryService;
use FinTrack\Domain\Payslips\PayslipDocumentExtractorInterface;
use FinTrack\Domain\Payslips\PayslipDocumentText;
use FinTrack\Domain\Payslips\PayslipExtractionService;
use FinTrack\Domain\Payslips\PayslipFileService;
use FinTrack\Domain\Payslips\PayslipReviewService;
use FinTrack\Persistence\PayslipReviewRepository;
use FinTrack\Persistence\SalaryRepository;
use RuntimeException;

final class PayslipExpiryWorkflowTest extends PayslipMySqlTestCase
{
    private ?string $temporaryRoot = null;
    private ?string $uploadPath = null;

    protected function tearDown(): void
    {
        if ($this->uploadPath !== null && is_file($this->uploadPath)) {
            unlink($this->uploadPath);
        }

        if ($this->temporaryRoot !== null) {
            $this->removeDirectory($this->temporaryRoot);
        }

        parent::tearDown();
    }

    public function testOptedInOriginalExpiresThirtyDaysAfterApprovalAndCleanupIsIdempotent(): void
    {
        $ownerId = $this->createOwner('retention');
        $database = $this->requireDatabase();
        $now = new DateTimeImmutable(gmdate('Y-m-d H:i:s'), new DateTimeZone('UTC'));
        $clock = static function () use (&$now): DateTimeImmutable {
            return $now;
        };
        $this->temporaryRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR
            . 'fintrack-payslip-retention-' . bin2hex(random_bytes(12));
        $publicRoot = $this->temporaryRoot . DIRECTORY_SEPARATOR . 'public';
        $privateRoot = $this->temporaryRoot . DIRECTORY_SEPARATOR . 'private';

        if (!mkdir($publicRoot, 0700, true)) {
            throw new RuntimeException('Synthetic payslip retention directories could not be created.');
        }

        $files = new PayslipFileService($privateRoot, $publicRoot);
        $extractor = new class () implements PayslipDocumentExtractorInterface {
            public function extract(string $filePath, string $mimeType, string $workingDirectory): PayslipDocumentText
            {
                return new PayslipDocumentText(
                    "Employer: Synthetic retention employer\n"
                    . "Pay Period: 2098-05\n"
                    . "Take Home Pay: Rp 6,000,000",
                    [
                        'amount' => 95,
                        'earning_period' => 97,
                        'source_name' => 96,
                    ]
                );
            }
        };
        $salaryService = new SalaryService(new SalaryRepository($database));
        $service = new PayslipReviewService(
            new PayslipReviewRepository($database),
            $files,
            new PayslipExtractionService($extractor),
            $salaryService,
            $clock
        );
        $this->uploadPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR
            . 'fintrack-payslip-retention-input-' . bin2hex(random_bytes(12));
        $image = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j8n8AAAAASUVORK5CYII=',
            true
        );

        if (!is_string($image) || file_put_contents($this->uploadPath, $image) !== strlen($image)) {
            throw new RuntimeException('The synthetic retention payslip could not be created.');
        }

        $review = $service->createFromUpload(
            $ownerId,
            $this->uploadPath,
            'synthetic-retention.png',
            'retain'
        );
        $review = $service->saveReview($ownerId, $review->id, [], [
            'amount',
            'earning_period',
            'source_name',
        ]);
        $now = $now->modify('+1 hour');
        $approval = $service->approve($ownerId, $review->id, true);
        self::assertTrue($approval['created']);
        self::assertNotNull($review->sourceFileReference);
        self::assertFileExists($files->originalPath($review->sourceFileReference));
        $approved = $database->fetchOne(
            'SELECT source_status, source_file_reference, retention_expires_at, salary_record_id, '
            . 'file_name, extracted_fields, source_text_reference '
            . 'FROM payslip_reviews WHERE owner_id = :owner_id AND id = :review_id',
            ['owner_id' => $ownerId, 'review_id' => $review->id]
        );
        self::assertSame('retained', $approved['source_status']);
        self::assertSame($review->sourceFileReference, $approved['source_file_reference']);
        self::assertSame(
            $now->modify('+30 days')->format('Y-m-d H:i:s'),
            $approved['retention_expires_at']
        );
        self::assertSame($approval['income']->id, (string) $approved['salary_record_id']);
        self::assertNull($approved['file_name']);
        self::assertNull($approved['extracted_fields']);
        self::assertNull($approved['source_text_reference']);

        $originalPath = $files->originalPath($review->sourceFileReference);
        $now = $now->modify('+30 days -1 second');
        self::assertSame(0, $service->cleanupExpired()['examined']);
        self::assertFileExists($originalPath);
        $now = $now->modify('+1 second');
        $cleanup = $service->cleanupExpired();
        self::assertSame(1, $cleanup['examined']);
        self::assertSame(1, $cleanup['deleted']);
        self::assertFileDoesNotExist($originalPath);
        self::assertSame(0, $service->cleanupExpired()['examined']);

        $cleaned = $database->fetchOne(
            'SELECT source_status, source_file_reference, retention_expires_at, salary_record_id '
            . 'FROM payslip_reviews WHERE owner_id = :owner_id AND id = :review_id',
            ['owner_id' => $ownerId, 'review_id' => $review->id]
        );
        self::assertSame('deleted', $cleaned['source_status']);
        self::assertNull($cleaned['source_file_reference']);
        self::assertSame($approved['retention_expires_at'], $cleaned['retention_expires_at']);
        self::assertSame($approval['income']->id, (string) $cleaned['salary_record_id']);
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

            if (!unlink($entry->getPathname())) {
                throw new RuntimeException('A synthetic retention payslip file could not be removed.');
            }
        }

        if (!rmdir($path)) {
            throw new RuntimeException('A synthetic retention directory could not be removed.');
        }
    }
}
