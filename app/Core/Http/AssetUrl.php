<?php

declare(strict_types=1);

namespace App\Core\Http;

use InvalidArgumentException;
use RuntimeException;

/** Produces content-addressed URLs for public assets to prevent stale browser/CDN copies. */
final class AssetUrl
{
    public static function versioned(string $urlPath, string $publicRoot): string
    {
        if (!preg_match('~\A/assets/[A-Za-z0-9._/-]+\z~D', $urlPath)) {
            throw new InvalidArgumentException('Asset URL must be an absolute path under /assets/.');
        }

        $segments = explode('/', substr($urlPath, strlen('/assets/')));
        if ($segments === [] || in_array('', $segments, true) || in_array('.', $segments, true) || in_array('..', $segments, true)) {
            throw new InvalidArgumentException('Asset URL contains an invalid path segment.');
        }

        $root = realpath($publicRoot);
        if ($root === false || !is_dir($root)) {
            throw new RuntimeException('Public asset root is unavailable.');
        }

        $file = realpath($root . DIRECTORY_SEPARATOR . $urlPath);
        $rootPrefix = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if ($file === false || !str_starts_with($file, $rootPrefix) || !is_file($file) || !is_readable($file)) {
            throw new RuntimeException('Public asset is missing or unreadable.');
        }

        $digest = hash_file('sha256', $file);
        if (!is_string($digest)) {
            throw new RuntimeException('Public asset fingerprint could not be calculated.');
        }

        return $urlPath . '?v=' . $digest;
    }
}
