<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Zakat;

use FinTrack\Domain\Zakat\ZakatEstimateService;
use FinTrack\Domain\Zakat\ZakatValidationException;
use PHPUnit\Framework\TestCase;

final class ZakatEstimateTest extends TestCase
{
    public function testCalculatesEachSelectedSourceAfterDeductionsAndThreshold(): void
    {
        $result = (new ZakatEstimateService())->calculate([
            ['id' => 'source:1', 'kind' => 'salary', 'amount' => '10000000', 'rate' => '2.5', 'deduction' => '1000000', 'threshold' => '9000000'],
            ['id' => 'rental:2', 'kind' => 'rental', 'amount' => '1000000', 'rate' => '5', 'deduction' => '0', 'threshold' => '1000001'],
            ['id' => 'source:3', 'kind' => 'other', 'amount' => '101', 'rate' => '0.5', 'deduction' => '0', 'threshold' => '0'],
            ['id' => 'source:4', 'kind' => 'other', 'amount' => '1', 'rate' => '2', 'deduction' => '2', 'threshold' => '0'],
        ]);
        self::assertSame('225001', $result['result']);
        self::assertSame(['225000', '0', '1', '0'], array_column($result['sources'], 'result'));
        self::assertSame('9000000', $result['sources'][0]['net']);
        self::assertSame('0', $result['sources'][3]['net']);
    }

    public function testMissingSelectionMissingRateAndDuplicateSourcesAreRejected(): void
    {
        $source = ['id' => 'source:1', 'kind' => 'salary', 'amount' => '100', 'rate' => '2.5', 'deduction' => '0', 'threshold' => '0'];
        foreach ([[], [array_diff_key($source, ['rate' => true])], [$source, $source]] as $sources) {
            try {
                (new ZakatEstimateService())->calculate($sources);
                self::fail('Invalid source selection was accepted.');
            } catch (ZakatValidationException $exception) {
                self::assertNotSame('', $exception->field);
            }
        }
    }
}
