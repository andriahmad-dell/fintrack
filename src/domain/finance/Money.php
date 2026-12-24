<?php

declare(strict_types=1);

namespace FinTrack\Domain\Finance;

use InvalidArgumentException;

final readonly class Money
{
    private function __construct(private string $idr)
    {
    }

    public static function fromIdr(string|int $amount): self
    {
        $value = (string) $amount;

        if (preg_match('/\A-?\d+\z/', $value) !== 1) {
            throw new InvalidArgumentException('IDR amounts must be whole rupiah integers.');
        }

        $negative = str_starts_with($value, '-');
        $digits = self::normalizeDigits($negative ? substr($value, 1) : $value);

        return self::fromParts($negative, $digits);
    }

    public function add(self $other): self
    {
        [$leftNegative, $leftDigits] = self::parts($this->idr);
        [$rightNegative, $rightDigits] = self::parts($other->idr);

        if ($leftNegative === $rightNegative) {
            return self::fromParts($leftNegative, self::addAbs($leftDigits, $rightDigits));
        }

        $comparison = self::compareAbs($leftDigits, $rightDigits);

        if ($comparison === 0) {
            return self::fromParts(false, '0');
        }

        if ($comparison > 0) {
            return self::fromParts($leftNegative, self::subtractAbs($leftDigits, $rightDigits));
        }

        return self::fromParts($rightNegative, self::subtractAbs($rightDigits, $leftDigits));
    }

    public function subtract(self $other): self
    {
        [$negative, $digits] = self::parts($other->idr);

        return $this->add(self::fromParts(!$negative, $digits));
    }

    public function applyPercentage(string $percentage): self
    {
        if (preg_match('/\A(?:0|[1-9]\d*)(?:\.(\d{1,8}))?\z/', $percentage, $matches) !== 1) {
            throw new InvalidArgumentException('Percentage must be a non-negative decimal with up to 8 places.');
        }

        [$negative, $amountDigits] = self::parts($this->idr);
        $fraction = $matches[1] ?? '';
        $rateDigits = str_replace('.', '', $percentage);
        $product = self::multiplyAbs($amountDigits, self::normalizeDigits($rateDigits));
        $decimalPlaces = strlen($fraction) + 2;
        $wholeLength = strlen($product) - $decimalPlaces;
        $wholeDigits = $wholeLength > 0 ? substr($product, 0, $wholeLength) : '0';
        $firstDiscardedDigit = $wholeLength >= 0 ? $product[$wholeLength] : '0';

        if ($firstDiscardedDigit >= '5') {
            $wholeDigits = self::incrementAbs($wholeDigits);
        }

        return self::fromParts($negative, $wholeDigits);
    }

    public function __toString(): string
    {
        return $this->idr;
    }

    /**
     * @return array{bool, string}
     */
    private static function parts(string $value): array
    {
        $negative = str_starts_with($value, '-');

        return [$negative, $negative ? substr($value, 1) : $value];
    }

    private static function fromParts(bool $negative, string $digits): self
    {
        $digits = self::normalizeDigits($digits);

        if (strlen($digits) > 20) {
            throw new InvalidArgumentException('IDR amount exceeds DECIMAL(20,0) precision.');
        }

        return new self($negative && $digits !== '0' ? '-' . $digits : $digits);
    }

    private static function normalizeDigits(string $digits): string
    {
        $normalized = ltrim($digits, '0');

        return $normalized === '' ? '0' : $normalized;
    }

    private static function compareAbs(string $left, string $right): int
    {
        $lengthComparison = strlen($left) <=> strlen($right);

        return $lengthComparison !== 0 ? $lengthComparison : strcmp($left, $right);
    }

    private static function addAbs(string $left, string $right): string
    {
        $leftIndex = strlen($left) - 1;
        $rightIndex = strlen($right) - 1;
        $carry = 0;
        $result = '';

        while ($leftIndex >= 0 || $rightIndex >= 0 || $carry > 0) {
            $sum = $carry;
            $sum += $leftIndex >= 0 ? ord($left[$leftIndex--]) - 48 : 0;
            $sum += $rightIndex >= 0 ? ord($right[$rightIndex--]) - 48 : 0;
            $result = (string) ($sum % 10) . $result;
            $carry = intdiv($sum, 10);
        }

        return self::normalizeDigits($result);
    }

    private static function subtractAbs(string $larger, string $smaller): string
    {
        $largerIndex = strlen($larger) - 1;
        $smallerIndex = strlen($smaller) - 1;
        $borrow = 0;
        $result = '';

        while ($largerIndex >= 0) {
            $digit = ord($larger[$largerIndex--]) - 48 - $borrow;
            $subtrahend = $smallerIndex >= 0 ? ord($smaller[$smallerIndex--]) - 48 : 0;
            $borrow = $digit < $subtrahend ? 1 : 0;
            $result = (string) (($digit - $subtrahend + ($borrow * 10)) % 10) . $result;
        }

        return self::normalizeDigits($result);
    }

    private static function multiplyAbs(string $left, string $right): string
    {
        if ($left === '0' || $right === '0') {
            return '0';
        }

        $leftLength = strlen($left);
        $rightLength = strlen($right);
        $digits = array_fill(0, $leftLength + $rightLength, 0);

        for ($leftIndex = $leftLength - 1; $leftIndex >= 0; --$leftIndex) {
            for ($rightIndex = $rightLength - 1; $rightIndex >= 0; --$rightIndex) {
                $position = $leftIndex + $rightIndex + 1;
                $product = ((ord($left[$leftIndex]) - 48) * (ord($right[$rightIndex]) - 48)) + $digits[$position];
                $digits[$position] = $product % 10;
                $digits[$position - 1] += intdiv($product, 10);
            }
        }

        return self::normalizeDigits(implode('', $digits));
    }

    private static function incrementAbs(string $digits): string
    {
        return self::addAbs($digits, '1');
    }
}
