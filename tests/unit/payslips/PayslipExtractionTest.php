<?php

declare(strict_types=1);

namespace FinTrack\Tests\Unit\Payslips;

use FinTrack\Domain\Payslips\PayslipDocumentExtractorInterface;
use FinTrack\Domain\Payslips\PayslipDocumentText;
use FinTrack\Domain\Payslips\PayslipExtractionService;
use PHPUnit\Framework\TestCase;

final class PayslipExtractionTest extends TestCase
{
    public function testMapsVariableSyntheticLayoutsWithoutDiscardingLineItems(): void
    {
        $first = $this->extract(
            "Employer: Synthetic One\n"
            . "Pay Period: 2026-04\n"
            . "Take Home Pay: Rp 8,500,000\n"
            . "Base Salary: Rp 10,000,000\n"
            . "Income Tax: -Rp 1,500,000"
        );
        $second = $this->extract(
            "Nama Perusahaan: Synthetic Two\n"
            . "Periode Gaji: Mei 2026\n"
            . "Gaji Bersih: Rp 7.250.000\n"
            . "Gaji Pokok: Rp 8.000.000\n"
            . "Potongan: -Rp 750.000"
        );

        self::assertSame([
            'amount' => '8500000',
            'earning_period' => '2026-04',
            'source_name' => 'Synthetic One',
        ], $first->extractedFields);
        self::assertSame([
            'amount' => '7250000',
            'earning_period' => '2026-05',
            'source_name' => 'Synthetic Two',
        ], $second->extractedFields);
        self::assertSame('10000000', $first->lineItems[0]['amount']);
        self::assertSame('-1500000', $first->lineItems[1]['amount']);
        self::assertSame('8000000', $second->lineItems[0]['amount']);
        self::assertSame('-750000', $second->lineItems[1]['amount']);
        self::assertSame('Base Salary: Rp 10,000,000', $first->lineItems[0]['evidence']);
    }

    public function testFlagsLowConfidenceMissingUnknownAndUnscoredFieldsWithoutInventingScores(): void
    {
        $result = $this->extract(
            "Take Home Pay: Rp 8,500,000\n"
            . "Payroll Reference: SYNTHETIC-123",
            ['amount' => 89.0]
        );

        self::assertSame(['amount' => 89.0], $result->confidenceByField);
        self::assertContains(
            ['field' => 'amount', 'reason' => 'low_confidence'],
            $result->unknownFields
        );
        self::assertContains(
            ['field' => 'earning_period', 'reason' => 'missing'],
            $result->unknownFields
        );
        self::assertContains(
            ['field' => 'payroll_reference', 'reason' => 'unknown'],
            $result->unknownFields
        );
        self::assertContains(
            ['field' => 'amount', 'reason' => 'low_confidence'],
            $result->flagsForField('amount')
        );
        self::assertSame([], $this->extract("Salary amount: 1000")->confidenceByField);
    }

    public function testAmbiguousCandidatesRemainUnresolvedAndScoresAreNotSynthesized(): void
    {
        $result = $this->extract(
            "Net Pay: Rp 8,000,000\n"
            . "Take Home Pay: Rp 8,000,000\n"
            . "Pay Period: 2026-04",
            ['amount' => null, 'earning_period' => 130, 'line.1.word.1' => 94]
        );

        self::assertArrayNotHasKey('amount', $result->extractedFields);
        self::assertSame(['earning_period' => null], $result->confidenceByField);
        self::assertContains(
            ['field' => 'amount', 'reason' => 'ambiguous'],
            $result->unknownFields
        );
        self::assertContains(
            ['field' => 'earning_period', 'reason' => 'unscored'],
            $result->unknownFields
        );
        self::assertArrayNotHasKey('line.1.word.1', $result->confidenceByField);
    }

    public function testNativeOcrWordScoresArePreservedWithoutBeingPresentedAsFieldScores(): void
    {
        $nativeWords = [
            ['text' => 'Rp', 'confidence' => 88.0],
            ['text' => '8500000', 'confidence' => null],
        ];
        $result = $this->extract(
            "Take Home Pay: Rp 8,500,000\nPay Period: 2026-04",
            [],
            $nativeWords
        );

        self::assertSame($nativeWords, $result->nativeWordConfidences);
        self::assertSame([], $result->confidenceByField);
        self::assertContains(
            ['field' => 'amount', 'reason' => 'unscored'],
            $result->unknownFields
        );
    }

    public function testPaymentIdentifiersAreExcludedButLegitimateFeesAndDeductionsRemain(): void
    {
        $result = $this->extract(
            "Employer: Synthetic Payroll\n"
            . "Pay Period: 2026-04\n"
            . "Take Home Pay: Rp 8,500,000\n"
            . "Card Number: 4111111111111111\n"
            . "Credit Card #: 5555555555554444\n"
            . "Card Number 4222222222222\n"
            . "IBAN: ID00SYNTHETIC123456\n"
            . "Bank Account No.: 123456789012\n"
            . "Routing Number: 021000021\n"
            . "Bank Transfer Fee: Rp 5,000\n"
            . "Payroll Deduction: -Rp 100,000"
        );

        self::assertCount(2, $result->lineItems);
        self::assertSame('Bank Transfer Fee', $result->lineItems[0]['component_type']);
        self::assertSame('5000', $result->lineItems[0]['amount']);
        self::assertSame('Payroll Deduction', $result->lineItems[1]['component_type']);
        self::assertSame('-100000', $result->lineItems[1]['amount']);
        self::assertContains(
            ['field' => 'payment_identifier', 'reason' => 'excluded_sensitive_value'],
            $result->unknownFields
        );
        $structuredDraft = json_encode(
            [$result->extractedFields, $result->lineItems, $result->unknownFields],
            JSON_THROW_ON_ERROR
        );
        self::assertStringNotContainsString('4111111111111111', $structuredDraft);
        self::assertStringNotContainsString('5555555555554444', $structuredDraft);
        self::assertStringNotContainsString('4222222222222', $structuredDraft);
        self::assertStringNotContainsString('ID00SYNTHETIC123456', $structuredDraft);
        self::assertStringNotContainsString('123456789012', $structuredDraft);
        self::assertStringNotContainsString('021000021', $structuredDraft);
    }

    /**
     * @param array<string, mixed> $fieldScores
     */
    private function extract(
        string $text,
        array $fieldScores = [],
        array $nativeWordConfidences = []
    ): \FinTrack\Domain\Payslips\PayslipExtractionResult {
        $extractor = new class ($text, $fieldScores, $nativeWordConfidences) implements PayslipDocumentExtractorInterface {
            /**
             * @param array<string, mixed> $fieldScores
             * @param list<array{text: string, confidence: int|float|null}> $nativeWordConfidences
             */
            public function __construct(
                private readonly string $text,
                private readonly array $fieldScores,
                private readonly array $nativeWordConfidences
            ) {
            }

            public function extract(string $filePath, string $mimeType, string $workingDirectory): PayslipDocumentText
            {
                return new PayslipDocumentText(
                    $this->text,
                    $this->fieldScores,
                    $this->nativeWordConfidences
                );
            }
        };

        return (new PayslipExtractionService($extractor))->extract(
            'synthetic-private-file',
            'application/pdf',
            'synthetic-private-workspace'
        );
    }
}
