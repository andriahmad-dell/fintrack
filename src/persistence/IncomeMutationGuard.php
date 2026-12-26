<?php

declare(strict_types=1);

namespace FinTrack\Persistence;

use FinTrack\Support\HttpException;

final class IncomeMutationGuard
{
    public static function reviewAvailabilitySql(): string
    {
        return "(income.status = 'active' AND income.transaction_id IS NULL "
            . "AND NOT EXISTS (SELECT 1 FROM payslip_reviews pr WHERE pr.owner_id = income.owner_id "
            . "AND pr.salary_record_id = income.id AND pr.approval_status = 'approved') "
            . 'AND NOT EXISTS (SELECT 1 FROM rental_charges rc WHERE rc.owner_id = income.owner_id AND rc.income_record_id = income.id) '
            . 'AND NOT EXISTS (SELECT 1 FROM rental_movements rm WHERE rm.owner_id = income.owner_id AND rm.income_record_id = income.id))';
    }

    /** @return array<string, mixed> */
    public static function lock(Database $database, string $ownerId, string $incomeId, string $incomeType): array
    {
        $parameters = ['owner_id' => $ownerId, 'income_id' => $incomeId];
        $row = $database->fetchOne(
            'SELECT * FROM income_records WHERE owner_id = :owner_id AND id = :income_id FOR UPDATE',
            $parameters
        );
        if ($row === null || $row['income_type'] !== $incomeType) {
            throw new HttpException(404, 'The income record was not found.');
        }
        if ($row['status'] !== 'active' || $row['transaction_id'] !== null) {
            throw new HttpException(409, 'This income cannot be changed without reconciliation.');
        }
        $approved = $database->fetchOne(
            'SELECT id FROM payslip_reviews WHERE owner_id = :owner_id AND salary_record_id = :income_id '
            . 'AND approval_status = :approval_status FOR UPDATE',
            $parameters + ['approval_status' => 'approved']
        );
        $charge = $database->fetchOne(
            'SELECT id FROM rental_charges WHERE owner_id = :owner_id AND income_record_id = :income_id FOR UPDATE',
            $parameters
        );
        $movement = $database->fetchOne(
            'SELECT id FROM rental_movements WHERE owner_id = :owner_id AND income_record_id = :income_id FOR UPDATE',
            $parameters
        );
        if ($approved !== null || $charge !== null || $movement !== null) {
            throw new HttpException(409, 'This income cannot be changed without reconciliation.');
        }
        return $row;
    }
}
