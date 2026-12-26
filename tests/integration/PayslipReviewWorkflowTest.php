<?php

declare(strict_types=1);

namespace FinTrack\Tests\Integration;

use FinTrack\Domain\Finance\SalaryService;
use FinTrack\Domain\Payslips\PayslipDocumentExtractorInterface;
use FinTrack\Domain\Payslips\PayslipDocumentText;
use FinTrack\Domain\Payslips\PayslipExtractionService;
use FinTrack\Domain\Payslips\PayslipFileService;
use FinTrack\Domain\Payslips\PayslipReviewService;
use FinTrack\Persistence\PayslipReviewRepository;
use FinTrack\Persistence\SalaryRepository;
use FinTrack\Support\HttpException;
use RuntimeException;

final class PayslipReviewWorkflowTest extends PayslipMySqlTestCase
{
    private ?string $temporaryRoot = null;
    /**
     * @var list<string>
     */
    private array $uploadPaths = [];

    protected function tearDown(): void
    {
        foreach ($this->uploadPaths as $uploadPath) {
            if (is_file($uploadPath)) {
                unlink($uploadPath);
            }
        }

        if ($this->temporaryRoot !== null) {
            $this->removeDirectory($this->temporaryRoot);
        }

        parent::tearDown();
    }

    public function testManualSalaryReviewApprovalExpiryScrubbingAndOwnerIsolation(): void
    {
        $database = $this->requireDatabase();
        $ownerA = $this->createOwner('owner-a');
        $ownerB = $this->createOwner('owner-b');
        $salaryService = new SalaryService(new SalaryRepository($database));
        $manualSalary = $salaryService->create($ownerA, [
            'amount' => '1200000',
            'earning_period' => '2098-04',
            'received_date' => '2098-04-25',
            'source_name' => 'Synthetic manual salary',
        ]);
        self::assertSame('1200000', $manualSalary->amount);

        [$files, $service] = $this->service($salaryService);
        $review = $service->createFromUpload($ownerA, $this->syntheticUpload(), 'synthetic-owner-a.png', 'delete');
        $this->assertIncomeCount($ownerA, 1);
        $this->assertNoSalaryLink($ownerA, $review->id);

        $beforeDeniedWrite = $this->reviewPayloadRow($ownerA, $review->id);
        self::assertSame(404, $this->deniedStatus(
            fn () => $service->getReview($ownerB, $review->id)
        ));
        self::assertSame(404, $this->deniedStatus(
            fn () => $service->saveReview($ownerB, $review->id, ['amount' => '1'], ['amount'])
        ));
        self::assertSame(404, $this->deniedStatus(
            fn () => $service->approve($ownerB, $review->id, true)
        ));
        self::assertSame(404, $this->deniedStatus(
            fn () => $service->deleteSource($ownerB, $review->id)
        ));
        self::assertSame($beforeDeniedWrite, $this->reviewPayloadRow($ownerA, $review->id));
        $this->assertIncomeCount($ownerA, 1);

        $fields = $service->getReview($ownerA, $review->id);
        self::assertSame(
            "Employer: Synthetic employer\n"
            . "Pay Period: 2098-04\n"
            . "Take Home Pay: Rp 8,500,000\n"
            . "Base salary: Rp 10,000,000",
            $fields['source_text']
        );
        $service->saveReview($ownerA, $review->id, [
            'amount' => '8750000',
            'components' => [[
                'component_type' => 'Base salary',
                'amount' => '10250000',
            ]],
        ], [
            'amount',
            'earning_period',
            'source_name',
            'components.0.component_type',
            'components.0.amount',
        ]);
        $this->assertIncomeCount($ownerA, 1);

        $approval = $service->approve($ownerA, $review->id, true);
        self::assertTrue($approval['created']);
        self::assertSame('8750000', $approval['income']->amount);
        self::assertCount(1, $approval['income']->components);
        self::assertSame('10250000', $approval['income']->components[0]->amount);
        self::assertFalse($approval['source_cleanup_pending']);
        $this->assertIncomeCount($ownerA, 2);

        $scrubbed = $this->reviewPayloadRow($ownerA, $review->id);
        foreach ([
            'file_name',
            'file_hash',
            'extracted_fields',
            'line_items',
            'reviewed_fields',
            'confidence_by_field',
            'unknown_fields',
            'corrections',
            'source_text_reference',
        ] as $column) {
            self::assertNull($scrubbed[$column], 'Approved review retained ' . $column . '.');
        }
        self::assertSame('approved', $scrubbed['approval_status']);
        self::assertSame('deleted', $scrubbed['source_status']);
        self::assertNull($scrubbed['source_file_reference']);
        self::assertSame($approval['income']->id, (string) $scrubbed['salary_record_id']);

        $beforeSalary = $salaryService->findByOwnerAndId($ownerA, $approval['income']->id)?->toArray();
        $component = ['component_type' => 'Synthetic bonus', 'amount' => '100'];
        self::assertSame(409, $this->deniedStatus(
            fn () => $salaryService->addComponent($ownerA, $approval['income']->id, $component)
        ));
        self::assertSame(404, $this->deniedStatus(
            fn () => $salaryService->addComponent($ownerB, $approval['income']->id, $component)
        ));
        self::assertSame($beforeSalary, $salaryService->findByOwnerAndId($ownerA, $approval['income']->id)?->toArray());
        self::assertSame($scrubbed, $this->reviewPayloadRow($ownerA, $review->id));
        $manualWithComponent = $salaryService->addComponent($ownerA, $manualSalary->id, $component);
        self::assertCount(1, $manualWithComponent->components);

        $retry = $service->approve($ownerA, $review->id, true);
        self::assertFalse($retry['created']);
        self::assertSame($approval['income']->id, $retry['income']->id);
        $this->assertIncomeCount($ownerA, 2);

        $expiredReview = $service->createFromUpload(
            $ownerB,
            $this->syntheticUpload(),
            'synthetic-late-cleanup.png',
            'delete'
        );
        $database->execute(
            'UPDATE payslip_reviews SET created_at = :created_at, draft_expires_at = :deadline '
            . 'WHERE owner_id = :owner_id AND id = :review_id',
            [
                'deadline' => gmdate('Y-m-d H:i:s', time() - 1),
                'created_at' => gmdate('Y-m-d H:i:s', time() - 25 * 60 * 60),
                'owner_id' => $ownerB,
                'review_id' => $expiredReview->id,
            ]
        );
        self::assertSame(410, $this->deniedStatus(
            fn () => $service->getReview($ownerB, $expiredReview->id)
        ));
        $expired = $this->reviewPayloadRow($ownerB, $expiredReview->id);
        self::assertSame('expired', $expired['approval_status']);
        self::assertNull($expired['salary_record_id']);
        foreach ([
            'file_name',
            'file_hash',
            'extracted_fields',
            'line_items',
            'reviewed_fields',
            'confidence_by_field',
            'unknown_fields',
            'corrections',
            'source_text_reference',
        ] as $column) {
            self::assertNull($expired[$column], 'Expired review retained ' . $column . '.');
        }
        self::assertNotNull($expiredReview->sourceFileReference);
        self::assertFileExists($files->originalPath($expiredReview->sourceFileReference));

        $cleanup = $service->cleanupExpired();
        self::assertSame(1, $cleanup['examined']);
        self::assertSame(1, $cleanup['deleted']);
        $cleaned = $this->reviewPayloadRow($ownerB, $expiredReview->id);
        self::assertSame('deleted', $cleaned['source_status']);
        self::assertNull($cleaned['source_file_reference']);
    }

