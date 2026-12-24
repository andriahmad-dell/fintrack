<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Finance;

use FinTrack\Domain\Finance\IncomeRecord;
use FinTrack\Domain\Finance\IncomeSource;
use FinTrack\Domain\Finance\IncomeSourceService;
use FinTrack\Domain\Finance\IncomeSourceValidationException;
use FinTrack\Domain\Finance\OtherIncomeService;
use FinTrack\Domain\Finance\OtherIncomeValidationException;
use FinTrack\Persistence\IncomeSourceRepository;
use FinTrack\Persistence\OtherIncomeRepository;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class OtherIncomeTest extends TestCase
{
    public function testIncomeSourceTrimsNamesAndRejectsInvalidValues(): void
    {
        $source = new IncomeSource('12', '42', ' Consulting ', 'active');

        self::assertSame('Consulting', $source->name);
        self::assertSame('active', $source->status);

        foreach ([
            ['12', '42', ' ', 'active'],
            ['12', '42', str_repeat('x', 121), 'active'],
            ['12', '42', 'Consulting', 'paused'],
            ['0', '42', 'Consulting', 'active'],
        ] as $arguments) {
            try {
                new IncomeSource(...$arguments);
                self::fail('Invalid income-source data was accepted.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testOtherIncomePreservesEarningAndReceivedDatesWithExactAmounts(): void
    {
        $repository = $this->createMock(OtherIncomeRepository::class);
        $income = $this->income();
        $repository->expects(self::once())
            ->method('create')
            ->with('42', [
                'source_id' => '12',
                'amount' => '10000000000000000000',
                'earning_period' => '2098-01',
                'received_date' => '2098-02-03',
                'notes' => 'Received late.',
                'fiscal_year' => 2098,
                'fiscal_quarter' => 1,
            ])
            ->willReturn($income);

        $created = (new OtherIncomeService($repository))->create('42', [
            'source_id' => '12',
            'amount' => '10000000000000000000',
            'earning_period' => '2098-01',
            'received_date' => '2098-02-03',
            'notes' => 'Received late.',
            'fiscal_year' => '2098',
            'fiscal_quarter' => '1',
        ]);

        self::assertSame('10000000000000000000', $created->amount);
        self::assertSame('2098-01', $created->earningPeriod);
        self::assertSame('2098-02-03', $created->receivedDate);
    }

    public function testOtherIncomeRejectsInvalidAmountPeriodDateSourceAndFiscalMetadata(): void
    {
        $repository = $this->createMock(OtherIncomeRepository::class);
        $repository->expects(self::never())->method('create');
        $service = new OtherIncomeService($repository);
        $valid = [
            'source_id' => '12',
            'amount' => '1000',
            'earning_period' => '2098-01',
            'received_date' => '2098-02-03',
        ];

        foreach ([
            [['amount' => '-1'], 'amount'],
            [['earning_period' => '2098-13'], 'earning_period'],
            [['received_date' => '2098-02-30'], 'received_date'],
            [['source_id' => '0'], 'source_id'],
            [['received_date' => ''], 'received_date'],
            [['fiscal_quarter' => '5'], 'fiscal_quarter'],
            [['unsupported' => 'value'], 'request'],
        ] as [$override, $field]) {
            try {
                $service->create('42', array_replace($valid, $override));
                self::fail('Invalid other-income data was accepted.');
            } catch (OtherIncomeValidationException $exception) {
                self::assertSame($field, $exception->field);
            }
        }
    }

    public function testIncomeSourceServiceTrimsNamesAndValidatesStatus(): void
    {
        $repository = $this->createMock(IncomeSourceRepository::class);
        $source = new IncomeSource('12', '42', 'Consulting', 'active');
        $repository->expects(self::once())
            ->method('create')
            ->with('42', 'Consulting')
            ->willReturn($source);
        $repository->expects(self::never())->method('setStatus');
        $service = new IncomeSourceService($repository);

        self::assertSame(
            $source,
            $service->create('42', ['name' => ' Consulting '])
        );

        try {
            $service->setStatus('42', '12', 'paused');
            self::fail('An invalid income-source status was accepted.');
        } catch (IncomeSourceValidationException $exception) {
            self::assertSame('status', $exception->field);
        }
    }

    private function income(): IncomeRecord
    {
        return new IncomeRecord(
            '31',
            '42',
            'other',
            '12',
            '10000000000000000000',
            '2098-01',
            '2098-02-03',
            'Consulting',
            'Received late.',
            2098,
            1,
            null,
            null,
            null,
            []
        );
    }
}
