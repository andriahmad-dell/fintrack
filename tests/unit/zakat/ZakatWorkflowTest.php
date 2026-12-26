<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Zakat;

use FinTrack\Domain\Finance\Contribution;
use FinTrack\Domain\Finance\ContributionService;
use FinTrack\Domain\Zakat\ZakatEstimate;
use FinTrack\Domain\Zakat\ZakatValidationException;
use FinTrack\Domain\Zakat\ZakatWorkflowService;
use FinTrack\Persistence\ZakatRepository;
use PHPUnit\Framework\TestCase;

final class ZakatWorkflowTest extends TestCase
{
    public function testGenerationUsesOnlySelectedOwnedIncomeAndSnapshotsTheAppliedPayment(): void
    {
        $repository = $this->createMock(ZakatRepository::class);
        $repository->method('generationTransaction')->willReturnCallback(static fn (string $owner, callable $work): mixed => $work());
        $repository->expects(self::once())->method('sources')->with('42', '2026-05', 'received_date', true)->willReturn([
            $this->row('1', 'salary', '5000', '7'),
            $this->row('4', 'salary', '5000', '7'),
            $this->row('2', 'other', '99999', '8'),
        ]);
        $repository->expects(self::once())->method('saveEstimate')
            ->willReturnCallback(static function (string $owner, string $period, array $sources, array $assumptions, string $formula, string $result, array $payments): ZakatEstimate {
                self::assertSame('42', $owner);
                self::assertSame(['source:7'], array_column($sources, 'id'));
                self::assertSame(['1', '4'], array_column($sources[0]['records'], 'id'));
                self::assertSame('received_date', $assumptions['basis']);
                self::assertSame('225', $result);
                self::assertSame('50', $payments['paid']);
                return new ZakatEstimate('10', $owner, $period, $sources, $assumptions, $formula, $result, $payments, 'current');
            });
        $contributions = $this->createMock(ContributionService::class);
        $contributions->expects(self::once())->method('findAll')->with('42')->willReturn([
            new Contribution('3', '42', 'zakat', '50', '2026-05-03', null, '5', 'created'),
        ]);
        $result = (new ZakatWorkflowService($repository, $contributions))->generate('42', [
            'period' => '2026-05', 'basis' => 'received_date',
            'sources' => [['id' => 'source:7', 'rate' => '2.5', 'threshold' => '6000', 'deduction' => '1000']],
        ], '2026-05-10');
        self::assertSame('175', $result['reconciliation']['remaining']);
        self::assertStringContainsString('not a religious ruling', $result['disclosure']);
    }

    public function testForeignOrOutOfPeriodIncomeIsRejectedBeforeSave(): void
    {
        $repository = $this->createMock(ZakatRepository::class);
        $repository->method('generationTransaction')->willReturnCallback(static fn (string $owner, callable $work): mixed => $work());
        $repository->method('sources')->willReturn([]);
        $repository->expects(self::never())->method('saveEstimate');
        $service = new ZakatWorkflowService($repository, $this->createMock(ContributionService::class));
        $this->expectException(ZakatValidationException::class);
        $service->generate('42', [
            'period' => '2026-05', 'basis' => 'earning_period',
            'sources' => [['id' => 'source:99', 'rate' => '2.5', 'threshold' => '0', 'deduction' => '0']],
        ], '2026-05-10');
    }

    public function testUnassignedRecordsAreBlockedAndRentalRecordsGroupByProperty(): void
    {
        $repository = $this->createMock(ZakatRepository::class);
        $repository->method('generationTransaction')->willReturnCallback(static fn (string $owner, callable $work): mixed => $work());
        $repository->method('sources')->willReturn([
            $this->row('1', 'salary', '100', null),
            $this->row('2', 'other', '200', '7', '3'),
            $this->row('3', 'other', '300', null, '3'),
        ]);
        $repository->expects(self::never())->method('saveEstimate');
        $service = new ZakatWorkflowService($repository, $this->createMock(ContributionService::class));
        $groups = $service->sources('42', '2026-05', 'earning_period');
        self::assertSame(['unassigned:1', 'rental:3'], array_column($groups, 'id'));
        self::assertFalse($groups[0]['selectable']);
        self::assertSame('500', $groups[1]['amount']);
        self::assertSame(['2', '3'], array_column($groups[1]['records'], 'id'));
        $this->expectException(ZakatValidationException::class);
        $service->generate('42', [
            'period' => '2026-05', 'basis' => 'earning_period',
            'sources' => [['id' => 'unassigned:1', 'rate' => '2.5', 'threshold' => '0', 'deduction' => '0']],
        ], '2026-05-10');
    }

    public function testAssignmentUsesTheAuthenticatedOwner(): void
    {
        $repository = $this->createMock(ZakatRepository::class);
        $repository->expects(self::once())->method('assignSource')->with('42', '7', '8');
        $service = new ZakatWorkflowService($repository, $this->createMock(ContributionService::class));
        $service->assignSource('42', ['income_id' => '7', 'source_id' => '8']);
        $this->expectException(ZakatValidationException::class);
        $service->assignSource('42', ['income_id' => '7', 'source_id' => '8', 'owner_id' => '43']);
    }

    public function testMixedSourcesRequireASeparateRateAndConflictingRentIsBlocked(): void
    {
        $repository = $this->createMock(ZakatRepository::class);
        $conflict = $this->row('3', 'other', '300', null, '3');
        $conflict['first_charge_property_id'] = '4';
        $conflict['last_charge_property_id'] = '4';
        $repository->method('sources')->willReturn([
            $this->row('1', 'salary', '100', '7'),
            $this->row('2', 'other', '200', '7'),
            $conflict,
        ]);
        $repository->method('generationTransaction')->willReturnCallback(static fn (string $owner, callable $work): mixed => $work());
        $repository->expects(self::never())->method('saveEstimate');
        $service = new ZakatWorkflowService($repository, $this->createMock(ContributionService::class));
        $groups = $service->sources('42', '2026-05', 'earning_period');
        self::assertSame('mixed', $groups[0]['kind']);
        self::assertSame('300', $groups[0]['amount']);
        self::assertSame('conflict', $groups[1]['kind']);
        self::assertFalse($groups[1]['selectable']);
        $this->expectException(ZakatValidationException::class);
        $service->generate('42', [
            'period' => '2026-05', 'basis' => 'earning_period',
            'sources' => [['id' => 'source:7', 'rate' => '', 'threshold' => '0', 'deduction' => '0']],
        ], '2026-05-10');
    }

    /** @return array<string, mixed> */
    private function row(string $id, string $kind, string $amount, ?string $source, ?string $property = null): array
    {
        return [
            'id' => $id, 'income_type' => $kind, 'amount' => $amount,
            'earning_period' => '2026-05', 'received_date' => '2026-05-01',
            'original_source_id' => $source, 'resolved_source_id' => $source, 'label' => 'Synthetic',
            'rental_label' => $property === null ? null : 'Synthetic house',
            'movement_property_id' => $property, 'first_charge_property_id' => null, 'last_charge_property_id' => null,
        ];
    }
}