    /**
     * @return array{PayslipFileService, PayslipReviewService}
     */
    private function service(SalaryService $salaryService): array
    {
        $database = $this->requireDatabase();
        $this->temporaryRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR
            . 'fintrack-payslip-workflow-' . bin2hex(random_bytes(12));
        $publicRoot = $this->temporaryRoot . DIRECTORY_SEPARATOR . 'public';
        $privateRoot = $this->temporaryRoot . DIRECTORY_SEPARATOR . 'private';

        if (!mkdir($publicRoot, 0700, true)) {
            throw new RuntimeException('Synthetic payslip test directories could not be created.');
        }

        $files = new PayslipFileService($privateRoot, $publicRoot);
        $extractor = new class () implements PayslipDocumentExtractorInterface {
            public function extract(string $filePath, string $mimeType, string $workingDirectory): PayslipDocumentText
            {
                return new PayslipDocumentText(
                    "Employer: Synthetic employer\n"
                    . "Pay Period: 2098-04\n"
                    . "Take Home Pay: Rp 8,500,000\n"
                    . "Base salary: Rp 10,000,000",
                    [
                        'amount' => 96.0,
                        'earning_period' => 97.0,
                        'source_name' => 95.0,
                        'components.0.amount' => 93.0,
                    ]
                );
            }
        };
        $service = new PayslipReviewService(
            new PayslipReviewRepository($database),
            $files,
            new PayslipExtractionService($extractor),
            $salaryService
        );

        return [$files, $service];
    }

    private function syntheticUpload(): string
    {
        $uploadPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR
            . 'fintrack-payslip-upload-' . bin2hex(random_bytes(12));
        $this->uploadPaths[] = $uploadPath;
        $bytes = base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j8n8AAAAASUVORK5CYII=',
            true
        );

        if (!is_string($bytes) || file_put_contents($uploadPath, $bytes) !== strlen($bytes)) {
            throw new RuntimeException('The synthetic payslip image could not be created.');
        }

        return $uploadPath;
    }

    private function assertIncomeCount(string $ownerId, int $expected): void
    {
        $row = $this->requireDatabase()->fetchOne(
            'SELECT COUNT(*) AS record_count FROM income_records WHERE owner_id = :owner_id',
            ['owner_id' => $ownerId]
        );

        self::assertSame($expected, (int) ($row['record_count'] ?? -1));
    }

    private function assertNoSalaryLink(string $ownerId, string $reviewId): void
    {
        $row = $this->requireDatabase()->fetchOne(
            'SELECT salary_record_id FROM payslip_reviews WHERE owner_id = :owner_id AND id = :review_id',
            ['owner_id' => $ownerId, 'review_id' => $reviewId]
        );

        self::assertNotNull($row);
        self::assertNull($row['salary_record_id']);
    }

    /**
     * @return array<string, mixed>
     */
    private function reviewPayloadRow(string $ownerId, string $reviewId): array
    {
        $row = $this->requireDatabase()->fetchOne(
            'SELECT * FROM payslip_reviews WHERE owner_id = :owner_id AND id = :review_id',
            ['owner_id' => $ownerId, 'review_id' => $reviewId]
        );

        self::assertIsArray($row);

        return $row;
    }

    private function deniedStatus(callable $operation): int
    {
        try {
            $operation();
        } catch (HttpException $exception) {
            return $exception->statusCode();
        }

        self::fail('A foreign owner operation was accepted.');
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
                throw new RuntimeException('A synthetic payslip file could not be removed.');
            }
        }

        if (!rmdir($path)) {
            throw new RuntimeException('A synthetic payslip test directory could not be removed.');
        }
    }
}
