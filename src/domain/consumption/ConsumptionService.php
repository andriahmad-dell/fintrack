<?php

declare(strict_types=1);

namespace FinTrack\Domain\Consumption;

use FinTrack\Domain\Finance\Money;
use FinTrack\Persistence\ConsumptionRepository;
use FinTrack\Support\HttpException;
use InvalidArgumentException;

final class ConsumptionService
{
    public function __construct(private readonly ConsumptionRepository $repository)
    {
    }

    /** @param array<string,mixed> $input */
    public function create(string $ownerId, array $input): ConsumptionRecord
    {
        $values = $this->validate($ownerId, $input);
        try {
            return $this->repository->create($ownerId, $values);
        } catch (HttpException $exception) {
            throw $exception;
        }
    }

    /** @param array<string,mixed> $input */
    public function update(string $ownerId, string $recordId, array $input): ConsumptionRecord
    {
        if (!ConsumptionValidation::validId($recordId)) {
            throw new InvalidArgumentException('A valid record ID is required.');
        }
        $values = $this->validate($ownerId, $input);
        return $this->repository->update($ownerId, $recordId, $values);
    }

    public function find(string $ownerId, string $recordId): ?ConsumptionRecord
    {
        $this->assertOwner($ownerId);
        if (!ConsumptionValidation::validId($recordId)) {
            throw new InvalidArgumentException('A valid record ID is required.');
        }
        return $this->repository->findByOwnerAndId($ownerId, $recordId);
    }

    /** @return list<ConsumptionRecord> */
    public function findForPeriod(string $ownerId, string $startDate, string $endDate, ?string $category = null): array
    {
        $this->assertOwner($ownerId);
        if (!ConsumptionValidation::validDate($startDate) || !ConsumptionValidation::validDate($endDate) || $endDate < $startDate) {
            throw new InvalidArgumentException('Select a valid period.');
        }
        if ($category !== null && !ConsumptionValidation::validCategory($category)) {
            throw new InvalidArgumentException('Choose a supported category.');
        }
        return $this->repository->findForPeriod($ownerId, $startDate, $endDate, $category);
    }

    public function compatibleUnit(string $leftUnit, string $rightUnit): bool
    {
        return ConsumptionValidation::compatible($leftUnit, $rightUnit);
    }

    /** @param array<string,mixed> $input
     * @return array<string,mixed>
     */
    private function validate(string $ownerId, array $input): array
    {
        $this->assertOwner($ownerId);
        $allowed = ['category', 'date', 'amount', 'quantity', 'unit', 'transaction_id', 'bill_id', 'source_name', 'notes'];
        foreach (array_keys($input) as $key) {
            if (!is_string($key) || !in_array($key, $allowed, true)) {
                throw new InvalidArgumentException('The request contains an unsupported field.');
            }
        }
        $category = $input['category'] ?? null;
        $date = $input['date'] ?? null;
        $amount = $input['amount'] ?? null;
        if (!is_string($category) || !ConsumptionValidation::validCategory($category)) {
            throw new InvalidArgumentException('Choose a supported category.');
        }
        if (!is_string($date) || !ConsumptionValidation::validDate($date)) {
            throw new InvalidArgumentException('Enter a valid date.');
        }
        if (!is_string($amount) && !is_int($amount)) {
            throw new InvalidArgumentException('Enter a positive whole-rupiah amount.');
        }
        try {
            $money = Money::fromIdr($amount);
        } catch (InvalidArgumentException) {
            throw new InvalidArgumentException('Enter a positive whole-rupiah amount.');
        }
        if (str_starts_with((string) $money, '-') || (string) $money === '0') {
            throw new InvalidArgumentException('The amount must be greater than zero.');
        }
        $quantity = $input['quantity'] ?? null;
        $unit = $input['unit'] ?? null;
        if (is_string($quantity)) {
            $quantity = trim($quantity);
        }
        if (is_string($unit)) {
            $unit = trim($unit);
        }
        if ($quantity === '' || $quantity === 0) {
            $quantity = null;
        }
        if ($unit === '') {
            $unit = null;
        }
        try {
            ConsumptionValidation::quantityUnit($quantity, $unit);
        } catch (InvalidArgumentException $exception) {
            throw $exception;
        }
        $transactionId = $input['transaction_id'] ?? null;
        $billId = $input['bill_id'] ?? null;
        foreach ([$transactionId, $billId] as $link) {
            if ($link !== null && (!is_string($link) || !ConsumptionValidation::validId($link))) {
                throw new InvalidArgumentException('A linked record ID is invalid.');
            }
        }
        if ($transactionId !== null && $billId !== null) {
            throw new InvalidArgumentException('Link at most one expense or bill settlement.');
        }
        $sourceName = $input['source_name'] ?? null;
        $notes = $input['notes'] ?? null;
        if ($sourceName !== null && (!is_string($sourceName) || strlen(trim($sourceName)) > 200)) {
            throw new InvalidArgumentException('The source name is invalid.');
        }
        if ($notes !== null && (!is_string($notes) || strlen($notes) > 5000)) {
            throw new InvalidArgumentException('The notes are invalid.');
        }
        return [
            'category' => $category,
            'date' => $date,
            'period' => substr($date, 0, 7),
            'amount' => (string) $money,
            'quantity' => $quantity,
            'unit' => $unit,
            'transaction_id' => $transactionId,
            'bill_id' => $billId,
            'source_name' => $sourceName === null ? null : trim($sourceName),
            'notes' => $notes,
        ];
    }

    private function assertOwner(string $ownerId): void
    {
        if (!ConsumptionValidation::validId($ownerId)) {
            throw new HttpException(401, 'Authentication is required.');
        }
    }
}
