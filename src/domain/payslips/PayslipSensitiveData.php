<?php

declare(strict_types=1);

namespace FinTrack\Domain\Payslips;

final class PayslipSensitiveData
{
    private const EXACT_PAYMENT_IDENTIFIER_LABELS = [
        'account',
        'bank account',
        'bank acct',
        'acct',
        'rekening',
        'rekening bank',
        'nomor rekening',
        'no rekening',
        'rekening no',
        'nomor akun',
        'no akun',
        'card',
        'credit card',
        'debit card',
        'payment card',
        'pan',
        'iban',
        'international bank account number',
        'swift',
        'swift bic',
        'bic',
        'routing',
        'sort code',
        'cvv',
        'cvv2',
        'cvc',
        'cvc2',
        'csc',
        'security code',
        'card security code',
        'pin',
        'wallet id',
        'wallet number',
        'payment wallet id',
        'virtual account',
        'rekening virtual',
        'nomor virtual account',
        'va number',
        'nomor kartu',
        'no kartu',
        'kartu kredit',
        'kartu debit',
        'kode keamanan',
        'kode bank',
        'bank code',
    ];

    public static function isSensitiveOrUnrelatedLabel(string $label): bool
    {
        return self::isPaymentIdentifierLabel($label)
            || preg_match('/\b(password|credential|nik|tax id|npwp|employee id|identity)\b/iu', $label) === 1;
    }

    public static function isPaymentIdentifierLabel(string $label): bool
    {
        $normalized = self::normalizeLabel($label);

        return in_array($normalized, self::EXACT_PAYMENT_IDENTIFIER_LABELS, true)
            || preg_match(
                '/\b(?:account|acct|rekening|akun)\s+(?:number|no|num|id)\b|\b(?:card|credit card|debit card|payment card)\s+(?:number|no|num|id)\b|\b(?:iban|swift|bic|routing|sort code|cvv2?|cvc2?|csc|pan|pin)\b|\b(?:routing|sort)\s+code\b|\b(?:account|acct)\s*#\b/u',
                $normalized
            ) === 1;
    }

    public static function containsPaymentIdentifierLine(string $text): bool
    {
        foreach (preg_split('/\R/u', $text) ?: [] as $line) {
            if (self::paymentIdentifierLabelFromLine($line) !== null) {
                return true;
            }
        }

        return false;
    }

    public static function isPaymentIdentifierLine(string $line): bool
    {
        return self::paymentIdentifierLabelFromLine($line) !== null;
    }

    /**
     * @return array{text: string, excluded_identifier: bool}
     */
    public static function redactPaymentIdentifierLines(string $text): array
    {
        $excluded = false;
        $lines = preg_split('/(\R)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE);

        if (!is_array($lines)) {
            return ['text' => $text, 'excluded_identifier' => false];
        }

        foreach ($lines as $index => $line) {
            if (preg_match('/\A\R\z/u', $line) === 1) {
                continue;
            }

            if (self::paymentIdentifierLabelFromLine($line) !== null) {
                $lines[$index] = '[Payment identifier excluded]';
                $excluded = true;
            }
        }

        return ['text' => implode('', $lines), 'excluded_identifier' => $excluded];
    }

    /**
     * @param array<string, mixed> $component
     */
    public static function componentContainsPaymentIdentifier(array $component): bool
    {
        if (is_string($component['component_type'] ?? null)
            && self::isPaymentIdentifierLabel($component['component_type'])
        ) {
            return true;
        }

        foreach ($component as $value) {
            if (is_string($value) && self::containsPaymentIdentifierLine($value)) {
                return true;
            }
        }

        return false;
    }

    private static function paymentIdentifierLabelFromLine(string $line): ?string
    {
        if (preg_match('/\A([^:：\-]{1,80})\s*[:：\-]\s*(.*?)\s*\z/u', trim($line), $matches) === 1) {
            $label = trim($matches[1]);

            return self::isPaymentIdentifierLabel($label) ? $label : null;
        }

        $normalizedLine = self::normalizeLabel($line);
        $prefixes = [
            'international bank account number',
            'primary account number',
            'credit card number',
            'debit card number',
            'payment card number',
            'bank account number',
            'bank account no',
            'account number',
            'account no',
            'account num',
            'account id',
            'bank acct number',
            'bank acct no',
            'acct number',
            'acct no',
            'card number',
            'card no',
            'card num',
            'card id',
            'routing number',
            'routing no',
            'sort code',
            'security code',
            'card security code',
            'iban',
            'swift bic',
            'swift',
            'bic',
            'routing',
            'cvv2',
            'cvv',
            'cvc2',
            'cvc',
            'csc',
            'pan',
            'pin',
            'account',
            'acct',
            'rekening bank',
            'nomor rekening',
            'no rekening',
            'rekening',
            'akun',
            'credit card',
            'debit card',
            'payment card',
            'card',
        ];
        $freeTextSuffixPrefixes = [
            'iban',
            'swift bic',
            'swift',
            'bic',
            'cvv2',
            'cvv',
            'cvc2',
            'cvc',
            'csc',
            'pan',
            'pin',
        ];

        foreach ($prefixes as $prefix) {
            if (!str_starts_with($normalizedLine, $prefix . ' ')) {
                continue;
            }

            $suffix = substr($normalizedLine, strlen($prefix) + 1);

            if (
                in_array($prefix, $freeTextSuffixPrefixes, true)
                || preg_match('/\A(?:[0-9*]|x{2,}|id[0-9]|[a-z]{2}[0-9])/i', $suffix) === 1
            ) {
                return $prefix;
            }
        }

        return null;
    }

    private static function normalizeLabel(string $label): string
    {
        $normalized = strtolower(preg_replace('/[^a-z0-9]+/iu', ' ', trim($label)) ?? '');

        return trim(preg_replace('/\s+/u', ' ', $normalized) ?? '');
    }
}
