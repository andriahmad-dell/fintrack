<?php

declare(strict_types=1);

namespace FinTrack\Domain\Profile;

use finfo;
use RuntimeException;

final class ProfileImageValidator
{
    private const MAX_BYTES = 5242880;
    private const PROCESSING_RESERVE = 16777216;

    /** @return array{bytes: string, mime_type: string} */
    public function validate(string $bytes): array
    {
        $size = strlen($bytes);
        if ($size < 1 || $size > self::MAX_BYTES) {
            throw new ProfileValidationException('photo', 'Choose a JPEG, PNG, or WebP photo up to 5 MiB.');
        }
        if (!function_exists('imagecreatefromstring') || !class_exists(finfo::class)) {
            throw new RuntimeException('Photo validation is unavailable.');
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if (!is_string($mime) || !in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new ProfileValidationException('photo', 'Choose a valid JPEG, PNG, or WebP photo.');
        }
        $encoder = match ($mime) {
            'image/jpeg' => 'imagejpeg',
            'image/png' => 'imagepng',
            'image/webp' => 'imagewebp',
        };
        if (!function_exists($encoder)) {
            throw new RuntimeException('Photo validation is unavailable for this format.');
        }
        $this->validateContainer($bytes, $mime);
        $dimensions = @getimagesizefromstring($bytes);
        if (!is_array($dimensions) || ($dimensions['mime'] ?? null) !== $mime
            || $dimensions[0] < 1 || $dimensions[1] < 1) {
            throw new ProfileValidationException('photo', 'The photo is malformed.');
        }
        $limit = ini_parse_quantity((string) ini_get('memory_limit'));
        if ($limit < 1) {
            throw new RuntimeException('Photo processing requires a configured memory limit.');
        }
        $available = max(0, $limit - memory_get_usage(true) - self::PROCESSING_RESERVE);
        $maxPixels = intdiv($available, 16);
        if ($dimensions[0] > intdiv($maxPixels, $dimensions[1])) {
            throw new ProfileValidationException('photo', "The photo exceeds this server's safe processing capacity.");
        }
        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            throw new ProfileValidationException('photo', 'The photo could not be decoded safely.');
        }
        try {
            imagealphablending($image, false);
            imagesavealpha($image, true);
            $clean = false;
            foreach ($mime === 'image/png' ? [9] : [90, 75, 60, 45, 30, 15, 0] as $quality) {
                ob_start();
                try {
                    $encoded = match ($mime) {
                        'image/jpeg' => imagejpeg($image, null, $quality),
                        'image/png' => imagepng($image, null, $quality),
                        'image/webp' => imagewebp($image, null, $quality),
                    };
                    $candidate = ob_get_contents();
                } finally {
                    ob_end_clean();
                }
                if (!$encoded || !is_string($candidate) || $candidate === '') {
                    throw new ProfileValidationException('photo', 'The photo could not be processed safely.');
                }
                if (strlen($candidate) <= self::MAX_BYTES) {
                    $clean = $candidate;
                    break;
                }
            }
        } finally {
            imagedestroy($image);
        }
        if (!is_string($clean)) {
            throw new ProfileValidationException('photo', 'The photo could not be processed within the storage limit.');
        }

        return ['bytes' => $clean, 'mime_type' => $mime];
    }

    private function validateContainer(string $bytes, string $mime): void
    {
        if ($mime === 'image/png') {
            $this->validatePng($bytes);
        } elseif ($mime === 'image/webp') {
            $this->validateWebp($bytes);
        } else {
            $this->validateJpeg($bytes);
        }
    }

    private function validatePng(string $bytes): void
    {
        if (!str_starts_with($bytes, "\x89PNG\r\n\x1a\n")) {
            $this->invalid();
        }
        $offset = 8;
        $length = strlen($bytes);
        $first = true;
        while ($offset + 12 <= $length) {
            $size = unpack('N', substr($bytes, $offset, 4))[1];
            $type = substr($bytes, $offset + 4, 4);
            if ($size > $length - $offset - 12 || preg_match('/\A[A-Za-z]{4}\z/', $type) !== 1) {
                $this->invalid();
            }
            $data = substr($bytes, $offset + 8, $size);
            if (!hash_equals(hash('crc32b', $type . $data, true), substr($bytes, $offset + 8 + $size, 4))
                || ($first && ($type !== 'IHDR' || $size !== 13))) {
                $this->invalid();
            }
            if (!in_array($type, ['IHDR', 'PLTE', 'IDAT', 'IEND', 'tRNS'], true)) {
                $this->assertSafeMetadata($data);
                if (in_array($type, ['zTXt', 'iTXt', 'iCCP'], true)) {
                    $this->validateCompressedPngMetadata($type, $data);
                }
            }
            $offset += $size + 12;
            $first = false;
            if ($type === 'IEND') {
                if ($size !== 0 || $offset !== $length) {
                    $this->invalid();
                }
                return;
            }
        }
        $this->invalid();
    }

