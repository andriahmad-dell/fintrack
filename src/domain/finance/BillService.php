<?php

declare(strict_types=1);

namespace FinTrack\Domain\Finance;

use FinTrack\Persistence\BillRepository;
use FinTrack\Support\HttpException;
use InvalidArgumentException;
use PDOException;

class BillService
{
    public function __construct(private readonly BillRepository $repository)
    {
    }

    /**
     * @return list<Bill>
     */
    public function findForMonth(string $ownerId, string $month): array
    {
        $this->assertId($ownerId, 'owner_id');
        $this->assertMonth($month);

        return $this->repository->findForMonth($ownerId, $month);
    }

    public function findByOwnerAndId(string $ownerId, string $billId): ?Bill
    {
        $this->assertId($ownerId, 'owner_id');
        $this->assertId($billId, 'id');

        return $this->repository->findByOwnerAndId($ownerId, $billId);
    }

    /**
     * @return list<BillSeries>
     */
    public function findSeries(string $ownerId): array
    {
        $this->assertId($ownerId, 'owner_id');

        return $this->repository->findSeries($ownerId);
    }

    /**
     * @return list<array{id: string, name: string, account_type: string, identifier_masked: ?string}>
     */
    public function findPaymentAccounts(string $ownerId): array
    {
        $this->assertId($ownerId, 'owner_id');

        return $this->repository->findPaymentAccounts($ownerId);
    }

    /**
     * @param array<string, mixed> $input
     */
    public function createOneTime(string $ownerId, array $input): Bill
    {
        $this->assertId($ownerId, 'owner_id');
        $this->assertAllowedKeys($input, ['name', 'category', 'due_date', 'notes']);
        $bill = [
            'name' => $this->requiredText($input, 'name', 120),
            'category' => $this->requiredText($input, 'category', 100),
            'due_date' => $this->requiredDate($input, 'due_date'),
            'notes' => $this->optionalNotes($input, 'notes'),
        ];

        return $this->repository->createOneTime($ownerId, $bill);
    }

    /** @param array<string, mixed> $input */
    public function correctOccurrence(string $ownerId, string $billId, array $input): Bill
    {
        $this->assertId($ownerId, 'owner_id');
        $this->assertId($billId, 'id');
        $this->assertAllowedKeys($input, ['name', 'category', 'due_date', 'notes']);
        try {
            return $this->repository->correctOccurrence($ownerId, $billId, [
                'name' => $this->requiredText($input, 'name', 120),
                'category' => $this->requiredText($input, 'category', 100),
                'due_date' => $this->requiredDate($input, 'due_date'),
                'notes' => $this->optionalNotes($input, 'notes'),
            ]);
        } catch (PDOException $exception) {
            if (self::isDuplicateOccurrence($exception)) {
                throw new BillConflictException('due_date', 'An occurrence already exists for this due date.', $exception);
            }
            throw $exception;
        }
    }

    public function cancelOccurrence(string $ownerId, string $billId): Bill
    {
        $this->assertId($ownerId, 'owner_id');
        $this->assertId($billId, 'id');
        return $this->repository->cancelOccurrence($ownerId, $billId);
    }

    /**
     * @param array<string, mixed> $input
     */
    public function createSeries(string $ownerId, array $input): BillSeries
    {
        $this->assertId($ownerId, 'owner_id');
        $this->assertAllowedKeys($input, ['name', 'category', 'recurrence', 'anchor_due_date', 'notes']);
        $recurrence = $this->requiredText($input, 'recurrence', 20);

        if (!in_array($recurrence, ['monthly', 'quarterly', 'yearly'], true)) {
            throw new BillValidationException('recurrence', 'Choose monthly, quarterly, or yearly recurrence.');
        }

        $anchorDate = $this->requiredDate($input, 'anchor_due_date');

        return $this->repository->createSeries($ownerId, [
            'name' => $this->requiredText($input, 'name', 120),
            'category' => $this->requiredText($input, 'category', 100),
            'recurrence' => $recurrence,
            'anchor_due_date' => $anchorDate,
            'anchor_day' => (int) substr($anchorDate, 8, 2),
            'notes' => $this->optionalNotes($input, 'notes'),
        ]);
    }

    public function approveNextOccurrence(string $ownerId, string $seriesId, string $expectedDueDate): Bill
    {
        $this->assertId($ownerId, 'owner_id');
        $this->assertId($seriesId, 'id');
        $this->assertDateValue('expected_due_date', $expectedDueDate);

        try {
            return $this->repository->approveNextOccurrence($ownerId, $seriesId, $expectedDueDate);
        } catch (PDOException $exception) {
            if (self::isDuplicateOccurrence($exception)) {
                throw new BillConflictException(
                    'expected_due_date',
                    'An occurrence already exists for this due date.',
                    $exception
                );
            }

            throw $exception;
        }
    }

    /**
     * @param array<string, mixed> $input
     */
    public function updateSeries(string $ownerId, string $seriesId, array $input): BillSeries
    {
        $this->assertId($ownerId, 'owner_id');
        $this->assertId($seriesId, 'id');
        $this->assertAllowedKeys($input, ['name', 'category', 'recurrence', 'next_due_date', 'notes']);
        $recurrence = $this->requiredText($input, 'recurrence', 20);

        if (!in_array($recurrence, ['monthly', 'quarterly', 'yearly'], true)) {
            throw new BillValidationException('recurrence', 'Choose monthly, quarterly, or yearly recurrence.');
        }

        return $this->repository->updateSeries($ownerId, $seriesId, [
            'name' => $this->requiredText($input, 'name', 120),
            'category' => $this->requiredText($input, 'category', 100),
            'recurrence' => $recurrence,
            'next_due_date' => $this->requiredDate($input, 'next_due_date'),
            'notes' => $this->optionalNotes($input, 'notes'),
        ]);
    }

