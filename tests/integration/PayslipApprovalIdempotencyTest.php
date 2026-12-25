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
use FinTrack\Support\HttpException;
use RuntimeException;

final class PayslipApprovalIdempotencyTest extends PayslipMySqlTestCase
{
    public function testTwoConcurrentApprovalsOnIndependentConnectionsReturnOneSalary(): void
    {
        $database = $this->requireDatabase();
        $ownerId = $this->createOwner('concurrent');
        $repository = new PayslipReviewRepository($database);
        $review = $this->createReadyReview($repository, $ownerId, str_repeat('a', 64));
        $lockConnection = $this->freshConnection();
        $lockConnection->beginTransaction();
        $statement = $lockConnection->prepare(
            'SELECT id FROM payslip_reviews WHERE owner_id = :owner_id AND id = :review_id FOR UPDATE'
        );
        $statement->execute(['owner_id' => $ownerId, 'review_id' => $review->id]);
        $statement->fetch();

        $workerRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR
            . 'fintrack-payslip-concurrent-' . bin2hex(random_bytes(12));
        $startPath = $workerRoot . DIRECTORY_SEPARATOR . 'start';
        $workers = [];

        if (!mkdir($workerRoot, 0700, true)) {
            self::fail('Synthetic approval worker storage could not be created.');
        }

        try {
            if (!function_exists('proc_open')) {
                self::markTestSkipped('The local PHP runtime cannot launch a concurrent approval worker.');
            }

            $workerPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'fixtures'
                . DIRECTORY_SEPARATOR . 'payslips' . DIRECTORY_SEPARATOR . 'approve-review.php';
            foreach (['first', 'second'] as $workerName) {
                $workers[] = $this->startApprovalWorker(
                    $workerPath,
                    $ownerId,
                    $review->id,
                    $workerRoot . DIRECTORY_SEPARATOR . $workerName,
                    $startPath
                );
            }

            $this->waitForWorkersReady($workers);

            if (file_put_contents($startPath, "start\n", LOCK_EX) === false) {
                throw new RuntimeException('The synthetic approval workers could not be released.');
            }

            usleep(250_000);
            $this->refreshWorkers($workers);

            foreach ($workers as $worker) {
                self::assertFalse(
                    $worker['done'],
                    'An approval worker did not wait on the independently held review lock. '
                    . 'Output: ' . $worker['output'] . '; error: ' . $worker['error']
                );
            }

            $lockConnection->commit();
            $this->waitForWorkersToFinish($workers);

            $results = [];

            foreach ($workers as &$worker) {
                $results[] = $this->finishApprovalWorker($worker);
            }
            unset($worker);

            self::assertCount(2, $results);
            self::assertSame($results[0]['salary_id'], $results[1]['salary_id']);
            self::assertSame(1, array_sum(array_map(
                static fn (array $result): int => $result['created'] ? 1 : 0,
                $results
            )));
            $salaryId = $results[0]['salary_id'];

            $counts = $database->fetchOne(
                'SELECT '
                . '(SELECT COUNT(*) FROM income_records WHERE owner_id = :owner_id_1 AND income_type = :income_type) AS salary_count, '
                . '(SELECT COUNT(*) FROM salary_components WHERE owner_id = :owner_id_2 '
                . 'AND income_record_id = :salary_id) AS component_count, '
                . '(SELECT COUNT(*) FROM payslip_reviews WHERE owner_id = :owner_id_3 '
                . 'AND salary_record_id = :salary_id_2) AS review_link_count',
                [
                    'owner_id_1' => $ownerId,
                    'income_type' => 'salary',
                    'owner_id_2' => $ownerId,
                    'salary_id' => $salaryId,
                    'owner_id_3' => $ownerId,
                    'salary_id_2' => $salaryId,
                ]
            );

            self::assertSame(1, (int) $counts['salary_count']);
            self::assertSame(1, (int) $counts['component_count']);
            self::assertSame(1, (int) $counts['review_link_count']);

            $components = $database->fetchAll(
                'SELECT component_type, amount FROM salary_components '
                . 'WHERE owner_id = :owner_id AND income_record_id = :salary_id ORDER BY id',
                ['owner_id' => $ownerId, 'salary_id' => $salaryId]
            );
            self::assertSame([['component_type' => 'Base salary', 'amount' => '10000000']], $components);
        } finally {
            if ($lockConnection->inTransaction()) {
                $lockConnection->rollBack();
            }

            $this->stopApprovalWorkers($workers);
            $this->removeDirectory($workerRoot);
        }
    }

