<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Finance;

use FinTrack\Domain\Finance\Contribution;
use FinTrack\Domain\Finance\ContributionService;
use FinTrack\Domain\Finance\ContributionValidationException;
use FinTrack\Persistence\ContributionRepository;
use PHPUnit\Framework\TestCase;

final class ContributionTest extends TestCase
{
    public function testCategoriesRemainDistinctFromEstimates(): void
    {
        foreach (['zakat', 'infaq', 'sadaqah', 'waqf', 'other'] as $category) {
            $record = new Contribution('1', '42', $category, '100', '2026-01-02', null, '7', 'created');
            self::assertSame($category, $record->toArray()['category']);
            self::assertArrayNotHasKey('estimate', $record->toArray());
        }
    }

    public function testInvalidCategoryAndAmountAreRejected(): void
    {
        try {
            new Contribution('1', '42', 'estimate', '100', '2026-01-02', null, '7', 'created');
            self::fail('An estimate must not be a contribution category.');
        } catch (ContributionValidationException $exception) {
            self::assertSame('category', $exception->field);
        }
        $this->expectException(ContributionValidationException::class);
        new Contribution('1', '42', 'zakat', '0', '2026-01-02', null, '7', 'created');
    }

    public function testAnEstimateCannotBeSubmittedAsAnActualContributionLink(): void
    {
        $repository = $this->createMock(ContributionRepository::class);
        $repository->expects(self::never())->method('create');
        $this->expectException(ContributionValidationException::class);
        (new ContributionService($repository))->create('42', [
            'category' => 'zakat', 'amount' => '100', 'date' => '2026-01-02',
            'unallocated' => true, 'estimate_id' => '9',
        ]);
    }

    public function testContributionRejectsInvalidIdentifiersDateAndOversizedText(): void
    {
        $invalid = [
            'id' => fn () => new Contribution('0', '42', 'zakat', '100', '2026-01-02', null, '7', 'created'),
            'owner_id' => fn () => new Contribution('1', '0', 'zakat', '100', '2026-01-02', null, '7', 'created'),
            'date' => fn () => new Contribution('1', '42', 'zakat', '100', '2026-02-30', null, '7', 'created'),
            'account_id' => fn () => new Contribution('1', '42', 'zakat', '100', '2026-01-02', '0', '7', 'created'),
            'transaction_id' => fn () => new Contribution('1', '42', 'zakat', '100', '2026-01-02', null, '0', 'created'),
            'payment_method' => fn () => new Contribution('1', '42', 'zakat', '100', '2026-01-02', null, '7', 'created', str_repeat('x', 121)),
            'recipient' => fn () => new Contribution('1', '42', 'zakat', '100', '2026-01-02', null, '7', 'created', null, str_repeat('x', 201)),
            'notes' => fn () => new Contribution('1', '42', 'zakat', '100', '2026-01-02', null, '7', 'created', null, null, str_repeat('x', 4001)),
        ];
        foreach ($invalid as $field => $create) {
            try {
                $create();
                self::fail('Invalid contribution field was accepted: ' . $field);
            } catch (ContributionValidationException $exception) {
                self::assertSame($field, $exception->field);
            }
        }
    }
}