    public function setSeriesStatus(string $ownerId, string $seriesId, string $status): BillSeries
    {
        $this->assertId($ownerId, 'owner_id');
        $this->assertId($seriesId, 'id');

        if (!in_array($status, ['active', 'paused', 'inactive'], true)) {
            throw new BillValidationException('status', 'Choose active, paused, or inactive.');
        }

        return $this->repository->setSeriesStatus($ownerId, $seriesId, $status);
    }

    /**
     * @param array<string, mixed> $input
     */
    public function settle(string $ownerId, string $billId, array $input): Bill
    {
        $this->assertId($ownerId, 'owner_id');
        $this->assertId($billId, 'id');
        $this->assertAllowedKeys($input, [
            'actual_amount',
            'paid_date',
            'payment_account_id',
            'payment_method',
            'notes',
        ]);
        $amountValue = $input['actual_amount'] ?? null;

        if (!is_string($amountValue) && !is_int($amountValue)) {
            throw new BillValidationException('actual_amount', 'Enter a positive whole-rupiah amount.');
        }

        try {
            $amount = Money::fromIdr($amountValue);
        } catch (InvalidArgumentException) {
            throw new BillValidationException('actual_amount', 'Enter a positive whole-rupiah amount.');
        }

        if (str_starts_with((string) $amount, '-') || (string) $amount === '0') {
            throw new BillValidationException('actual_amount', 'The actual amount must be greater than zero.');
        }

        $accountId = $this->optionalId($input, 'payment_account_id');
        $method = $this->optionalText($input, 'payment_method', 120);

        return $this->repository->settle($ownerId, $billId, [
            'actual_amount' => (string) $amount,
            'paid_date' => $this->requiredDate($input, 'paid_date'),
            'payment_account_id' => $accountId,
            'payment_method' => $method,
            'notes' => $this->optionalNotes($input, 'notes'),
        ]);
    }

    private function requiredText(array $input, string $field, int $maximumLength): string
    {
        $value = $input[$field] ?? null;

        if (!is_string($value) || preg_match('//u', $value) !== 1) {
            throw new BillValidationException($field, 'This field must contain valid text.');
        }

        $value = trim($value);
        $length = preg_match_all('/./us', $value);

        if ($value === '' || $length === false || $length > $maximumLength) {
            throw new BillValidationException(
                $field,
                sprintf('This field is required and must not exceed %d characters.', $maximumLength)
            );
        }

        return $value;
    }

    private function optionalText(array $input, string $field, int $maximumLength): ?string
    {
        if (!array_key_exists($field, $input) || $input[$field] === null || $input[$field] === '') {
            return null;
        }

        return $this->requiredText($input, $field, $maximumLength);
    }

    private function optionalNotes(array $input, string $field): ?string
    {
        if (!array_key_exists($field, $input) || $input[$field] === null) {
            return null;
        }

        $value = $input[$field];

        if (!is_string($value) || preg_match('//u', $value) !== 1) {
            throw new BillValidationException($field, 'Notes must contain valid text.');
        }

        return $value;
    }

    private function requiredDate(array $input, string $field): string
    {
        $value = $input[$field] ?? null;

        if (!is_string($value)) {
            throw new BillValidationException($field, 'Select a valid date.');
        }

        $this->assertDateValue($field, $value);

        return $value;
    }

    private function assertDateValue(string $field, string $value): void
    {
        if (
            preg_match('/\A[0-9]{4}-(?:0[1-9]|1[0-2])-[0-9]{2}\z/', $value) !== 1
            || !checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))
        ) {
            throw new BillValidationException($field, 'Select a valid date.');
        }
    }

    private function optionalId(array $input, string $field): ?string
    {
        if (!array_key_exists($field, $input) || $input[$field] === null || $input[$field] === '') {
            return null;
        }

        $value = $input[$field];

        if (!is_string($value) && !is_int($value)) {
            throw new BillValidationException($field, 'This identifier is invalid.');
        }

        $id = (string) $value;
        $this->assertId($id, $field);

        return $id;
    }

    private function assertId(string $id, string $field): void
    {
        if (
            preg_match('/\A[1-9][0-9]{0,19}\z/', $id) !== 1
            || self::compareDigits($id, '18446744073709551615') > 0
        ) {
            throw new BillValidationException($field, 'This identifier is invalid.');
        }
    }

    private function assertMonth(string $month): void
    {
        if (preg_match('/\A(?!0000)[0-9]{4}-(?:0[1-9]|1[0-2])\z/', $month) !== 1) {
            throw new BillValidationException('month', 'Select a valid bill month.');
        }
    }

    /**
     * @param list<string> $allowed
     */
    private function assertAllowedKeys(array $input, array $allowed): void
    {
        foreach (array_keys($input) as $key) {
            if (!is_string($key) || !in_array($key, $allowed, true)) {
                throw new BillValidationException('request', 'The request contains an unsupported field.');
            }
        }
    }

    private static function isDuplicateOccurrence(PDOException $exception): bool
    {
        return is_array($exception->errorInfo)
            && (int) ($exception->errorInfo[1] ?? 0) === 1062
            && (str_contains($exception->getMessage(), 'uq_bills_series_due')
                || str_contains($exception->getMessage(), 'uq_bills_series_original_due'));
    }

    private static function compareDigits(string $left, string $right): int
    {
        $lengthComparison = strlen($left) <=> strlen($right);

        return $lengthComparison !== 0 ? $lengthComparison : strcmp($left, $right);
    }
}
