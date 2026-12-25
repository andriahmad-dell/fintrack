<?php

declare(strict_types=1);

namespace FinTrack\Domain\Reports;

use DateTimeImmutable;
use InvalidArgumentException;

final readonly class ReportPeriod
{
    private const INCOME_BASES = ['earning_period', 'received_date'];
    private const BILL_BASES = ['due_date', 'payment_date'];

    public function __construct(
        public string $id,
        public string $ownerId,
        public string $periodType,
        public string $startDate,
        public string $endDate,
        public string $dateBasis,
        public string $incomeBasis,
        public string $billBasis
    ) {
        if (
            !self::isPositiveId($id)
            || !self::isPositiveId($ownerId)
            || self::compareIds($id, '18446744073709551615') > 0
            || self::compareIds($ownerId, '18446744073709551615') > 0
        ) {
            throw new InvalidArgumentException('Report period identifiers must be positive integers.');
        }

        if (!in_array($periodType, ['monthly', 'range', 'annual'], true)) {
            throw new InvalidArgumentException('Report period type is invalid.');
        }

        if (!self::validPeriodBounds($periodType, $startDate, $endDate)) {
            throw new InvalidArgumentException('Report period dates are invalid.');
        }

        if (
            $dateBasis !== 'source_specific'
            || !in_array($incomeBasis, self::INCOME_BASES, true)
            || !in_array($billBasis, self::BILL_BASES, true)
        ) {
            throw new InvalidArgumentException('Report period date basis is invalid.');
        }
    }

    /**
     * @return array{
     *     period: string,
     *     period_type: string,
     *     start_date: string,
     *     end_date: string,
     *     date_basis: string,
     *     income_basis: string,
     *     bill_basis: string
     * }
     */
    public static function parse(string $period, string $incomeBasis = 'earning_period', string $billBasis = 'due_date'): array
    {
        if (!in_array($incomeBasis, self::INCOME_BASES, true)) {
            throw new ReportValidationException('income_basis', 'Choose an available income date basis.');
        }

        if (!in_array($billBasis, self::BILL_BASES, true)) {
            throw new ReportValidationException('bill_basis', 'Choose an available bill date basis.');
        }

        if (preg_match('/\A([0-9]{4})-(0[1-9]|1[0-2])\z/', $period, $matches) === 1) {
            $year = (int) $matches[1];
            $month = (int) $matches[2];

            if ($year < 1000) {
                throw new ReportValidationException('period', 'Enter a period supported by the database date range.');
            }

            $startDate = sprintf('%04d-%02d-01', $year, $month);
            $endDate = (new DateTimeImmutable($startDate))->modify('last day of this month')->format('Y-m-d');
            $periodType = 'monthly';
        } elseif (preg_match('/\A([0-9]{4})\z/', $period, $matches) === 1) {
            $year = (int) $matches[1];

            if ($year < 1000) {
                throw new ReportValidationException('period', 'Enter a period supported by the database date range.');
            }

            $startDate = sprintf('%04d-01-01', $year);
            $endDate = sprintf('%04d-12-31', $year);
            $periodType = 'annual';
        } elseif (
            preg_match('/\A([0-9]{4}-[0-9]{2}-[0-9]{2})\.\.([0-9]{4}-[0-9]{2}-[0-9]{2})\z/', $period, $matches) === 1
        ) {
            $startDate = $matches[1];
            $endDate = $matches[2];
            $periodType = 'range';

            if (!self::validPeriodBounds($periodType, $startDate, $endDate)) {
                throw new ReportValidationException('period', 'Enter a valid ordered date range.');
            }
        } else {
            throw new ReportValidationException(
                'period',
                'Enter a month (YYYY-MM), year (YYYY), or date range (YYYY-MM-DD..YYYY-MM-DD).'
            );
        }

        return [
            'period' => $period,
            'period_type' => $periodType,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'date_basis' => 'source_specific',
            'income_basis' => $incomeBasis,
            'bill_basis' => $billBasis,
        ];
    }

    /**
     * @param array<string, string> $selection
     * @return array<string, string>|null
     */
    public static function comparisonSelection(array $selection): ?array
    {
        $type = $selection['period_type'] ?? null;
        $start = self::date($selection['start_date'] ?? '');
        $end = self::date($selection['end_date'] ?? '');

        if ($start === null || $end === null) {
            throw new InvalidArgumentException('Report period selection is invalid.');
        }

        if ($type === 'monthly') {
            if ($start->format('Y-m') === '0001-01') {
                return null;
            }

            $comparisonStart = $start->modify('-1 month')->modify('first day of this month');
            $comparisonEnd = $comparisonStart->modify('last day of this month');
            $period = $comparisonStart->format('Y-m');
        } elseif ($type === 'annual') {
            if ($start->format('Y') === '0001') {
                return null;
            }

            $comparisonStart = $start->modify('-1 year');
            $comparisonEnd = $comparisonStart->setDate((int) $comparisonStart->format('Y'), 12, 31);
            $period = $comparisonStart->format('Y');
        } elseif ($type === 'range') {
            $length = $start->diff($end)->days;

            if ($length === false) {
                throw new InvalidArgumentException('Report range length could not be calculated.');
            }

            $comparisonEnd = $start->modify('-1 day');
            $comparisonStart = $comparisonEnd->modify('-' . $length . ' days');

            if ($comparisonStart->format('Y') === '0000') {
                return null;
            }

            $period = $comparisonStart->format('Y-m-d') . '..' . $comparisonEnd->format('Y-m-d');
        } else {
            throw new InvalidArgumentException('Report period type is invalid.');
        }

        return [
            'period' => $period,
            'period_type' => $type,
            'start_date' => $comparisonStart->format('Y-m-d'),
            'end_date' => $comparisonEnd->format('Y-m-d'),
            'date_basis' => $selection['date_basis'],
            'income_basis' => $selection['income_basis'],
            'bill_basis' => $selection['bill_basis'],
        ];
    }

    /**
     * @return array{
     *     id: string,
     *     owner_id: string,
     *     period: string,
     *     period_type: string,
     *     start_date: string,
     *     end_date: string,
     *     date_basis: string,
     *     income_basis: string,
     *     bill_basis: string
     * }
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'owner_id' => $this->ownerId,
            'period' => match ($this->periodType) {
                'monthly' => substr($this->startDate, 0, 7),
                'annual' => substr($this->startDate, 0, 4),
                'range' => $this->startDate . '..' . $this->endDate,
            },
            'period_type' => $this->periodType,
            'start_date' => $this->startDate,
            'end_date' => $this->endDate,
            'date_basis' => $this->dateBasis,
            'income_basis' => $this->incomeBasis,
            'bill_basis' => $this->billBasis,
        ];
    }

    private static function validPeriodBounds(string $type, string $start, string $end): bool
    {
        $startDate = self::date($start);
        $endDate = self::date($end);

        if ($startDate === null || $endDate === null || $start > $end) {
            return false;
        }

        return match ($type) {
            'monthly' => $startDate->format('d') === '01'
                && $endDate->format('Y-m') === $startDate->format('Y-m')
                && $endDate->format('d') === $endDate->modify('last day of this month')->format('d'),
            'annual' => $startDate->format('m-d') === '01-01'
                && $endDate->format('Y') === $startDate->format('Y')
                && $endDate->format('m-d') === '12-31',
            'range' => true,
            default => false,
        };
    }

    private static function date(string $value): ?DateTimeImmutable
    {
        if (
            preg_match('/\A(?:1[0-9]{3}|[2-9][0-9]{3})-(?:0[1-9]|1[0-2])-(?:0[1-9]|[12][0-9]|3[01])\z/', $value) !== 1
            || !checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))
        ) {
            return null;
        }

        return DateTimeImmutable::createFromFormat('!Y-m-d', $value) ?: null;
    }

    private static function isPositiveId(string $id): bool
    {
        return preg_match('/\A[1-9][0-9]{0,19}\z/', $id) === 1;
    }

    private static function compareIds(string $left, string $right): int
    {
        $lengthComparison = strlen($left) <=> strlen($right);

        return $lengthComparison !== 0 ? $lengthComparison : strcmp($left, $right);
    }
}
