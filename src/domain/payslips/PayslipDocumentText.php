<?php

declare(strict_types=1);

namespace FinTrack\Domain\Payslips;

use InvalidArgumentException;

final readonly class PayslipDocumentText
{
    /**
     * @param array<string, mixed> $nativeFieldScores
     * @param list<array{text: string, confidence: int|float|null}> $nativeWordConfidences
     */
    public function __construct(
        public string $text,
        public array $nativeFieldScores = [],
        public array $nativeWordConfidences = []
    ) {
        if (
            preg_match('//u', $text) !== 1
            || !array_is_list($nativeWordConfidences)
            || count($nativeWordConfidences) > 10_000
        ) {
            throw new InvalidArgumentException('Extracted payslip text or scores are invalid.');
        }

        foreach ($nativeWordConfidences as $word) {
            if (
                !is_array($word)
                || !is_string($word['text'] ?? null)
                || preg_match('//u', $word['text']) !== 1
                || (
                    ($word['confidence'] ?? null) !== null
                    && (
                        (!is_int($word['confidence'] ?? null) && !is_float($word['confidence'] ?? null))
                        || !is_finite((float) $word['confidence'])
                        || $word['confidence'] < 0
                        || $word['confidence'] > 100
                    )
                )
            ) {
                throw new InvalidArgumentException('Native OCR word confidence is invalid.');
            }
        }
    }
}
