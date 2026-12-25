<?php

declare(strict_types=1);

namespace FinTrack\Domain\Payslips;

final class PayslipFieldMapper
{
    private const MONTHS = [
        'january' => '01',
        'jan' => '01',
        'januari' => '01',
        'february' => '02',
        'feb' => '02',
        'februari' => '02',
        'march' => '03',
        'mar' => '03',
        'maret' => '03',
        'april' => '04',
        'may' => '05',
        'mei' => '05',
        'june' => '06',
        'jun' => '06',
        'juni' => '06',
        'july' => '07',
        'jul' => '07',
        'juli' => '07',
        'august' => '08',
        'aug' => '08',
        'agustus' => '08',
        'september' => '09',
        'sep' => '09',
        'oktober' => '10',
        'october' => '10',
        'oct' => '10',
        'okt' => '10',
        'november' => '11',
        'nov' => '11',
        'desember' => '12',
        'december' => '12',
        'dec' => '12',
        'des' => '12',
    ];

    /**
     * @param array<string, mixed> $nativeFieldScores
     */
    public function map(PayslipDocumentText $document): PayslipExtractionResult
    {
        $candidates = [];
        $lineItems = [];
        $unknownFields = [];
        $lines = preg_split('/\R/u', $document->text);

        if (!is_array($lines)) {
            $lines = [];
        }

        foreach ($lines as $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            if (PayslipSensitiveData::isPaymentIdentifierLine($line)) {
                $unknownFields[] = ['field' => 'payment_identifier', 'reason' => 'excluded_sensitive_value'];
                continue;
            }

            if (preg_match('/\A([^:：\-]{1,80})\s*[:：\-]\s*(.*?)\s*\z/u', $line, $matches) !== 1) {
                continue;
            }

            $label = trim($matches[1]);
            $value = trim($matches[2]);
            $field = self::fieldForLabel($label);

            if ($field !== null) {
                $normalized = match ($field) {
                    'amount' => self::normalizeAmount($value),
                    'earning_period' => self::normalizePeriod($value),
                    'received_date' => self::normalizeDate($value),
                    default => $value,
                };

                if ($normalized === null || $normalized === '') {
                    $unknownFields[] = ['field' => $field, 'reason' => 'unknown'];
                    continue;
                }

                $candidates[$field][] = $normalized;
                continue;
            }

            if (PayslipSensitiveData::isSensitiveOrUnrelatedLabel($label)) {
                continue;
            }

            $amount = self::normalizeAmount($value);

            if ($amount !== null) {
                $lineItems[] = [
                    'component_type' => $label,
                    'amount' => $amount,
                    'evidence' => $line,
                ];
                continue;
            }

            $unknownFields[] = [
                'field' => self::fieldKey($label),
                'reason' => 'unknown',
            ];
        }

        $extractedFields = [];

        foreach (['amount', 'earning_period', 'received_date', 'source_name'] as $field) {
            $values = $candidates[$field] ?? [];

            if (count($values) > 1) {
                $unknownFields[] = ['field' => $field, 'reason' => 'ambiguous'];
                continue;
            }

            if ($values !== []) {
                $extractedFields[$field] = $values[0];
            } elseif (
                in_array($field, ['amount', 'earning_period'], true)
                && !self::hasFlag($unknownFields, $field, 'unknown')
            ) {
                $unknownFields[] = ['field' => $field, 'reason' => 'missing'];
            }
        }

        $confidenceByField = self::meaningfulFieldScores(
            $document->nativeFieldScores,
            $extractedFields,
            count($lineItems)
        );

        foreach (array_keys($extractedFields) as $field) {
            $score = $confidenceByField[$field] ?? null;

            if ($score === null) {
                $unknownFields[] = ['field' => $field, 'reason' => 'unscored'];
            } elseif ($score < 90) {
                $unknownFields[] = ['field' => $field, 'reason' => 'low_confidence'];
            }
        }

        foreach ($lineItems as $index => $_lineItem) {
            $field = 'components.' . $index . '.amount';
            $score = $confidenceByField[$field] ?? null;

            if ($score === null) {
                $unknownFields[] = ['field' => $field, 'reason' => 'unscored'];
            } elseif ($score < 90) {
                $unknownFields[] = ['field' => $field, 'reason' => 'low_confidence'];
            }
        }

        return new PayslipExtractionResult(
            $extractedFields,
            $lineItems,
            $confidenceByField,
            self::uniqueFlags($unknownFields),
            $document->text,
            $document->nativeWordConfidences
        );
    }

