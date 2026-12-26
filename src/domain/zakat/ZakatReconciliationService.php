<?php

declare(strict_types=1);

namespace FinTrack\Domain\Zakat;

use FinTrack\Domain\Finance\Contribution;
use FinTrack\Domain\Finance\Money;

final class ZakatReconciliationService
{
    /**
     * @param array{period: string, result: string}|null $estimate
     * @param list<Contribution> $contributions
     * @return array{estimated: string, paid: string, remaining: string, payments: list<array{id: string, date: string, amount: string}>}|null
     */
    public function reconcile(string $ownerId, ?array $estimate, array $contributions, string $today): ?array
    {
        if ($estimate === null) {
            return null;
        }
        $paid = Money::fromIdr('0');
        $payments = [];
        foreach ($contributions as $contribution) {
            if ($contribution->ownerId !== $ownerId || $contribution->category !== 'zakat'
                || substr($contribution->date, 0, 7) !== $estimate['period'] || $contribution->date > $today) {
                continue;
            }
            $paid = $paid->add(Money::fromIdr($contribution->amount));
            $payments[] = ['id' => $contribution->id, 'date' => $contribution->date, 'amount' => $contribution->amount];
        }
        $remaining = Money::fromIdr($estimate['result'])->subtract($paid);
        if (str_starts_with((string) $remaining, '-')) {
            $remaining = Money::fromIdr('0');
        }
        return [
            'estimated' => $estimate['result'], 'paid' => (string) $paid,
            'remaining' => (string) $remaining, 'payments' => $payments,
        ];
    }
}
