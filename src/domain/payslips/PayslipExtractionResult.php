<?php

declare(strict_types=1);

namespace FinTrack\Domain\Payslips;

final readonly class PayslipExtractionResult
{
    /**
     * @param array<string, string> $extractedFields
     * @param list<array{component_type: string, amount: string, evidence: string}> $lineItems
     * @param array<string, int|float|null> $confidenceByField
     * @param list<array{field: string, reason: string}> $unknownFields
     * @param list<array{text: string, confidence: int|float|null}> $nativeWordConfidences
     */
    public function __construct(
        public array $extractedFields,
        public array $lineItems,
        public array $confidenceByField,
        public array $unknownFields,
        public string $sourceText,
        public array $nativeWordConfidences
    ) {
    }

    /**
     * @return list<array{field: string, reason: string}>
     */
    public function flagsForField(string $field): array
    {
        return array_values(array_filter(
            $this->unknownFields,
            static fn (array $flag): bool => $flag['field'] === $field
        ));
    }
}