    private static function fieldForLabel(string $label): ?string
    {
        $normalized = strtolower(preg_replace('/[\s_-]+/u', ' ', trim($label)) ?? '');

        return match (true) {
            in_array($normalized, [
                'take home',
                'take home pay',
                'take-home pay',
                'net pay',
                'net salary',
                'netto',
                'gaji bersih',
                'gaji diterima',
            ], true) => 'amount',
            in_array($normalized, [
                'pay period',
                'period',
                'payroll period',
                'earning period',
                'periode gaji',
                'periode',
                'bulan gaji',
            ], true) => 'earning_period',
            in_array($normalized, [
                'payment date',
                'paid date',
                'received date',
                'tanggal bayar',
                'tanggal pembayaran',
                'tanggal diterima',
            ], true) => 'received_date',
            in_array($normalized, [
                'employer',
                'company',
                'company name',
                'employer name',
                'nama perusahaan',
            ], true) => 'source_name',
            default => null,
        };
    }

    private static function normalizeAmount(string $value): ?string
    {
        $value = preg_replace('/\bIDR\b|\bRp\b/iu', '', trim($value)) ?? '';
        $value = preg_replace('/\s+/u', '', $value) ?? '';

        if (preg_match('/\A-?(?:[0-9]{1,3}(?:[.,][0-9]{3})+|[0-9]+)\z/', $value) !== 1) {
            return null;
        }

        $negative = str_starts_with($value, '-');
        $digits = preg_replace('/[.,]/', '', ltrim($value, '-'));
        $digits = ltrim((string) $digits, '0');
        $digits = $digits === '' ? '0' : $digits;

        return $negative && $digits !== '0' ? '-' . $digits : $digits;
    }

    private static function normalizePeriod(string $value): ?string
    {
        $value = trim($value);

        if (preg_match('/\A(?!0000)([0-9]{4})-(0[1-9]|1[0-2])\z/', $value, $matches) === 1) {
            return $matches[1] . '-' . $matches[2];
        }

        if (preg_match('/\A([A-Za-z]+)\s+((?!0000)[0-9]{4})\z/u', $value, $matches) !== 1) {
            return null;
        }

        $month = self::MONTHS[strtolower($matches[1])] ?? null;

        return $month === null ? null : $matches[2] . '-' . $month;
    }

    private static function normalizeDate(string $value): ?string
    {
        $value = trim($value);

        if (
            preg_match('/\A([0-9]{4})-(0[1-9]|1[0-2])-([0-9]{2})\z/', $value, $matches) === 1
            && checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1])
        ) {
            return $value;
        }

        if (
            preg_match('/\A([0-9]{1,2})[\/.](0?[1-9]|1[0-2])[\/.]([0-9]{4})\z/', $value, $matches) === 1
            && checkdate((int) $matches[2], (int) $matches[1], (int) $matches[3])
        ) {
            return sprintf('%04d-%02d-%02d', (int) $matches[3], (int) $matches[2], (int) $matches[1]);
        }

        return null;
    }

    private static function fieldKey(string $label): string
    {
        $key = strtolower(trim($label));
        $key = preg_replace('/[^a-z0-9]+/i', '_', $key) ?? '';

        return trim($key, '_') === '' ? 'unknown_field' : substr(trim($key, '_'), 0, 80);
    }

    /**
     * @param array<string, mixed> $scores
     * @param array<string, string> $fields
     * @return array<string, int|float|null>
     */
    private static function meaningfulFieldScores(array $scores, array $fields, int $lineItemCount): array
    {
        $allowed = array_fill_keys(array_keys($fields), true);

        for ($index = 0; $index < $lineItemCount; $index++) {
            $allowed['components.' . $index . '.amount'] = true;
        }

        $meaningful = [];

        foreach ($scores as $field => $score) {
            if (!is_string($field) || !array_key_exists($field, $allowed)) {
                continue;
            }

            if ($score === null) {
                $meaningful[$field] = null;
                continue;
            }

            if (
                (!is_int($score) && !is_float($score))
                || !is_finite((float) $score)
                || $score < 0
                || $score > 100
            ) {
                $meaningful[$field] = null;
                continue;
            }

            $meaningful[$field] = $score;
        }

        return $meaningful;
    }

    /**
     * @param list<array{field: string, reason: string}> $flags
     */
    private static function hasFlag(array $flags, string $field, string $reason): bool
    {
        foreach ($flags as $flag) {
            if ($flag['field'] === $field && $flag['reason'] === $reason) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<array{field: string, reason: string}> $flags
     * @return list<array{field: string, reason: string}>
     */
    private static function uniqueFlags(array $flags): array
    {
        $unique = [];

        foreach ($flags as $flag) {
            $unique[$flag['field'] . ':' . $flag['reason']] = $flag;
        }

        return array_values($unique);
    }
}