    public function testSequentialApprovalRetryReturnsTheSameSalaryAfterTheDraftDeadline(): void
    {
        $database = $this->requireDatabase();
        $ownerId = $this->createOwner('sequential');
        $salaryService = new SalaryService(new SalaryRepository($database));
        $repository = new PayslipReviewRepository($database);
        $review = $this->createReadyReview($repository, $ownerId, str_repeat('b', 64));
        $workerStorageRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR
            . 'fintrack-payslip-sequential-' . bin2hex(random_bytes(12));

        try {
            $service = $this->service($salaryService, $workerStorageRoot);
            $created = $service->approve($ownerId, $review->id, true);
            self::assertTrue($created['created']);

            $retry = $service->approve($ownerId, $review->id, true);
            self::assertFalse($retry['created']);
            self::assertSame($created['income']->id, $retry['income']->id);

            $database->execute(
                'UPDATE payslip_reviews SET created_at = :created_at, draft_expires_at = :deadline '
                . 'WHERE owner_id = :owner_id AND id = :review_id',
                [
                    'created_at' => gmdate('Y-m-d H:i:s', time() - 25 * 60 * 60),
                    'deadline' => gmdate('Y-m-d H:i:s', time() - 1),
                    'owner_id' => $ownerId,
                    'review_id' => $review->id,
                ]
            );
            $afterDeadlineRetry = $service->approve($ownerId, $review->id, true);
            self::assertFalse($afterDeadlineRetry['created']);
            self::assertSame($created['income']->id, $afterDeadlineRetry['income']->id);
        } finally {
            $this->removeDirectory($workerStorageRoot);
        }
    }

    public function testSalaryAndComponentsRollBackWhenApprovalFailsBeforeLinking(): void
    {
        $database = $this->requireDatabase();
        $ownerId = $this->createOwner('rollback');
        $repository = new PayslipReviewRepository($database);
        $review = $this->createReadyReview($repository, $ownerId, str_repeat('c', 64));
        $salaryService = new SalaryService(new SalaryRepository($database));
        $draftBeforeApproval = $database->fetchOne(
            'SELECT approval_status, salary_record_id, file_name, file_hash, source_file_reference, '
            . 'extracted_fields, line_items, reviewed_fields, confidence_by_field, unknown_fields, '
            . 'corrections, source_text_reference '
            . 'FROM payslip_reviews WHERE owner_id = :owner_id AND id = :review_id',
            ['owner_id' => $ownerId, 'review_id' => $review->id]
        );

        try {
            $repository->approve(
                $ownerId,
                $review->id,
                new DateTimeImmutable('now', new DateTimeZone('UTC')),
                static function (\FinTrack\Domain\Payslips\PayslipReview $lockedReview) use (
                    $salaryService,
                    $ownerId
                ): \FinTrack\Domain\Finance\IncomeRecord {
                    self::assertSame($ownerId, $lockedReview->ownerId);
                    $salaryService->createWithinTransaction($ownerId, [
                        'amount' => '8500000',
                        'earning_period' => '2098-04',
                        'components' => [[
                            'component_type' => 'Base salary',
                            'amount' => '10000000',
                        ]],
                    ]);

                    throw new RuntimeException('Synthetic failure after salary and component inserts.');
                }
            );
            self::fail('The synthetic approval failure did not abort the transaction.');
        } catch (RuntimeException $exception) {
            self::assertSame('Synthetic failure after salary and component inserts.', $exception->getMessage());
        }

        $counts = $database->fetchOne(
            'SELECT '
            . '(SELECT COUNT(*) FROM income_records WHERE owner_id = :salary_owner AND income_type = :income_type) AS salary_count, '
            . '(SELECT COUNT(*) FROM salary_components WHERE owner_id = :component_owner) AS component_count, '
            . '(SELECT COUNT(*) FROM payslip_reviews WHERE owner_id = :review_owner '
            . 'AND salary_record_id IS NOT NULL) AS review_link_count',
            [
                'salary_owner' => $ownerId,
                'income_type' => 'salary',
                'component_owner' => $ownerId,
                'review_owner' => $ownerId,
            ]
        );
        self::assertSame(0, (int) $counts['salary_count']);
        self::assertSame(0, (int) $counts['component_count']);
        self::assertSame(0, (int) $counts['review_link_count']);

        $draftAfterFailure = $database->fetchOne(
            'SELECT approval_status, salary_record_id, file_name, file_hash, source_file_reference, '
            . 'extracted_fields, line_items, reviewed_fields, confidence_by_field, unknown_fields, '
            . 'corrections, source_text_reference '
            . 'FROM payslip_reviews WHERE owner_id = :owner_id AND id = :review_id',
            ['owner_id' => $ownerId, 'review_id' => $review->id]
        );
        self::assertSame($draftBeforeApproval, $draftAfterFailure);
        self::assertSame('pending', $draftAfterFailure['approval_status']);
        self::assertNull($draftAfterFailure['salary_record_id']);
    }

