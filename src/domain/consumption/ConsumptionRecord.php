<?php

declare(strict_types=1);

namespace FinTrack\Domain\Consumption;

use InvalidArgumentException;

final readonly class ConsumptionRecord
{
    public function __construct(
        public string $id,
        public string $ownerId,
        public string $category,
        public string $date,
        public string $period,
        public string $amount,
        public ?string $quantity,
        public ?string $unit,
        public ?string $transactionId,
        public ?string $billId,
        public ?string $sourceName,
        public ?string $notes
    ) {
        if (!ConsumptionValidation::validId($id) || !ConsumptionValidation::validId($ownerId)
            || !ConsumptionValidation::validCategory($category)
            || !ConsumptionValidation::validDate($date)
            || !ConsumptionValidation::validPeriod($period)
            || $period !== substr($date, 0, 7)
            || !ConsumptionValidation::validAmount($amount)) {
            throw new InvalidArgumentException('The consumption record is invalid.');
        }
        ConsumptionValidation::quantityUnit($quantity, $unit);
        foreach ([$transactionId, $billId] as $link) {
            if ($link !== null && !ConsumptionValidation::validId($link)) {
                throw new InvalidArgumentException('The consumption record is invalid.');
            }
        }
        if ($transactionId !== null && $billId !== null) {
            throw new InvalidArgumentException('A consumption record can link to only one underlying movement.');
        }
    }
}
