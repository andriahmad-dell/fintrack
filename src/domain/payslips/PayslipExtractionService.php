<?php

declare(strict_types=1);

namespace FinTrack\Domain\Payslips;

final class PayslipExtractionService
{
    public function __construct(
        private readonly PayslipDocumentExtractorInterface $extractor,
        private readonly PayslipFieldMapper $fieldMapper = new PayslipFieldMapper()
    ) {
    }

    public function extract(string $filePath, string $mimeType, string $workingDirectory): PayslipExtractionResult
    {
        if (!in_array($mimeType, ['application/pdf', 'image/jpeg', 'image/png'], true)) {
            throw new PayslipExtractionFailedException('The payslip format is not supported.');
        }

        $document = $this->extractor->extract($filePath, $mimeType, $workingDirectory);

        if (trim($document->text) === '') {
            throw new PayslipExtractionFailedException('No readable text was extracted from the payslip.');
        }

        return $this->fieldMapper->map($document);
    }
}
