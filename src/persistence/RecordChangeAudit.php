<?php

declare(strict_types=1);

namespace FinTrack\Persistence;

final class RecordChangeAudit
{
    /** @param array<string, mixed> $before
     *  @param array<string, mixed> $after
     */
    public static function append(
        Database $database,
        string $owner,
        string $recordType,
        string $recordId,
        string $action,
        array $before,
        array $after
    ): void {
        $database->execute(
            'INSERT INTO record_change_audit (owner_id, record_type, record_id, action, before_financial, after_financial, created_at) '
            . 'VALUES (:owner, :type, :id, :action, :before, :after, UTC_TIMESTAMP())',
            [
                'owner' => $owner, 'type' => $recordType, 'id' => $recordId, 'action' => $action,
                'before' => json_encode($before, JSON_THROW_ON_ERROR),
                'after' => json_encode($after, JSON_THROW_ON_ERROR),
            ]
        );
    }
}
