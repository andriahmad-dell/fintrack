<?php

declare(strict_types=1);

namespace FinTrack\Domain\Payslips;

interface PayslipDocumentExtractorInterface
{
    public function extract(string $filePath, string $mimeType, string $workingDirectory): PayslipDocumentText;
}
