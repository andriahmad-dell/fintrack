<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Zakat;

use FinTrack\Domain\Zakat\ZakatSettingsService;
use FinTrack\Domain\Zakat\ZakatValidationException;
use PHPUnit\Framework\TestCase;

final class ZakatSettingsTest extends TestCase
{
    public function testDefaultsAndCustomRatesCanBeConfigured(): void
    {
        $service = new ZakatSettingsService();
        self::assertSame([
            'salary_rate' => '2.5', 'rental_rate' => '5', 'custom_rate' => null,
            'basis' => 'earning_period', 'threshold' => '0', 'deduction' => '0',
        ], $service->defaults());
        self::assertSame(
            ['salary_rate' => '3.25', 'rental_rate' => '6', 'custom_rate' => '1.125', 'basis' => 'received_date', 'threshold' => '100', 'deduction' => '20'],
            $service->normalize(['salary_rate' => '3.25', 'rental_rate' => '6', 'custom_rate' => '1.125', 'basis' => 'received_date', 'threshold' => '100', 'deduction' => '20'])
        );
    }

    public function testInvalidOrMissingRatesAreRejected(): void
    {
        $service = new ZakatSettingsService();
        foreach ([
            ['salary_rate' => '', 'rental_rate' => '5', 'basis' => 'earning_period', 'threshold' => '0', 'deduction' => '0'],
            ['salary_rate' => '2.5', 'rental_rate' => '-1', 'basis' => 'earning_period', 'threshold' => '0', 'deduction' => '0'],
            ['salary_rate' => '2.5', 'rental_rate' => '5', 'custom_rate' => '1.123456789', 'basis' => 'earning_period', 'threshold' => '0', 'deduction' => '0'],
            ['salary_rate' => '2.5', 'rental_rate' => '5', 'basis' => 'earning_period', 'threshold' => '0', 'deduction' => '0', 'owner_id' => '99'],
            ['salary_rate' => '2.5', 'rental_rate' => '5', 'basis' => 'invalid', 'threshold' => '0', 'deduction' => '0'],
        ] as $settings) {
            try {
                $service->normalize($settings);
                self::fail('Invalid settings were accepted.');
            } catch (ZakatValidationException $exception) {
                self::assertNotSame('', $exception->field);
            }
        }
    }
}
