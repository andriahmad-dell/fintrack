<?php

declare(strict_types=1);

namespace FinTrack\Domain\Payslips;

use DirectoryIterator;
use finfo;
use RuntimeException;

final class PayslipFileService
{
    private const MAX_FILE_BYTES = 10 * 1024 * 1024;

    public function __construct(
        private readonly string $storageRoot,
        private readonly string $webRoot
    ) {
        if (!self::isAbsolutePath($storageRoot) || !self::isAbsolutePath($webRoot)) {
            throw new RuntimeException('Payslip storage and web-root paths must be absolute.');
        }
    }

    /**
     * @return array{source_file_reference: string, file_name: string, file_hash: string, mime_type: string}
     */
    public function storeOriginal(string $temporaryPath, string $clientFileName): array
    {
        if (!is_file($temporaryPath) || !is_readable($temporaryPath)) {
            throw new PayslipValidationException('file', 'Choose a readable PDF, JPEG, or PNG file.');
        }

        $size = filesize($temporaryPath);

        if ($size === false || $size < 1 || $size > self::MAX_FILE_BYTES) {
            throw new PayslipValidationException('file', 'The payslip must be between 1 byte and 10 MB.');
        }

        $fileInfo = new finfo(FILEINFO_MIME_TYPE);
        $mimeType = $fileInfo->file($temporaryPath);

        if (!is_string($mimeType) || !in_array($mimeType, ['application/pdf', 'image/jpeg', 'image/png'], true)) {
            throw new PayslipValidationException('file', 'Only PDF, JPEG, and PNG payslips are supported.');
        }

        $reference = bin2hex(random_bytes(32));
        $directory = $this->ensurePrivateRoot() . DIRECTORY_SEPARATOR . $reference;
        $this->ensurePrivateDirectory($directory);
        $path = $directory . DIRECTORY_SEPARATOR . 'original';

        if (!copy($temporaryPath, $path)) {
            throw new RuntimeException('The payslip could not be stored in private storage.');
        }

        if (DIRECTORY_SEPARATOR !== '\\' && !chmod($path, 0600)) {
            unlink($path);
            throw new RuntimeException('Private payslip file permissions could not be applied.');
        }

        $hash = hash_file('sha256', $path);

        if (!is_string($hash)) {
            unlink($path);
            throw new RuntimeException('The private payslip could not be fingerprinted.');
        }

        return [
            'source_file_reference' => $reference,
            'file_name' => self::safeFileName($clientFileName),
            'file_hash' => $hash,
            'mime_type' => $mimeType,
        ];
    }

    public function originalPath(string $reference): string
    {
        $path = $this->referenceDirectory($reference) . DIRECTORY_SEPARATOR . 'original';

        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException('The private payslip source is unavailable.');
        }

