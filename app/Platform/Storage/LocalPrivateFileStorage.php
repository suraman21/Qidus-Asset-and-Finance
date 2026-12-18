<?php

declare(strict_types=1);

namespace App\Platform\Storage;

use InvalidArgumentException;
use RuntimeException;

/**
 * Private local filesystem storage adapter rooted outside public/
 * (default: storage/app/private/documents). Strictly validates randomized
 * storage keys and canonical paths to prevent traversal or symlink escapes.
 */
final class LocalPrivateFileStorage implements FileStorageInterface
{
    public const string KEY_PATTERN = '/\A\d{4}\/\d{2}\/[a-f0-9]{32}\.[a-z0-9]{2,5}\z/D';

    private string $baseDir;

    public function __construct(string $baseDir)
    {
        $trimmed = rtrim($baseDir, '/\\');
        if ($trimmed === '') {
            throw new InvalidArgumentException('Storage base directory cannot be empty.');
        }
        $this->baseDir = $trimmed;
    }

    public function diskName(): string
    {
        return 'local_private';
    }

    public function rootPath(): string
    {
        return $this->ensureBaseDir();
    }

    public function putFromPath(string $sourcePath, string $storageKey): int
    {
        $this->assertValidKey($storageKey);
        if (!is_file($sourcePath) || !is_readable($sourcePath)) {
            throw new RuntimeException('Source file is not readable.');
        }

        $root = $this->ensureBaseDir();
        $target = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $storageKey);
        $targetDir = dirname($target);
        if (!is_dir($targetDir) && !@mkdir($targetDir, 0750, true) && !is_dir($targetDir)) {
            throw new RuntimeException('Could not initialize private storage directory.');
        }

        $realDir = realpath($targetDir);
        if ($realDir === false || !$this->isWithinRoot($realDir, $root)) {
            throw new RuntimeException('Resolved storage directory escaped private root.');
        }

        $tmpDest = $realDir . DIRECTORY_SEPARATOR . '.tmp_' . bin2hex(random_bytes(8));
        if (!@copy($sourcePath, $tmpDest)) {
            @unlink($tmpDest);
            throw new RuntimeException('Failed to write file into private storage.');
        }
        @chmod($tmpDest, 0640);

        $finalPath = $realDir . DIRECTORY_SEPARATOR . basename($storageKey);
        if (!@rename($tmpDest, $finalPath)) {
            @unlink($tmpDest);
            throw new RuntimeException('Failed to finalize file in private storage.');
        }

        $size = filesize($finalPath);
        if ($size === false) {
            throw new RuntimeException('Failed to read stored file size.');
        }
        return (int) $size;
    }

    /** @return resource|null */
    public function readStream(string $storageKey)
    {
        $path = $this->resolveExistingPath($storageKey);
        if ($path === null) {
            return null;
        }
        $stream = @fopen($path, 'rb');
        return is_resource($stream) ? $stream : null;
    }

    public function exists(string $storageKey): bool
    {
        return $this->resolveExistingPath($storageKey) !== null;
    }

    public function delete(string $storageKey): bool
    {
        $path = $this->resolveExistingPath($storageKey);
        if ($path === null) {
            return false;
        }
        return @unlink($path);
    }

    public function assertValidKey(string $storageKey): void
    {
        if (preg_match(self::KEY_PATTERN, $storageKey) !== 1) {
            throw new InvalidArgumentException('Invalid private storage key format.');
        }
    }

    private function resolveExistingPath(string $storageKey): ?string
    {
        if (preg_match(self::KEY_PATTERN, $storageKey) !== 1) {
            return null;
        }
        $root = realpath($this->baseDir);
        if ($root === false || !is_dir($root)) {
            return null;
        }
        $candidate = $root . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $storageKey);
        if (is_link($candidate) || !is_file($candidate)) {
            return null;
        }
        $real = realpath($candidate);
        if ($real === false || !$this->isWithinRoot($real, $root)) {
            return null;
        }
        return $real;
    }

    private function ensureBaseDir(): string
    {
        if (!is_dir($this->baseDir) && !@mkdir($this->baseDir, 0750, true) && !is_dir($this->baseDir)) {
            throw new RuntimeException('Private document storage directory is not writable.');
        }
        $real = realpath($this->baseDir);
        if ($real === false || !is_writable($real)) {
            throw new RuntimeException('Private document storage directory is not writable.');
        }
        return $real;
    }

    private function isWithinRoot(string $path, string $root): bool
    {
        $prefix = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        return $path === $root || str_starts_with($path, $prefix);
    }
}