    private function validateCompressedPngMetadata(string $type, string $data): void
    {
        $separator = strpos($data, "\0");
        if ($separator === false || $separator < 1 || $separator > 79) {
            $this->invalid();
        }
        $offset = $separator + 1;
        if ($type === 'iTXt') {
            if (strlen($data) < $offset + 2 || !in_array(ord($data[$offset]), [0, 1], true) || ord($data[$offset + 1]) !== 0) {
                $this->invalid();
            }
            $compressed = ord($data[$offset]) === 1;
            $offset += 2;
            for ($i = 0; $i < 2; ++$i) {
                $end = strpos($data, "\0", $offset);
                if ($end === false) {
                    $this->invalid();
                }
                $offset = $end + 1;
            }
        } else {
            if (!isset($data[$offset]) || ord($data[$offset]) !== 0) {
                $this->invalid();
            }
            $compressed = true;
            ++$offset;
        }
        $payload = substr($data, $offset);
        if ($compressed) {
            $payload = @gzuncompress($payload, self::MAX_BYTES + 1);
            if (!is_string($payload) || strlen($payload) > self::MAX_BYTES) {
                $this->invalid();
            }
        }
        $this->assertSafeMetadata($payload);
    }

    private function validateWebp(string $bytes): void
    {
        $length = strlen($bytes);
        if ($length < 20 || substr($bytes, 0, 4) !== 'RIFF' || substr($bytes, 8, 4) !== 'WEBP'
            || unpack('V', substr($bytes, 4, 4))[1] !== $length - 8) {
            $this->invalid();
        }
        $offset = 12;
        while ($offset + 8 <= $length) {
            $type = substr($bytes, $offset, 4);
            $size = unpack('V', substr($bytes, $offset + 4, 4))[1];
            if ($size > $length - $offset - 8) {
                $this->invalid();
            }
            if (!in_array($type, ['VP8 ', 'VP8L', 'VP8X', 'ALPH', 'ANIM', 'ANMF'], true)) {
                $this->assertSafeMetadata(substr($bytes, $offset + 8, $size));
            }
            $offset += 8 + $size + ($size % 2);
        }
        if ($offset !== $length) {
            $this->invalid();
        }
    }

    private function validateJpeg(string $bytes): void
    {
        $length = strlen($bytes);
        if (!str_starts_with($bytes, "\xff\xd8")) {
            $this->invalid();
        }
        $offset = 2;
        $scan = false;
        while ($offset < $length) {
            if ($scan) {
                $next = strpos($bytes, "\xff", $offset);
                if ($next === false || $next + 1 >= $length) {
                    $this->invalid();
                }
                $offset = $next;
            }
            if (ord($bytes[$offset]) !== 0xff) {
                $this->invalid();
            }
            while ($offset < $length && ord($bytes[$offset]) === 0xff) {
                ++$offset;
            }
            if ($offset >= $length) {
                $this->invalid();
            }
            $marker = ord($bytes[$offset++]);
            if ($scan && ($marker === 0x00 || ($marker >= 0xd0 && $marker <= 0xd7))) {
                continue;
            }
            if ($marker === 0xd9) {
                if ($offset !== $length) {
                    $this->invalid();
                }
                return;
            }
            $scan = false;
            if ($offset + 2 > $length) {
                $this->invalid();
            }
            $size = unpack('n', substr($bytes, $offset, 2))[1];
            if ($size < 2 || $size > $length - $offset) {
                $this->invalid();
            }
            if (($marker >= 0xe0 && $marker <= 0xef) || $marker === 0xfe) {
                $this->assertSafeMetadata(substr($bytes, $offset + 2, $size - 2));
            }
            $offset += $size;
            $scan = $marker === 0xda;
        }
        $this->invalid();
    }

    private function assertSafeMetadata(string $metadata): void
    {
        if (preg_match('/<\?(?:php|=)|<script\b|(?:javascript|vbscript)\s*:|\x7fELF|MZ.{0,128}PE\x00\x00/is', $metadata) === 1) {
            throw new ProfileValidationException('photo', 'The photo contains unsafe metadata.');
        }
    }

    private function invalid(): never
    {
        throw new ProfileValidationException('photo', 'The photo is malformed or contains extra data.');
    }
}
