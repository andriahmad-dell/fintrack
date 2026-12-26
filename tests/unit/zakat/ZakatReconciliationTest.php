<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Zakat;

use FinTrack\Domain\Finance\Contribution;
use FinTrack\Domain\Zakat\ZakatReconciliationService;
use PHPUnit\Framework\TestCase;

final class ZakatReconciliationTest extends TestCase
{
    public function testOnlyOwnedZakatInThePeriodThroughTodayIsApplied(): void
    {
        $contributions = [
            new Contribution('1', '42', 'zakat', '30', '2026-05-01', null, '1', 'created'),
            new Contribution('2', '42', 'infaq', '40', '2026-05-02', null, '2', 'created'),
            new Contribution('3', '43', 'zakat', '50', '2026-05-02', null, '3', 'created'),
            new Contribution('4', '42', 'zakat', '60', '2026-04-30', null, '4', 'created'),
            new Contribution('5', '42', 'zakat', '70', '2026-05-11', null, '5', 'created'),
        ];
        $result = (new ZakatReconciliationService())->reconcile('42', ['period' => '2026-05', 'result' => '100'], $contributions, '2026-05-10');
        self::assertSame('100', $result['estimated']);
        self::assertSame('30', $result['paid']);
        self::assertSame('70', $result['remaining']);
        self::assertSame(['1'], array_column($result['payments'], 'id'));
        $result = (new ZakatReconciliationService())->reconcile('42', ['period' => '2026-05', 'result' => '20'], $contributions, '2026-05-10');
        self::assertSame('0', $result['remaining']);
        self::assertSame('30', $result['paid']);
    }

    public function testNoEstimateDoesNotInventEstimatedOrRemainingAmounts(): void
    {
        self::assertNull((new ZakatReconciliationService())->reconcile('42', null, [], '2026-05-10'));
    }
}
