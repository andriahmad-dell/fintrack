<?php

declare(strict_types=1);

namespace FinTrack\Domain\Profile;

use RuntimeException;

class ProfilePhotoStorage
{
    public function __construct(
        private readonly string $storageRoot,
        private readonly string $webRoot,
        private readonly bool $enabled
    ) {
    }

    public function store(string $bytes): string
    {
        $root = $this->root();
        $key = bin2hex(random_bytes(32));
        $path = $root . DIRECTORY_SEPARATOR . $key;
        $file = @fopen($path, 'x+b');
        if ($file === false) {
            throw new RuntimeException('The private photo could not be stored.');
        }
        try {
            if ((DIRECTORY_SEPARATOR !== '\\' && !@chmod($path, 0600))
                || @fwrite($file, $bytes) !== strlen($bytes) || !@fflush($file)) {
                throw new RuntimeException('The private photo could not be stored safely.');
            }
        } catch (\Throwable $exception) {
            @fclose($file);
            if (!@unlink($path)) {
                throw new RuntimeException('Private photo cleanup failed.', 0, $exception);
            }
            throw $exception;
        }
        if (!@fclose($file)) {
            if (!@unlink($path)) {
                throw new RuntimeException('Private photo cleanup failed.');
            }
            throw new RuntimeException('The private photo could not be stored safely.');
        }
        return $key;
    }

    public function read(string $key): string
    {
        $path = $this->path($key);
        $content = @file_get_contents($path);
        if (!is_string($content)) {
            throw new RuntimeException('The private photo is unavailable.');
        }
        return $content;
    }

    public function delete(string $key): bool
    {
        $path = $this->path($key);
        return !file_exists($path) || @unlink($path);
    }

    private function path(string $key): string
    {
        if (preg_match('/\A[a-f0-9]{64}\z/', $key) !== 1) {
            throw new RuntimeException('The private photo reference is invalid.');
        }
        $path = $this->root() . DIRECTORY_SEPARATOR . $key;
        if (is_link($path)) {
            throw new RuntimeException('The private photo reference is invalid.');
        }
        return $path;
    }

    private function root(): string
    {
        if (!$this->enabled || ($this->storageRoot === '')
            || !(str_starts_with($this->storageRoot, DIRECTORY_SEPARATOR)
                || preg_match('/\A[A-Za-z]:[\\\\\/]/', $this->storageRoot) === 1)) {
            throw new RuntimeException('Private photo storage is unavailable.');
        }
        $webRoot = realpath($this->webRoot);
        $ancestor = $this->storageRoot;
        while (!file_exists($ancestor) && dirname($ancestor) !== $ancestor) {
            $ancestor = dirname($ancestor);
        }
        $resolvedAncestor = realpath($ancestor);
        if ($webRoot === false || $resolvedAncestor === false || self::within($webRoot, $resolvedAncestor)) {
            throw new RuntimeException('Private photo storage must be outside the web root.');
        }
        if (!is_dir($this->storageRoot) && !@mkdir($this->storageRoot, 0700, true) && !is_dir($this->storageRoot)) {
            throw new RuntimeException('Private photo storage is unavailable.');
        }
        if (is_link($this->storageRoot)) {
            throw new RuntimeException('Private photo storage is unavailable.');
        }
        $root = realpath($this->storageRoot);
        if ($root === false || $webRoot === false) {
            throw new RuntimeException('Private photo storage is unavailable.');
        }
        if (self::within($webRoot, $root)) {
            throw new RuntimeException('Private photo storage must be outside the web root.');
        }
        if (DIRECTORY_SEPARATOR !== '\\' && !@chmod($root, 0700)) {
            throw new RuntimeException('Private photo storage permissions could not be applied.');
        }
        return $root;
    }

    private static function within(string $parent, string $child): bool
    {
        $prefix = rtrim($parent, '\\/') . DIRECTORY_SEPARATOR;
        return strcasecmp($parent, $child) === 0
            || strncasecmp($child . DIRECTORY_SEPARATOR, $prefix, strlen($prefix)) === 0;
    }
}
