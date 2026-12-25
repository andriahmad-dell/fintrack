<?php

declare(strict_types=1);

namespace FinTrack\Domain\Finance;

use InvalidArgumentException;

final readonly class Account
{
    public const VALID_TYPES = ['bank', 'cash', 'card', 'digital_wallet'];
    public const VALID_STATUSES = ['active', 'archived'];

    public string $id;
    public string $ownerId;
    public string $name;
    public ?string $provider;
    public string $accountType;
    public ?string $identifierMasked;
    public string $openingBalance;
    public string $openingDate;
    public string $status;
    public ?string $seedAccountKey;

    public function __construct(
        string $id,
        string $ownerId,
        string $name,
        ?string $provider,
        string $accountType,
        ?string $identifierMasked,
        string $openingBalance,
        string $openingDate,
        string $status = 'active',
        ?string $seedAccountKey = null
    ) {
        self::assertId($id, 'Account.id');
        self::assertId($ownerId, 'Account.owner_id');

        $name = trim($name);
        self::assertRequiredText($name, 120, 'Account.name');

        if ($provider !== null) {
            $provider = trim($provider);

            if ($provider === '') {
                $provider = null;
            } else {
                self::assertRequiredText($provider, 120, 'Account.provider');
            }
        }

        if (!in_array($accountType, self::VALID_TYPES, true)) {
            throw new InvalidArgumentException('Account.account_type is invalid.');
        }

        if ($identifierMasked !== null) {
            $identifierMasked = trim($identifierMasked);

            if ($identifierMasked === '') {
                $identifierMasked = null;
            } else {
                self::assertSafeMaskedIdentifier($identifierMasked);
            }
        }

        try {
            $normalizedBalance = (string) Money::fromIdr($openingBalance);
        } catch (InvalidArgumentException) {
            throw new InvalidArgumentException('Account.opening_balance must be a whole-IDR amount.');
        }

        self::assertDate($openingDate, 'Account.opening_date');

        if (!in_array($status, self::VALID_STATUSES, true)) {
            throw new InvalidArgumentException('Account.status must be active or archived.');
        }

        if (
            $seedAccountKey !== null
            && (
                $seedAccountKey === ''
                || strlen($seedAccountKey) > 100
                || preg_match('/\A[\x20-\x7E]+\z/', $seedAccountKey) !== 1
            )
        ) {
            throw new InvalidArgumentException('Account.seed_account_key must be printable ASCII up to 100 characters.');
        }

        $this->id = $id;
        $this->ownerId = $ownerId;
        $this->name = $name;
        $this->provider = $provider;
        $this->accountType = $accountType;
        $this->identifierMasked = $identifierMasked;
        $this->openingBalance = $normalizedBalance;
        $this->openingDate = $openingDate;
        $this->status = $status;
        $this->seedAccountKey = $seedAccountKey;
    }

    public static function assertSafeMaskedIdentifier(string $value): void
    {
        $length = preg_match_all('/./us', $value);

        if (
            preg_match('//u', $value) !== 1
            || $length === false
            || $length > 64
        ) {
            throw new InvalidArgumentException('Account.identifier_masked must be valid text up to 64 characters.');
        }

        // Reject credential-like keywords (even when followed by digits such as password123 or PIN1234).
        if (preg_match('/(?:^|[^a-zA-Z])(?:password|passwd|passcode|pin|cvv|cvc|otp|secret|iban|routing)(?:$|[^a-zA-Z])/i', $value) === 1) {
            throw new InvalidArgumentException('Account.identifier_masked cannot contain credentials or full identifiers.');
        }

        // Reject IBAN-like strings (country code + 2 check digits + 10+ alphanumeric).
        $compact = preg_replace('/[\s\-_]/', '', $value) ?? '';

        if (preg_match('/\A[A-Z]{2}\d{2}[A-Z0-9]{10,}\z/i', $compact) === 1) {
            throw new InvalidArgumentException('Account.identifier_masked cannot contain a full account identifier.');
        }

        // Reject unmasked long numeric runs (6+ consecutive digits) or 8+ total digits.
        $digitCount = preg_match_all('/\d/', $value);

        if (
            preg_match('/\d{6,}/', $value) === 1
            || ($digitCount !== false && $digitCount >= 8)
        ) {
            throw new InvalidArgumentException('Account.identifier_masked must be a non-identifying label or masked suffix only.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'provider' => $this->provider,
            'account_type' => $this->accountType,
            'identifier_masked' => $this->identifierMasked,
            'opening_balance' => $this->openingBalance,
            'opening_date' => $this->openingDate,
            'status' => $this->status,
        ];
    }

    private static function assertRequiredText(string $value, int $maximumLength, string $field): void
    {
        $length = preg_match_all('/./us', $value);

        if (
            preg_match('//u', $value) !== 1
            || $value === ''
            || $length === false
            || $length > $maximumLength
        ) {
            throw new InvalidArgumentException(sprintf('%s is required and at most %d characters.', $field, $maximumLength));
        }
    }

    private static function assertDate(string $date, string $field): void
    {
        if (
            preg_match('/\A[0-9]{4}-(?:0[1-9]|1[0-2])-[0-9]{2}\z/', $date) !== 1
            || !checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))
        ) {
            throw new InvalidArgumentException($field . ' must be a valid calendar date.');
        }
    }

    private static function assertId(string $id, string $field): void
    {
        if (
            preg_match('/\A[1-9][0-9]{0,19}\z/', $id) !== 1
            || self::compareDigits($id, '18446744073709551615') > 0
        ) {
            throw new InvalidArgumentException($field . ' must be a positive BIGINT UNSIGNED identifier.');
        }
    }

    private static function compareDigits(string $left, string $right): int
    {
        $lengthComparison = strlen($left) <=> strlen($right);

        return $lengthComparison !== 0 ? $lengthComparison : strcmp($left, $right);
    }
}
