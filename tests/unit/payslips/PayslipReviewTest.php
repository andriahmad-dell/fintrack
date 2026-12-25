<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Payslips;

use DateTimeImmutable;
use DateTimeZone;
use FinTrack\Domain\Payslips\PayslipReview;
use PHPUnit\Framework\TestCase;

final class PayslipReviewTest extends TestCase
{
    public function testDeadlineIsExpiredAtTheExactTwentyFourHourBoundary(): void
    {
        $review = $this->review();

        self::assertFalse($review->isExpiredAt(new DateTimeImmutable('2026-01-01 23:59:59', new DateTimeZone('UTC'))));
        self::assertTrue($review->isExpiredAt(new DateTimeImmutable('2026-01-02 00:00:00', new DateTimeZone('UTC'))));
        self::assertTrue($review->isExpiredAt(new DateTimeImmutable('2026-01-02 00:00:01', new DateTimeZone('UTC'))));
    }

    public function testApprovedReviewRemainsRetryableAndDoesNotExposePurgedSourceReferences(): void
    {
        $review = $this->review(
            approvalStatus: 'approved',
            salaryRecordId: '91',
            approvedAt: new DateTimeImmutable('2026-01-01 12:00:00', new DateTimeZone('UTC'))
        );
        $payload = $review->toArray('must not be returned');

        self::assertFalse($review->isExpiredAt(new DateTimeImmutable('2026-02-01 00:00:00', new DateTimeZone('UTC'))));
        self::assertSame('approved', $payload['state']);
        self::assertSame('91', $payload['salary_record_id']);
        self::assertNull($payload['source_text']);
        self::assertArrayNotHasKey('source_file_reference', $payload);
        self::assertArrayNotHasKey('source_text_reference', $payload);
        self::assertArrayNotHasKey('file_hash', $payload);
    }

    public function testReviewPayloadRedactsPaymentIdentifiersFromSourceAndLegacyDraftFields(): void
    {
        $review = $this->review(
            extractedFields: [
                'amount' => '8500000',
                'earning_period' => '2026-04',
                'components' => [[
                    'component_type' => 'Card number',
                    'amount' => '4222222222222',
                ]],
            ],
            lineItems: [
                [
                    'component_type' => 'Card number',
                    'amount' => '4111111111111111',
                    'evidence' => 'Card number: 4111111111111111',
                ],
                [
                    'component_type' => 'Bank transfer fee',
                    'amount' => '5000',
                    'evidence' => 'Bank transfer fee: Rp 5,000',
                ],
            ],
            corrections: [
                'notes' => 'IBAN: ID00SYNTHETIC123456',
                'components' => [[
                    'component_type' => 'Bank Account No.',
                    'amount' => '123456789012',
                ], [
                    'component_type' => 'Payroll deduction',
                    'amount' => '-100000',
                ]],
            ]
        );

        $payload = $review->toArray(
            "Take Home Pay: Rp 8,500,000\nCard Number 4111111111111111\nIBAN: ID00SYNTHETIC123456"
        );
        $serialized = json_encode($payload, JSON_THROW_ON_ERROR);

        self::assertStringNotContainsString('4111111111111111', $serialized);
        self::assertStringNotContainsString('4222222222222', $serialized);
        self::assertStringNotContainsString('ID00SYNTHETIC123456', $serialized);
        self::assertStringNotContainsString('123456789012', $serialized);
        self::assertStringContainsString('[Payment identifier excluded]', $payload['source_text']);
        self::assertSame('Bank transfer fee', $payload['line_items'][0]['component_type']);
        self::assertSame([], $payload['extracted_fields']['components']);
        self::assertSame('Payroll deduction', $payload['corrections']['components'][0]['component_type']);
        self::assertContains(
            ['field' => 'payment_identifier', 'reason' => 'excluded_sensitive_value'],
            $payload['unknown_fields']
        );
    }

    private function review(
        string $approvalStatus = 'pending',
        ?string $salaryRecordId = null,
        ?DateTimeImmutable $approvedAt = null,
        ?array $lineItems = null,
        ?array $corrections = null,
        ?array $extractedFields = null
    ): PayslipReview {
        return new PayslipReview(
            id: '12',
            ownerId: '42',
            salaryRecordId: $salaryRecordId,
            fileName: null,
            fileHash: null,
            sourceFileReference: str_repeat('a', 64),
            sourceRetentionChoice: 'delete',
            extractionStatus: 'extracted',
            extractedFields: $extractedFields,
            lineItems: $lineItems,
            reviewedFields: null,
            confidenceByField: null,
            unknownFields: null,
            corrections: $corrections,
            approvalStatus: $approvalStatus,
            sourceStatus: 'temporary',
            sourceTextReference: null,
            createdAt: new DateTimeImmutable('2026-01-01 00:00:00', new DateTimeZone('UTC')),
            draftExpiresAt: new DateTimeImmutable('2026-01-02 00:00:00', new DateTimeZone('UTC')),
            approvedAt: $approvedAt,
            retentionExpiresAt: null
        );
    }
}
