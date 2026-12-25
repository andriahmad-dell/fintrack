<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Payslips;

use DateTimeImmutable;
use DateTimeZone;
use FinTrack\Domain\Finance\IncomeRecord;
use FinTrack\Domain\Finance\SalaryService;
use FinTrack\Domain\Payslips\PayslipDocumentExtractorInterface;
use FinTrack\Domain\Payslips\PayslipDocumentText;
use FinTrack\Domain\Payslips\PayslipExtractionService;
use FinTrack\Domain\Payslips\PayslipFileService;
use FinTrack\Domain\Payslips\PayslipReview;
use FinTrack\Domain\Payslips\PayslipReviewService;
use FinTrack\Domain\Payslips\PayslipValidationException;
use FinTrack\Persistence\PayslipReviewRepository;
use FinTrack\Support\HttpException;
use PHPUnit\Framework\TestCase;

final class PayslipReviewServiceTest extends TestCase
{
    private const NOW = '2026-04-20 12:00:00';

    public function testApprovalCreatesSalaryInsideCallerTransactionWithOwnerReviewedValues(): void
    {
        $income = $this->income();
        $review = $this->review(
            extractedFields: [
                'amount' => '8500000',
                'earning_period' => '2026-04',
                'received_date' => '2026-04-30',
                'source_name' => 'Synthetic employer',
            ],
            reviewedFields: [
                'amount',
                'earning_period',
                'received_date',
                'source_name',
                'components.0.component_type',
                'components.0.amount',
            ],
            lineItems: [[
                'component_type' => 'Base salary',
                'amount' => '10000000',
                'evidence' => 'Base salary: Rp 10,000,000',
            ]]
        );
        $repository = $this->repositoryMock();
        $repository->expects(self::once())
            ->method('approve')
            ->willReturnCallback(static function (
                string $ownerId,
                string $reviewId,
                DateTimeImmutable $now,
                callable $createSalary
            ) use ($review, $income): array {
                self::assertSame('42', $ownerId);
                self::assertSame('12', $reviewId);
                self::assertSame(self::NOW, $now->format('Y-m-d H:i:s'));

                return [
                    'status' => 'created',
                    'salary' => $createSalary($review),
                    'salary_id' => $income->id,
                    'source_file_reference' => null,
                    'source_text_reference' => null,
                    'retain_source' => false,
                ];
            });
        $repository->expects(self::once())
            ->method('updateSourceStatus')
            ->with(
                '42',
                '12',
                null,
                true,
                false,
                self::callback(
                    static fn (DateTimeImmutable $now): bool => $now->format('Y-m-d H:i:s') === self::NOW
                )
            );
        $salary = $this->createMock(SalaryService::class);
        $salary->expects(self::once())
            ->method('createWithinTransaction')
            ->with('42', [
                'amount' => '8500000',
                'earning_period' => '2026-04',
                'received_date' => '2026-04-30',
                'source_name' => 'Synthetic employer',
                'notes' => null,
                'components' => [[
                    'component_type' => 'Base salary',
                    'amount' => '10000000',
                    'notes' => null,
                ]],
            ])
            ->willReturn($income);
        $salary->expects(self::never())->method('create');

        $result = $this->service($repository, $salary)->approve('42', '12', true);

        self::assertSame($income, $result['income']);
        self::assertTrue($result['created']);
        self::assertFalse($result['source_cleanup_pending']);
    }

    public function testApprovalRequiresExplicitConfirmationAndFullyReviewedValues(): void
    {
        $repository = $this->repositoryMock();
        $repository->expects(self::never())->method('approve');
        $salary = $this->createMock(SalaryService::class);
        $salary->expects(self::never())->method('createWithinTransaction');
        $service = $this->service($repository, $salary);

        try {
            $service->approve('42', '12', false);
            self::fail('Approval without owner confirmation was accepted.');
        } catch (HttpException $exception) {
            self::assertSame(422, $exception->statusCode());
        }
    }

    public function testExpiredApprovalIsRejectedAfterRepositoryScrubsIt(): void
    {
        $repository = $this->repositoryMock();
        $repository->expects(self::once())
            ->method('approve')
            ->willReturn([
                'status' => 'expired',
                'salary' => null,
                'salary_id' => null,
                'source_file_reference' => null,
                'source_text_reference' => null,
                'retain_source' => false,
            ]);
        $salary = $this->createMock(SalaryService::class);
        $salary->expects(self::never())->method('createWithinTransaction');

        try {
            $this->service($repository, $salary)->approve('42', '12', true);
            self::fail('An expired review was approved.');
        } catch (HttpException $exception) {
            self::assertSame(410, $exception->statusCode());
        }
    }

