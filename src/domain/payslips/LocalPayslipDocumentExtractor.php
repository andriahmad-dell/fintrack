<?php

declare(strict_types=1);

namespace FinTrack\Domain\Payslips;

use Throwable;

final class LocalPayslipDocumentExtractor implements PayslipDocumentExtractorInterface
{
    public function __construct(
        private readonly string $tesseractBinary = 'tesseract',
        private readonly string $popplerBinary = 'pdftoppm'
    ) {
    }

    public function extract(string $filePath, string $mimeType, string $workingDirectory): PayslipDocumentText
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new PayslipExtractionFailedException('The private payslip source could not be read.');
        }

        if ($mimeType === 'application/pdf') {
            return $this->extractPdf($filePath, $workingDirectory);
        }

        return $this->extractImageText($filePath);
    }

    private function extractPdf(string $filePath, string $workingDirectory): PayslipDocumentText
    {
        $parserClass = 'Smalot\\PdfParser\\Parser';

        if (!class_exists($parserClass)) {
            throw new PayslipExtractionUnavailableException('Local PDF text extraction is unavailable.');
        }

        try {
            $parser = new $parserClass();
            $document = $parser->parseFile($filePath);
            $pages = $document->getPages();
            $text = $document->getText();
        } catch (Throwable $exception) {
            throw new PayslipExtractionFailedException('The local PDF parser could not read this payslip.', 0, $exception);
        }

        if (!is_array($pages) || count($pages) < 1 || count($pages) > 5) {
            throw new PayslipExtractionFailedException('A PDF payslip must contain between one and five pages.');
        }

        if (is_string($text) && trim($text) !== '') {
            return new PayslipDocumentText($text);
        }

        if (!is_dir($workingDirectory) || !is_writable($workingDirectory)) {
            throw new PayslipExtractionUnavailableException('Private local PDF rasterization storage is unavailable.');
        }

        $prefix = $workingDirectory . DIRECTORY_SEPARATOR . 'page';
        $this->runLocalProcess([
            $this->popplerBinary,
            '-f',
            '1',
            '-l',
            (string) count($pages),
            '-png',
            '-r',
            '200',
            $filePath,
            $prefix,
        ], 'Local PDF rasterization is unavailable.');

        $images = glob($prefix . '-*.png');

        if (!is_array($images) || count($images) !== count($pages)) {
            throw new PayslipExtractionFailedException('The local PDF rasterizer returned an incomplete page set.');
        }

        sort($images, SORT_NATURAL);
        $pageTexts = [];
        $nativeWords = [];

        foreach ($images as $image) {
            $page = $this->extractImageText($image);
            $pageTexts[] = $page->text;
            array_push($nativeWords, ...$page->nativeWordConfidences);
        }

        return new PayslipDocumentText(implode("\n\n", $pageTexts), [], $nativeWords);
    }

    private function extractImageText(string $filePath): PayslipDocumentText
    {
        $output = $this->runLocalProcess([
            $this->tesseractBinary,
            $filePath,
            'stdout',
            '-l',
            'eng+ind',
            'tsv',
        ], 'Local payslip OCR is unavailable.');

        $lines = preg_split('/\R/', trim($output));

        if (!is_array($lines) || count($lines) < 2) {
            throw new PayslipExtractionFailedException('Local OCR did not find readable text.');
        }

        $groupedWords = [];
        $nativeWords = [];

        foreach (array_slice($lines, 1) as $line) {
            $columns = str_getcsv($line, "\t", '"', '\\');

            if (count($columns) < 12 || $columns[0] !== '5' || trim((string) $columns[11]) === '') {
                continue;
            }

            $lineKey = implode(':', array_slice($columns, 1, 4));
            $word = trim((string) $columns[11]);
            $groupedWords[$lineKey][] = $word;
            $confidence = is_numeric($columns[10]) ? (float) $columns[10] : null;
            $nativeWords[] = [
                'text' => $word,
                'confidence' => $confidence !== null && $confidence >= 0 && $confidence <= 100
                    ? $confidence
                    : null,
            ];
        }

        $textLines = array_map(
            static fn (array $words): string => implode(' ', $words),
            array_values($groupedWords)
        );

        $text = trim(implode("\n", $textLines));

        if ($text === '') {
            throw new PayslipExtractionFailedException('Local OCR did not find readable text.');
        }

        return new PayslipDocumentText($text, [], $nativeWords);
    }

    /**
     * @param list<string> $command
     */
    private function runLocalProcess(array $command, string $unavailableMessage): string
    {
        if (!self::binaryAvailable($command[0])) {
            throw new PayslipExtractionUnavailableException($unavailableMessage);
        }

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        try {
            $process = proc_open($command, $descriptors, $pipes, null, null, ['bypass_shell' => true]);
        } catch (Throwable $exception) {
            throw new PayslipExtractionUnavailableException($unavailableMessage, 0, $exception);
        }

        if (!is_resource($process)) {
            throw new PayslipExtractionUnavailableException($unavailableMessage);
        }

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        if (!is_string($stdout) || !is_string($stderr)) {
            throw new PayslipExtractionFailedException('A local payslip extraction process returned invalid output.');
        }

        if (strlen($stdout) > 2_000_000 || strlen($stderr) > 64_000) {
            throw new PayslipExtractionFailedException('Local payslip extraction output exceeded its safety limit.');
        }

        if ($exitCode !== 0) {
            if (str_contains(strtolower($stderr), 'not recognized') || str_contains(strtolower($stderr), 'not found')) {
                throw new PayslipExtractionUnavailableException($unavailableMessage);
            }

            throw new PayslipExtractionFailedException('A local payslip extraction process failed.');
        }

        return $stdout;
    }

    private static function binaryAvailable(string $binary): bool
    {
        if (str_contains($binary, DIRECTORY_SEPARATOR) || str_contains($binary, '/') || str_contains($binary, '\\')) {
            return is_file($binary);
        }

        $path = getenv('PATH');

        if (!is_string($path) || $path === '') {
            return false;
        }

        $extensions = DIRECTORY_SEPARATOR === '\\' ? ['', '.exe'] : [''];

        foreach (explode(PATH_SEPARATOR, $path) as $directory) {
            foreach ($extensions as $extension) {
                if (is_file(rtrim($directory, '\\/') . DIRECTORY_SEPARATOR . $binary . $extension)) {
                    return true;
                }
            }
        }

        return false;
    }
}
