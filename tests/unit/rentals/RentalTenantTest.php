<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Rentals;

use FinTrack\Domain\Rentals\RentalTenant;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class RentalTenantTest extends TestCase
{
    public function testAllowsOptionalNonIdentifyingAlias(): void
    {
        self::assertNull((new RentalTenant('1', '42', null))->alias);
        self::assertSame('Tenant A', (new RentalTenant('1', '42', 'Tenant A'))->alias);
    }

    public function testRejectsObviousContactDetails(): void
    {
        foreach (['tenant@example.test', '+62 812-3456-7890'] as $alias) {
            try {
                new RentalTenant('1', '42', $alias);
                self::fail('Contact details must not be stored in an alias.');
            } catch (InvalidArgumentException $exception) {
                self::assertStringNotContainsString($alias, $exception->getMessage());
            }
        }
    }
}
