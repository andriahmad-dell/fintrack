<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Consumption;

use FinTrack\Domain\Consumption\ConsumptionRecord;
use FinTrack\Domain\Consumption\ConsumptionService;
use FinTrack\Domain\Consumption\ConsumptionValidation;
use FinTrack\Persistence\ConsumptionRepository;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ConsumptionRecordTest extends TestCase
{
    public function testSupportedCategoryAndOptionalUsageValidation(): void
    {
        foreach (ConsumptionValidation::CATEGORIES as $category) {
            $record = new ConsumptionRecord(
                '1',
                '42',
                $category,
                '2026-04-15',
                '2026-04',
                '100',
                null,
                null,
                null,
                null,
                null,
                null
            );
            self::assertSame($category, $record->category);
        }
        $withUsage = new ConsumptionRecord(
            '2',
            '42',
            'electricity',
            '2026-04-15',
            '2026-04',
            '100',
            '125.500',
            'kWh',
            null,
            null,
            'Provider',
            null
        );
        self::assertSame('125.500', $withUsage->quantity);
        self::assertSame('kWh', $withUsage->unit);
    }

    public function testQuantityAndUnitMustBeProvidedTogetherAndCategoryMustBeSupported(): void
    {
        $repository = $this->createMock(ConsumptionRepository::class);
        $repository->expects(self::never())->method('create');
        $service = new ConsumptionService($repository);
        foreach ([
            ['quantity' => '10', 'unit' => null],
            ['quantity' => null, 'unit' => 'kWh'],
            ['category' => 'unsupported'],
        ] as $extra) {
            try {
                $service->create('42', [
                    'category' => $extra['category'] ?? 'electricity',
                    'date' => '2026-04-15',
                    'amount' => '100',
                    'quantity' => $extra['quantity'] ?? null,
                    'unit' => $extra['unit'] ?? null,
                ]);
                self::fail('Invalid consumption input was accepted.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testOnlyIdenticalValidatedUnitsCompareWithinCategory(): void
    {
        $service = new ConsumptionService($this->createMock(ConsumptionRepository::class));
        self::assertTrue($service->compatibleUnit('kWh', 'kWh'));
        self::assertFalse($service->compatibleUnit('kWh', 'MWh'));
        self::assertFalse($service->compatibleUnit('m3', 'L'));
    }
}