    public function testExpiredDraftReadsAreRejectedAfterRepositoryScrubsThem(): void
    {
        $repository = $this->getMockBuilder(PayslipReviewRepository::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['findForOwnerAt'])
            ->getMock();
        $repository->expects(self::once())
            ->method('findForOwnerAt')
            ->with('42', '12', self::isInstanceOf(DateTimeImmutable::class))
            ->willReturn($this->expiredReview());

        try {
            $this->service($repository, $this->createMock(SalaryService::class))->getReview('42', '12');
            self::fail('An expired review was returned.');
        } catch (HttpException $exception) {
            self::assertSame(410, $exception->statusCode());
        }
    }

    public function testExpiredDraftEditsAreRejectedAfterRepositoryScrubsThem(): void
    {
        $repository = $this->getMockBuilder(PayslipReviewRepository::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['saveReview'])
            ->getMock();
        $repository->expects(self::once())
            ->method('saveReview')
            ->with('42', '12', [], [], self::isInstanceOf(DateTimeImmutable::class))
            ->willReturn($this->expiredReview());

        try {
            $this->service($repository, $this->createMock(SalaryService::class))
                ->saveReview('42', '12', [], []);
            self::fail('An expired review was edited.');
        } catch (HttpException $exception) {
            self::assertSame(410, $exception->statusCode());
        }
    }

    public function testApprovalRetryLoadsExistingSalaryWithoutCreatingAnother(): void
    {
        $repository = $this->repositoryMock();
        $repository->expects(self::once())
            ->method('approve')
            ->willReturn([
                'status' => 'existing',
                'salary' => null,
                'salary_id' => '91',
                'source_file_reference' => null,
                'source_text_reference' => null,
                'retain_source' => false,
            ]);
        $salary = $this->createMock(SalaryService::class);
        $salary->expects(self::once())
            ->method('findByOwnerAndId')
            ->with('42', '91')
            ->willReturn($this->income());
        $salary->expects(self::never())->method('createWithinTransaction');

        $result = $this->service($repository, $salary)->approve('42', '12', true);

        self::assertFalse($result['created']);
        self::assertSame('91', $result['income']->id);
    }

    public function testUnreviewedLineItemBlocksSalaryCreation(): void
    {
        $review = $this->review(
            extractedFields: ['amount' => '8500000', 'earning_period' => '2026-04'],
            reviewedFields: ['amount', 'earning_period'],
            lineItems: [['component_type' => 'Base salary', 'amount' => '10000000']]
        );
        $repository = $this->repositoryMock();
        $repository->expects(self::once())
            ->method('approve')
            ->willReturnCallback(static function (string $ownerId, string $reviewId, DateTimeImmutable $now, callable $createSalary) use ($review): array {
                $createSalary($review);

                return [];
            });
        $salary = $this->createMock(SalaryService::class);
        $salary->expects(self::never())->method('createWithinTransaction');

        $this->expectException(PayslipValidationException::class);
        $this->service($repository, $salary)->approve('42', '12', true);
    }

    public function testUnreviewedComponentNoteCannotBePersistedDuringApproval(): void
    {
        $review = $this->review(
            extractedFields: ['amount' => '8500000', 'earning_period' => '2026-04'],
            reviewedFields: [
                'amount',
                'earning_period',
                'components.0.component_type',
                'components.0.amount',
            ],
            lineItems: [[
                'component_type' => 'Base salary',
                'amount' => '10000000',
                'notes' => 'Synthetic sensitive note',
            ]]
        );
        $repository = $this->repositoryMock();
        $repository->expects(self::once())
            ->method('approve')
            ->willReturnCallback(static function (
                string $ownerId,
                string $reviewId,
                DateTimeImmutable $now,
                callable $createSalary
            ) use ($review): array {
                $createSalary($review);

                return [];
            });
        $salary = $this->createMock(SalaryService::class);
        $salary->expects(self::never())->method('createWithinTransaction');

        $this->expectException(PayslipValidationException::class);
        $this->service($repository, $salary)->approve('42', '12', true);
    }

    public function testPaymentIdentifierCorrectionsAreRejectedBeforeTheyReachTheRepository(): void
    {
        $repository = $this->getMockBuilder(PayslipReviewRepository::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['saveReview'])
            ->getMock();
        $repository->expects(self::never())->method('saveReview');
        $service = $this->service($repository, $this->createMock(SalaryService::class));

        $this->expectException(PayslipValidationException::class);
        $service->saveReview('42', '12', [
            'components' => [[
                'component_type' => 'Credit Card #',
                'amount' => '4111111111111111',
            ]],
        ], ['components.0.component_type', 'components.0.amount']);
    }