    public function testPendingReviewsAreScrubbedAndRejectedAtTheExactDeadline(): void
    {
        $database = $this->requireDatabase();
        $ownerId = $this->createOwner('expiry');
        $repository = new PayslipReviewRepository($database);
        $now = new DateTimeImmutable(gmdate('Y-m-d H:i:s'), new DateTimeZone('UTC'));
        $salaryService = new SalaryService(new SalaryRepository($database));
        $service = $this->service($salaryService, sys_get_temp_dir(), static fn (): DateTimeImmutable => $now);
        $reviewIds = [];

        foreach (['read', 'edit', 'approve'] as $suffix) {
            $review = $this->createReadyReview(
                $repository,
                $ownerId,
                hash('sha256', 'synthetic-expiry-' . $suffix)
            );
            $reviewIds[$suffix] = $review->id;
            $database->execute(
                'UPDATE payslip_reviews SET created_at = :created_at, draft_expires_at = :deadline '
                . 'WHERE owner_id = :owner_id AND id = :review_id',
                [
                    'created_at' => $now->modify('-25 hours')->format('Y-m-d H:i:s'),
                    'deadline' => $now->format('Y-m-d H:i:s'),
                    'owner_id' => $ownerId,
                    'review_id' => $review->id,
                ]
            );
        }

        self::assertSame(410, $this->deniedStatus(
            fn () => $service->getReview($ownerId, $reviewIds['read'])
        ));
        self::assertSame(410, $this->deniedStatus(
            fn () => $service->saveReview($ownerId, $reviewIds['edit'], [], [])
        ));
        self::assertSame(410, $this->deniedStatus(
            fn () => $service->approve($ownerId, $reviewIds['approve'], true)
        ));

        foreach ($reviewIds as $reviewId) {
            $row = $database->fetchOne(
                'SELECT approval_status, salary_record_id, file_name, file_hash, extracted_fields, '
                . 'line_items, reviewed_fields, confidence_by_field, unknown_fields, corrections, '
                . 'source_text_reference FROM payslip_reviews WHERE owner_id = :owner_id AND id = :review_id',
                ['owner_id' => $ownerId, 'review_id' => $reviewId]
            );

            self::assertIsArray($row);
            self::assertSame('expired', $row['approval_status']);
            self::assertNull($row['salary_record_id']);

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
                self::assertNull($row[$column]);
            }
        }

