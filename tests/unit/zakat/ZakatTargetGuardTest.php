<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Zakat;

use FinTrack\Tests\Support\ZakatMySqlTarget;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ZakatTargetGuardTest extends TestCase
{
    public function testCurrentPeriodGuardAcceptsObservedMysqlRendering(): void
    {
        self::assertTrue(ZakatMySqlTarget::isCurrentPeriodExpression("(case when (`status` = _utf8mb4\\'current\\') then `period` else NULL end)"));
        self::assertTrue(ZakatMySqlTarget::isCurrentPeriodExpression("(case when (`status` = _utf8mb4'current') then `period` else NULL end)"));
    }

    public function testCurrentPeriodGuardRejectsAnExpressionThatIndexesHistory(): void
    {
        self::assertFalse(ZakatMySqlTarget::isCurrentPeriodExpression("(case when (`status` = _utf8mb4\\'current\\') then NULL else `period` end)"));
    }

    public function testWrongTargetOrMissingApprovalStopsBeforeConnecting(): void
    {
        $required = [
            'FINTRACK_ZAKAT_MYSQL_INTEGRATION' => '1',
            'FINTRACK_ZAKAT_T017_APPROVED' => '1',
            'FINTRACK_ZAKAT_DB_HOST' => '127.0.0.1',
            'FINTRACK_ZAKAT_DB_PORT' => '3306',
            'FINTRACK_ZAKAT_DB_DATABASE' => 'fintrack_t017_zakat_test',
            'FINTRACK_ZAKAT_DB_USERNAME' => 'fintrack_t017_test',
        ];
        $previous = [];
        foreach (array_keys($required + ['FINTRACK_ZAKAT_DB_PASSWORD' => '']) as $name) {
            $previous[$name] = getenv($name);
        }
        try {
            putenv('FINTRACK_ZAKAT_DB_PASSWORD');
            foreach (array_keys($required) as $changed) {
                foreach ($required as $name => $value) {
                    putenv($name . '=' . ($name === $changed ? 'invalid' : $value));
                }
                try {
                    ZakatMySqlTarget::connect();
                    self::fail('An invalid guard value was accepted: ' . $changed);
                } catch (RuntimeException $exception) {
                    self::assertSame(
                        'The isolated T017 target is not explicitly configured and approved.',
                        $exception->getMessage()
                    );
                }
            }
        } finally {
            foreach ($previous as $name => $value) {
                putenv($value === false ? $name : $name . '=' . $value);
            }
        }
    }
}