    public function testLabeledPaymentIdentifierInCorrectionAmountIsRejected(): void
    {
        $repository = $this->getMockBuilder(PayslipReviewRepository::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['saveReview'])
            ->getMock();
        $repository->expects(self::never())->method('saveReview');

        try {
            $this->service($repository, $this->createMock(SalaryService::class))->saveReview('42', '12', [
                'components' => [[
                    'component_type' => 'Base salary',
                    'amount' => 'IBAN: ID00SYNTHETIC123456',
                ]],
            ], ['components.0.component_type', 'components.0.amount']);
            self::fail('A labeled payment identifier in a component correction was accepted.');
        } catch (PayslipValidationException $exception) {
            self::assertSame('components', $exception->field);
        }
    }

    public function testPreExistingPaymentIdentifierComponentCannotBeApproved(): void
    {
        $review = $this->review(
            extractedFields: ['amount' => '8500000', 'earning_period' => '2026-04'],
            reviewedFields: [
                'amount',
                'earning_period',
                'components.0.component_type',
                'components.0.amount',
            ],
            lineItems: [[
                'component_type' => 'IBAN',
                'amount' => '123456789012',
                'evidence' => 'IBAN: ID00SYNTHETIC123456',
            ]]
        );
        $repository = $this->repositoryMock();
        $repository->expects(self::once())
            ->method('approve')
            ->willReturnCallback(static function (
                string $ownerId,
                string $reviewId,
                DateTimeImmutable $now,
                callable $createSalary
            ) use ($review): array {
                $createSalary($review);

                return [];
            });
        $salary = $this->createMock(SalaryService::class);
        $salary->expects(self::never())->method('createWithinTransaction');

        $this->expectException(PayslipValidationException::class);
        $this->service($repository, $salary)->approve('42', '12', true);
    }

    private function service(PayslipReviewRepository $repository, SalaryService $salary): PayslipReviewService
    {
        $files = new PayslipFileService(
            sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'fintrack-no-use-' . bin2hex(random_bytes(6)),
            sys_get_temp_dir()
        );
        $extractor = new class () implements PayslipDocumentExtractorInterface {
            public function extract(string $filePath, string $mimeType, string $workingDirectory): PayslipDocumentText
            {
                throw new \LogicException('The approval tests must not invoke extraction.');
            }
        };
        $now = new DateTimeImmutable(self::NOW, new DateTimeZone('UTC'));

        return new PayslipReviewService(
            $repository,
            $files,
            new PayslipExtractionService($extractor),
            $salary,
            static fn (): DateTimeImmutable => $now
        );
    }

    private function repositoryMock(): PayslipReviewRepository
    {
        return $this->getMockBuilder(PayslipReviewRepository::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['approve', 'updateSourceStatus'])
            ->getMock();
    }

    private function review(array $extractedFields, array $reviewedFields, array $lineItems): PayslipReview
    {
        return new PayslipReview(
            id: '12',
            ownerId: '42',
            salaryRecordId: null,
            fileName: 'synthetic.pdf',
            fileHash: str_repeat('a', 64),
            sourceFileReference: str_repeat('b', 64),
            sourceRetentionChoice: 'delete',
            extractionStatus: 'extracted',
            extractedFields: $extractedFields,
            lineItems: $lineItems,
            reviewedFields: $reviewedFields,
            confidenceByField: [],
            unknownFields: [],
            corrections: [],
            approvalStatus: 'pending',
            sourceStatus: 'temporary',
            sourceTextReference: str_repeat('c', 64),
            createdAt: new DateTimeImmutable(self::NOW, new DateTimeZone('UTC')),
            draftExpiresAt: new DateTimeImmutable('2026-04-21 12:00:00', new DateTimeZone('UTC')),
            approvedAt: null,
            retentionExpiresAt: null
        );
    }

    private function income(): IncomeRecord
    {
        return new IncomeRecord(
            id: '91',
            ownerId: '42',
            incomeType: 'salary',
            sourceId: null,
            amount: '8500000',
            earningPeriod: '2026-04',
            receivedDate: '2026-04-30',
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

    private function expiredReview(): PayslipReview
    {
        return new PayslipReview(
            id: '12',
            ownerId: '42',
            salaryRecordId: null,
            fileName: null,
            fileHash: null,
            sourceFileReference: str_repeat('b', 64),
            sourceRetentionChoice: 'delete',
            extractionStatus: 'extracted',
            extractedFields: null,
            lineItems: null,
            reviewedFields: null,
            confidenceByField: null,
            unknownFields: null,
            corrections: null,
            approvalStatus: 'expired',
            sourceStatus: 'delete_pending',
            sourceTextReference: null,
            createdAt: new DateTimeImmutable('2026-04-19 12:00:00', new DateTimeZone('UTC')),
            draftExpiresAt: new DateTimeImmutable('2026-04-20 12:00:00', new DateTimeZone('UTC')),
            approvedAt: null,
            retentionExpiresAt: null
        );
    }
}