        return $path;
    }

    public function storeSourceText(string $sourceReference, string $text): string
    {
        return $this->storeSourceEvidence($sourceReference, $text, []);
    }

    /**
     * @param list<array{text: string, confidence: int|float|null}> $nativeWordConfidences
     */
    public function storeSourceEvidence(
        string $sourceReference,
        string $text,
        array $nativeWordConfidences
    ): string {
        if (
            preg_match('//u', $text) !== 1
            || strlen($text) > 2_000_000
            || !array_is_list($nativeWordConfidences)
            || count($nativeWordConfidences) > 10_000
        ) {
            throw new RuntimeException('Extracted payslip evidence is invalid or exceeds its safety limit.');
        }

        $directory = $this->referenceDirectory($sourceReference);
        $reference = bin2hex(random_bytes(32));
        $textPath = $directory . DIRECTORY_SEPARATOR . 'evidence-' . $reference . '.txt';
        $confidencePath = $directory . DIRECTORY_SEPARATOR . 'confidence-' . $reference . '.json';
        $confidenceJson = json_encode(
            $nativeWordConfidences,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );

        if (
            file_put_contents($textPath, $text, LOCK_EX) !== strlen($text)
            || file_put_contents($confidencePath, $confidenceJson, LOCK_EX) !== strlen($confidenceJson)
        ) {
            foreach ([$textPath, $confidencePath] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }

            throw new RuntimeException('Extracted payslip evidence could not be stored privately.');
        }

        if (
            DIRECTORY_SEPARATOR !== '\\'
            && (!chmod($textPath, 0600) || !chmod($confidencePath, 0600))
        ) {
            unlink($textPath);
            unlink($confidencePath);
            throw new RuntimeException('Private payslip evidence permissions could not be applied.');
        }

        return $reference;
    }

    public function sourceText(string $sourceReference, string $textReference): string
    {
        $path = $this->evidencePath($sourceReference, $textReference, 'txt');

        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException('Private payslip evidence is unavailable.');
        }

        $text = file_get_contents($path);

        if (!is_string($text) || preg_match('//u', $text) !== 1) {
            throw new RuntimeException('Private payslip evidence could not be read.');
        }

        return $text;
    }

    /**
     * @return list<array{text: string, confidence: int|float|null}>
     */
    public function sourceConfidence(string $sourceReference, string $textReference): array
    {
        $path = $this->evidencePath($sourceReference, $textReference, 'json');

        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException('Private payslip confidence evidence is unavailable.');
        }

        $json = file_get_contents($path);

        if (!is_string($json)) {
            throw new RuntimeException('Private payslip confidence evidence could not be read.');
        }

        $decoded = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

        if (!is_array($decoded) || !array_is_list($decoded)) {
            throw new RuntimeException('Private payslip confidence evidence is invalid.');
        }

        return $decoded;
    }

    public function createWorkingDirectory(string $sourceReference): string
    {
        $path = $this->referenceDirectory($sourceReference) . DIRECTORY_SEPARATOR . 'work'
            . DIRECTORY_SEPARATOR . bin2hex(random_bytes(24));
        $this->ensurePrivateDirectory($path);

        return $path;
    }

    public function removeWorkingDirectory(string $sourceReference, string $path): void
    {
        $workRoot = $this->referenceDirectory($sourceReference) . DIRECTORY_SEPARATOR . 'work';
        $realWorkRoot = realpath($workRoot);
        $realPath = realpath($path);

        if (
            $realWorkRoot === false
            || $realPath === false
            || !self::isWithin($realWorkRoot, $realPath)
        ) {
            throw new RuntimeException('The payslip extraction workspace is outside private storage.');
        }

        foreach (new DirectoryIterator($realPath) as $entry) {
            if ($entry->isDot()) {
                continue;
            }

            if (!$entry->isFile() && !$entry->isLink()) {
                throw new RuntimeException('The payslip extraction workspace contains an unexpected directory.');
            }

            if (!unlink($entry->getPathname())) {
                throw new RuntimeException('A temporary payslip extraction file could not be removed.');
            }
        }

        if (!rmdir($realPath)) {
            throw new RuntimeException('The payslip extraction workspace could not be removed.');
        }
    }

    public function deleteOriginal(string $reference): bool
    {
        return $this->deleteSourceMaterial($reference);
    }

    public function deleteSourceText(string $sourceReference, string $textReference): bool
    {
        $textDeleted = self::deleteIfPresent($this->evidencePath($sourceReference, $textReference, 'txt'));
        $confidenceDeleted = self::deleteIfPresent(
            $this->evidencePath($sourceReference, $textReference, 'json')
        );

        return $textDeleted && $confidenceDeleted;
    }

    public function purgeDerivedMaterial(string $sourceReference): bool
    {
        $directory = $this->referenceDirectory($sourceReference);

        if (!is_dir($directory)) {
            return true;
        }

        foreach (new DirectoryIterator($directory) as $entry) {
            if ($entry->isDot() || $entry->getFilename() === 'original') {
                continue;
            }

            if (!$this->removePath($entry->getPathname())) {
                return false;
            }
        }

        return true;
    }

    public function deleteSourceMaterial(string $sourceReference, bool $keepOriginal = false): bool
    {
        $directory = $this->referenceDirectory($sourceReference);

        if (!is_dir($directory)) {
            return true;
        }

        foreach (new DirectoryIterator($directory) as $entry) {
            if ($entry->isDot() || ($keepOriginal && $entry->getFilename() === 'original')) {
                continue;
            }

            if (!$this->removePath($entry->getPathname())) {
                return false;
            }
        }

        if ($keepOriginal) {
            return true;
        }

        return rmdir($directory);
    }

    private function ensurePrivateRoot(): string
    {
        if (!is_dir($this->storageRoot) && !mkdir($this->storageRoot, 0700, true) && !is_dir($this->storageRoot)) {
            throw new RuntimeException('Private payslip storage is unavailable.');
        }

        if (is_link($this->storageRoot)) {
            throw new RuntimeException('Private payslip storage must not be a symbolic link.');
        }

        $root = realpath($this->storageRoot);
        $webRoot = realpath($this->webRoot);

        if ($root === false || $webRoot === false || self::isWithin($webRoot, $root)) {
            throw new RuntimeException('Private payslip storage must resolve outside the web root.');
        }

        if (DIRECTORY_SEPARATOR !== '\\' && !chmod($root, 0700)) {
            throw new RuntimeException('Private payslip storage permissions could not be applied.');
        }

        return $root;
    }

    private function ensurePrivateDirectory(string $path): void
    {
        if (!is_dir($path) && !mkdir($path, 0700, true) && !is_dir($path)) {
            throw new RuntimeException('A private payslip storage directory could not be created.');
        }

        if (is_link($path) || realpath($path) === false) {
            throw new RuntimeException('Payslip storage directories must not be symbolic links.');
        }

        if (DIRECTORY_SEPARATOR !== '\\' && !chmod($path, 0700)) {
            throw new RuntimeException('Private payslip directory permissions could not be applied.');
        }
    }

    private function referenceDirectory(string $reference): string
    {
        if (preg_match('/\A[a-f0-9]{64}\z/', $reference) !== 1) {
            throw new RuntimeException('The private payslip reference is invalid.');
        }

        $root = $this->ensurePrivateRoot();
        $directory = $root . DIRECTORY_SEPARATOR . $reference;

        if (is_link($directory)) {
            throw new RuntimeException('Payslip source directories must not be symbolic links.');
        }

        $resolved = realpath($directory);

        if ($resolved !== false && !self::isWithin($root, $resolved)) {
            throw new RuntimeException('The private payslip reference resolved outside storage.');
        }

        return $directory;
    }

    private function evidencePath(string $sourceReference, string $textReference, string $extension): string
    {
        if (
            preg_match('/\A[a-f0-9]{64}\z/', $textReference) !== 1
            || !in_array($extension, ['txt', 'json'], true)
        ) {
            throw new RuntimeException('The private payslip evidence reference is invalid.');
        }

        $prefix = $extension === 'txt' ? 'evidence-' : 'confidence-';

        return $this->referenceDirectory($sourceReference)
            . DIRECTORY_SEPARATOR . $prefix . $textReference . '.' . $extension;
    }

    private static function deleteIfPresent(string $path): bool
    {
        return !file_exists($path) || unlink($path);
    }

    private static function safeFileName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = preg_replace('/[\x00-\x1F\x7F]/', '', $name) ?? '';
        $name = trim($name);

        if ($name === '' || preg_match('//u', $name) !== 1) {
            return 'payslip';
        }

        $characters = preg_split('//u', $name, -1, PREG_SPLIT_NO_EMPTY);

        return is_array($characters) ? implode('', array_slice($characters, 0, 255)) : 'payslip';
    }

    private static function isAbsolutePath(string $path): bool
    {
        return str_starts_with($path, DIRECTORY_SEPARATOR)
            || preg_match('/\A[A-Za-z]:[\\\\\/]/', $path) === 1;
    }

    private static function isWithin(string $parent, string $child): bool
    {
        $parent = rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $parent), DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR;
        $child = rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $child), DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR;

        return stripos($child, $parent) === 0;
    }

    private function removePath(string $path): bool
    {
        if (is_link($path) || is_file($path)) {
            return unlink($path);
        }

        if (!is_dir($path)) {
            return true;
        }

        foreach (new DirectoryIterator($path) as $entry) {
            if ($entry->isDot()) {
                continue;
            }

            if (!$this->removePath($entry->getPathname())) {
                return false;
            }
        }

        return rmdir($path);
    }
}
