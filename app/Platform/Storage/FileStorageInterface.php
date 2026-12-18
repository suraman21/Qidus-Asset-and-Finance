<?php

declare(strict_types=1);

namespace App\Platform\Storage;

/**
 * Portable private file storage boundary (PRD §9.2, NFR portability).
 * Backed initially by LocalPrivateFileStorage outside public/; replaceable
 * with League Flysystem / S3-compatible adapters without changing callers.
 */
interface FileStorageInterface
{
    public function diskName(): string;

    public function rootPath(): string;

    /**
     * Copies a verified local file into private storage under $storageKey
     * using an atomic write and returns the stored byte count.
     */
    public function putFromPath(string $sourcePath, string $storageKey): int;

    /**
     * Opens a read-only binary stream for $storageKey, or null if absent.
     *
     * @return resource|null
     */
    public function readStream(string $storageKey);

    public function exists(string $storageKey): bool;

    public function delete(string $storageKey): bool;
}
