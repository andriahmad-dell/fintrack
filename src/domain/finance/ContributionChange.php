<?php

declare(strict_types=1);

namespace FinTrack\Domain\Finance;

final class ContributionChange
{
    /** @return array<string, string|null> */
    public static function financial(Contribution $record): array
    {
        return [
            'category' => $record->category, 'amount' => $record->amount, 'date' => $record->date,
            'account_id' => $record->accountId, 'transaction_id' => $record->transactionId,
            'movement_origin' => $record->movementOrigin,
        ];
    }

    /** @return array<string, mixed> */
    public static function correction(Contribution $before, Contribution $after): array
    {
        return [
            'record' => $after->toArray(),
            'before_financial' => self::financial($before),
            'after_financial' => self::financial($after),
            'expense_change' => $before->movementOrigin === 'created'
                ? (string) Money::fromIdr($after->amount)->subtract(Money::fromIdr($before->amount)) : '0',
            'effect' => $before->movementOrigin === 'created'
                ? 'The contribution-created expense was updated when its financial fields changed.'
                : 'The existing linked expense was preserved.',
        ];
    }

    /** @return array<string, mixed> */
    public static function deletion(Contribution $before): array
    {
        return [
            'before_financial' => self::financial($before),
            'expense_change' => $before->movementOrigin === 'created'
                ? (string) Money::fromIdr('0')->subtract(Money::fromIdr($before->amount)) : '0',
            'effect' => $before->movementOrigin === 'created'
                ? 'The contribution-created expense was voided.' : 'The existing linked expense was preserved.',
        ];
    }
}
