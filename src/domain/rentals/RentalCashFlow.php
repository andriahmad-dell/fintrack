<?php

declare(strict_types=1);

namespace FinTrack\Domain\Rentals;

use FinTrack\Domain\Finance\Money;
use InvalidArgumentException;

final class RentalCashFlow
{
    /**
     * @param list<string> $propertyIds
     * @param list<RentalCharge> $charges
     * @param list<RentalCost> $costs
     * @return array{properties: array<string, array{rent_received: string, costs: string, net_cash_flow: string}>, combined: array{rent_received: string, costs: string, net_cash_flow: string}}
     */
    public static function forPeriod(
        string $ownerId,
        array $propertyIds,
        array $charges,
        array $costs,
        string $startDate,
        string $endDate
    ): array {
        RentalValidation::id($ownerId);
        RentalValidation::date($startDate);
        RentalValidation::date($endDate);

        if ($endDate < $startDate) {
            throw new InvalidArgumentException('The report end date cannot precede its start date.');
        }

        $totals = [];
        foreach ($propertyIds as $propertyId) {
            RentalValidation::id($propertyId);
            if (isset($totals[$propertyId])) {
                throw new InvalidArgumentException('A property may only appear once in a report.');
            }
            $totals[$propertyId] = ['rent' => Money::fromIdr('0'), 'cost' => Money::fromIdr('0')];
        }

        $transactions = [];
        $incomeRecords = [];
        $bills = [];
        foreach ($charges as $charge) {
            if (!$charge instanceof RentalCharge || $charge->ownerId !== $ownerId || !isset($totals[$charge->propertyId])) {
                throw new InvalidArgumentException('A charge is outside the requested owner or property scope.');
            }

            foreach ($charge->payments as $payment) {
                if (isset($transactions[$payment->transactionId]) || isset($incomeRecords[$payment->incomeRecordId])) {
                    throw new InvalidArgumentException('A rent payment repeats a canonical movement.');
                }

                $transactions[$payment->transactionId] = true;
                $incomeRecords[$payment->incomeRecordId] = true;
                if ($payment->receivedDate >= $startDate && $payment->receivedDate <= $endDate) {
                    $totals[$charge->propertyId]['rent'] = $totals[$charge->propertyId]['rent']
                        ->add(Money::fromIdr($payment->amount));
                }
            }
        }

        foreach ($costs as $cost) {
            if (!$cost instanceof RentalCost || $cost->ownerId !== $ownerId) {
                throw new InvalidArgumentException('A cost is outside the requested owner or property scope.');
            }
            if ($cost->allocations === [] && !isset($totals[$cost->propertyId])) {
                throw new InvalidArgumentException('A cost is outside the requested owner or property scope.');
            }
            if (
                ($cost->transactionId !== null && isset($transactions[$cost->transactionId]))
                || ($cost->billId !== null && isset($bills[$cost->billId]))
            ) {
                throw new InvalidArgumentException('A rental cost repeats a canonical movement or bill.');
            }
            if ($cost->transactionId !== null) {
                $transactions[$cost->transactionId] = true;
            }
            if ($cost->billId !== null) {
                $bills[$cost->billId] = true;
            }

            if ($cost->paidDate !== null && $cost->paidDate >= $startDate && $cost->paidDate <= $endDate) {
                if ($cost->allocations === []) {
                    $totals[$cost->propertyId]['cost'] = $totals[$cost->propertyId]['cost']
                        ->add(Money::fromIdr($cost->amount));
                } else {
                    foreach ($cost->allocations as $allocation) {
                        if (isset($totals[$allocation->propertyId])) {
                            $totals[$allocation->propertyId]['cost'] = $totals[$allocation->propertyId]['cost']
                                ->add(Money::fromIdr($allocation->amount));
                        }
                    }
                }
            }
        }

        $properties = [];
        $rent = Money::fromIdr('0');
        $cost = Money::fromIdr('0');
        foreach ($totals as $propertyId => $values) {
            $properties[$propertyId] = self::format($values['rent'], $values['cost']);
            $rent = $rent->add($values['rent']);
            $cost = $cost->add($values['cost']);
        }

        return ['properties' => $properties, 'combined' => self::format($rent, $cost)];
    }

    /**
     * @return array{rent_received: string, costs: string, net_cash_flow: string}
     */
    private static function format(Money $rent, Money $cost): array
    {
        return [
            'rent_received' => (string) $rent,
            'costs' => (string) $cost,
            'net_cash_flow' => (string) $rent->subtract($cost),
        ];
    }
}