        $count = $database->fetchOne(
            'SELECT COUNT(*) AS record_count FROM income_records WHERE owner_id = :owner_id',
            ['owner_id' => $ownerId]
        );
        self::assertSame(0, (int) $count['record_count']);
    }

    private function createReadyReview(
        PayslipReviewRepository $repository,
        string $ownerId,
        string $sourceReference
    ): \FinTrack\Domain\Payslips\PayslipReview {
        $review = $repository->create(
            $ownerId,
            'synthetic.pdf',
            hash('sha256', 'synthetic payslip ' . $sourceReference),
            $sourceReference,
            'delete',
            new DateTimeImmutable('now', new DateTimeZone('UTC'))
        );
        $review = $repository->saveExtraction(
            $ownerId,
            $review->id,
            'extracted',
            [
                'amount' => '8500000',
                'earning_period' => '2098-04',
                'source_name' => 'Synthetic concurrent employer',
            ],
            [[
                'component_type' => 'Base salary',
                'amount' => '10000000',
                'evidence' => 'Base salary: Rp 10,000,000',
            ]],
            [
                'amount' => 96,
                'earning_period' => 97,
                'source_name' => 95,
                'components.0.amount' => 94,
            ],
            [],
            null,
            new DateTimeImmutable('now', new DateTimeZone('UTC'))
        );

        return $repository->saveReview(
            $ownerId,
            $review->id,
            [],
            [
                'amount',
                'earning_period',
                'source_name',
                'components.0.component_type',
                'components.0.amount',
            ],
            new DateTimeImmutable('now', new DateTimeZone('UTC'))
        );
    }

    private function service(
        SalaryService $salaryService,
        string $storageRoot,
        ?\Closure $clock = null
    ): PayslipReviewService {
        $extractor = new class () implements PayslipDocumentExtractorInterface {
            public function extract(string $filePath, string $mimeType, string $workingDirectory): PayslipDocumentText
            {
                throw new RuntimeException('Approval must not run extraction.');
            }
        };

        return new PayslipReviewService(
            new PayslipReviewRepository($this->requireDatabase()),
            new PayslipFileService(
                $storageRoot,
                dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'public'
            ),
            new PayslipExtractionService($extractor),
            $salaryService,
            $clock
        );
    }

    /**
     * @return array{
     *     process: resource|null,
     *     output_path: string,
     *     error_path: string,
     *     ready_path: string,
     *     output: string,
     *     error: string,
     *     done: bool,
     *     exit_code: ?int
     * }
     */
    private function startApprovalWorker(
        string $workerPath,
        string $ownerId,
        string $reviewId,
        string $storageRoot,
        string $startPath
    ): array {
        $pipes = [];
        $outputPath = $storageRoot . '.out';
        $errorPath = $storageRoot . '.err';
        $readyPath = $storageRoot . '.ready';
        $process = proc_open(
            [PHP_BINARY, $workerPath, $ownerId, $reviewId, $storageRoot, $readyPath, $startPath],
            [
                0 => ['pipe', 'r'],
                1 => ['file', $outputPath, 'w'],
                2 => ['file', $errorPath, 'w'],
            ],
            $pipes,
            dirname(__DIR__, 2),
            null,
            ['bypass_shell' => true]
        );

        if (!is_resource($process)) {
            throw new RuntimeException('A synthetic approval worker could not be started.');
        }

        fclose($pipes[0]);

        return [
            'process' => $process,
            'output_path' => $outputPath,
            'error_path' => $errorPath,
            'ready_path' => $readyPath,
            'output' => '',
            'error' => '',
            'done' => false,
            'exit_code' => null,
        ];
    }

    /**
     * @param list<array{
     *     process: resource|null,
     *     output_path: string,
     *     error_path: string,
     *     ready_path: string,
     *     output: string,
     *     error: string,
     *     done: bool,
     *     exit_code: ?int
     * }> $workers
     */
    private function waitForWorkersReady(array &$workers): void
    {
        $deadline = microtime(true) + 15;

        while (microtime(true) < $deadline) {
            $this->refreshWorkers($workers);
            $allReady = true;

            foreach ($workers as $worker) {
                clearstatcache(true, $worker['ready_path']);

                if (!is_file($worker['ready_path'])) {
                    $allReady = false;

                    if ($worker['done']) {
                        self::fail(
                            'An approval worker exited before readiness: '
                            . $worker['error']
                        );
                    }
                }
            }

            if ($allReady) {
                return;
            }

            usleep(25_000);
        }

        self::fail('Approval workers did not reach the start barrier within 15 seconds.');
    }

    /**
     * @param list<array{
     *     process: resource|null,
     *     output_path: string,
     *     error_path: string,
     *     ready_path: string,
     *     output: string,
     *     error: string,
     *     done: bool,
     *     exit_code: ?int
     * }> $workers
     */
    private function waitForWorkersToFinish(array &$workers): void
    {
        $deadline = microtime(true) + 20;

        while (microtime(true) < $deadline) {
            $this->refreshWorkers($workers);
            $allDone = true;

            foreach ($workers as $worker) {
                $allDone = $allDone && $worker['done'];
            }

            if ($allDone) {
                return;
            }

            usleep(25_000);
        }

        self::fail('Concurrent approval workers did not finish within 20 seconds.');
    }

    /**
     * @param list<array{
     *     process: resource|null,
     *     output_path: string,
     *     error_path: string,
     *     ready_path: string,
     *     output: string,
     *     error: string,
     *     done: bool,
     *     exit_code: ?int
     * }> $workers
     */
    private function refreshWorkers(array &$workers): void
    {
        foreach ($workers as &$worker) {
            if ($worker['done'] || !is_resource($worker['process'])) {
                continue;
            }

            $output = file_get_contents($worker['output_path']);
            $error = file_get_contents($worker['error_path']);
            $worker['output'] = is_string($output) ? $output : '';
            $worker['error'] = is_string($error) ? $error : '';
            $status = proc_get_status($worker['process']);

            if (!$status['running']) {
                $worker['done'] = true;
                $worker['exit_code'] = $status['exitcode'] >= 0 ? $status['exitcode'] : null;
            }
        }
        unset($worker);
    }

    /**
     * @param array{
     *     process: resource|null,
     *     output_path: string,
     *     error_path: string,
     *     ready_path: string,
     *     output: string,
     *     error: string,
     *     done: bool,
     *     exit_code: ?int
     * } $worker
     * @return array{salary_id: string, created: bool}
     */
    private function finishApprovalWorker(array &$worker): array
    {
        $output = file_get_contents($worker['output_path']);
        $error = file_get_contents($worker['error_path']);
        $worker['output'] = is_string($output) ? $output : '';
        $worker['error'] = is_string($error) ? $error : '';
        $closedExitCode = is_resource($worker['process']) ? proc_close($worker['process']) : -1;
        $worker['process'] = null;
        $exitCode = $worker['exit_code'] ?? $closedExitCode;

        self::assertSame(0, $exitCode, $worker['error']);
        $lines = array_values(array_filter(
            preg_split('/\R/', trim($worker['output'])) ?: [],
            static fn (string $line): bool => $line !== '' && $line !== 'READY'
        ));
        self::assertCount(1, $lines);
        $result = json_decode($lines[0], true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($result);
        self::assertIsString($result['salary_id'] ?? null);
        self::assertIsBool($result['created'] ?? null);

        return ['salary_id' => $result['salary_id'], 'created' => $result['created']];
    }

    /**
     * @param list<array{
     *     process: resource|null,
     *     output_path: string,
     *     error_path: string,
     *     ready_path: string,
     *     output: string,
     *     error: string,
     *     done: bool,
     *     exit_code: ?int
     * }> $workers
     */
    private function stopApprovalWorkers(array &$workers): void
    {
        foreach ($workers as &$worker) {
            if (is_resource($worker['process'])) {
                if (!$worker['done']) {
                    proc_terminate($worker['process']);
                }

                proc_close($worker['process']);
                $worker['process'] = null;
            }
        }
        unset($worker);
    }

    private function deniedStatus(callable $operation): int
    {
        try {
            $operation();
        } catch (HttpException $exception) {
            return $exception->statusCode();
        }

        self::fail('An expired payslip review operation was accepted.');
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
                throw new RuntimeException('Synthetic approval worker storage could not be removed.');
            }
        }

        if (!rmdir($path)) {
            throw new RuntimeException('Synthetic approval worker storage could not be removed.');
        }
    }
}
