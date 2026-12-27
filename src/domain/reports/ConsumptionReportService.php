<?php

declare(strict_types=1);

namespace FinTrack\Domain\Reports;

use FinTrack\Domain\Consumption\ConsumptionRecord;
use FinTrack\Domain\Consumption\ConsumptionValidation;
use FinTrack\Domain\Finance\Money;
use FinTrack\Persistence\ConsumptionRepository;
use InvalidArgumentException;

final class ConsumptionReportService
{
    public function __construct(private readonly ConsumptionRepository $repository)
    {
    }

    /** @return array<string,mixed> */
    public function report(string $ownerId, string $startDate, string $endDate, ?string $category = null): array
    {
        if (!ConsumptionValidation::validId($ownerId)
            || !ConsumptionValidation::validDate($startDate)
            || !ConsumptionValidation::validDate($endDate)
            || $endDate < $startDate) {
            throw new InvalidArgumentException('Select a valid consumption period.');
        }
        if ($category !== null && !ConsumptionValidation::validCategory($category)) {
            throw new InvalidArgumentException('Choose a supported category.');
        }
        $records = $this->repository->findForPeriod($ownerId, $startDate, $endDate, $category);
        $totals = [];
        foreach (ConsumptionValidation::CATEGORIES as $supported) {
            $totals[$supported] = '0';
        }
        $underlying = [];
        foreach ($records as $record) {
            $totals[$record->category] = (string) Money::fromIdr($totals[$record->category])
                ->add(Money::fromIdr($record->amount));
            $underlying[] = $this->recordPayload($record);
        }
        $byCategory = [];
        foreach ($totals as $name => $amount) {
            $byCategory[] = ['category' => $name, 'amount' => $amount];
        }
        $unitRows = [];
        foreach ($records as $record) {
            if ($record->quantity !== null && $record->unit !== null) {
                $unitRows[] = [
                    'category' => $record->category,
                    'period' => $record->period,
                    'quantity' => $record->quantity,
                    'unit' => $record->unit,
                ];
            }
        }
        return [
            'start_date' => $startDate,
            'end_date' => $endDate,
            'category' => $category,
            'totals' => $byCategory,
            'usage' => $unitRows,
            'records' => $underlying,
            'unit_comparison_policy' => 'Identical validated units within the same category only; no conversion.',
        ];
    }

    /** @return array<string,mixed> */
    private function recordPayload(ConsumptionRecord $record): array
    {
        return [
            'id' => $record->id,
            'owner_id' => $record->ownerId,
            'category' => $record->category,
            'date' => $record->date,
            'period' => $record->period,
            'amount' => $record->amount,
            'quantity' => $record->quantity,
            'unit' => $record->unit,
            'transaction_id' => $record->transactionId,
            'bill_id' => $record->billId,
            'source_name' => $record->sourceName,
            'notes' => $record->notes,
            'cash_movement_counted' => $record->transactionId !== null || $record->billId !== null ? 1 : 0,
        ];
    }
}
