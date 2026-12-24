<?php

declare(strict_types=1);

namespace FinTrack\Domain\Finance;

use FinTrack\Persistence\IncomeSourceRepository;

class IncomeSourceService
{
    public function __construct(private readonly IncomeSourceRepository $repository)
    {
    }

    /**
     * @return list<IncomeSource>
     */
    public function findAll(string $ownerId): array
    {
        $this->assertId($ownerId, 'owner_id');

        return $this->repository->findAllByOwner($ownerId);
    }

    /**
     * @param array<string, mixed> $input
     */
    public function create(string $ownerId, array $input): IncomeSource
    {
        $this->assertId($ownerId, 'owner_id');
        $this->assertAllowedKeys($input, ['name']);

        return $this->repository->create($ownerId, $this->requiredName($input));
    }

    public function setStatus(string $ownerId, string $sourceId, string $status): IncomeSource
    {
        $this->assertId($ownerId, 'owner_id');
        $this->assertId($sourceId, 'id');

        if (!in_array($status, ['active', 'inactive'], true)) {
            throw new IncomeSourceValidationException('status', 'Select active or inactive.');
        }

        return $this->repository->setStatus($ownerId, $sourceId, $status);
    }

    /**
     * @param array<string, mixed> $input
     */
    private function requiredName(array $input): string
    {
        $value = $input['name'] ?? null;

        if (!is_string($value) || preg_match('//u', $value) !== 1) {
            throw new IncomeSourceValidationException('name', 'Enter a valid income-source name.');
        }

        $name = trim($value);
        $length = preg_match_all('/./us', $name);

        if ($name === '' || $length === false || $length > 120) {
            throw new IncomeSourceValidationException(
                'name',
                'The income-source name is required and must not exceed 120 characters.'
            );
        }

        return $name;
    }

    /**
     * @param array<string, mixed> $input
     * @param list<string> $allowed
     */
    private function assertAllowedKeys(array $input, array $allowed): void
    {
        foreach (array_keys($input) as $key) {
            if (!is_string($key) || !in_array($key, $allowed, true)) {
                throw new IncomeSourceValidationException('request', 'The request contains an unsupported field.');
            }
        }
    }

    private function assertId(string $id, string $field): void
    {
        if (
            preg_match('/\A[1-9][0-9]{0,19}\z/', $id) !== 1
            || self::compareDigits($id, '18446744073709551615') > 0
        ) {
            throw new IncomeSourceValidationException($field, 'This identifier is invalid.');
        }
    }

    private static function compareDigits(string $left, string $right): int
    {
        $lengthComparison = strlen($left) <=> strlen($right);

        return $lengthComparison !== 0 ? $lengthComparison : strcmp($left, $right);
    }
}
