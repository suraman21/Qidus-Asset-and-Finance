<?php

declare(strict_types=1);

namespace App\Tests\Unit\Core\Http;

use App\Core\Http\AssetUrl;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class AssetUrlTest extends TestCase
{
    private string $publicRoot;
    private string $assetFile;

    protected function setUp(): void
    {
        $this->publicRoot = sys_get_temp_dir() . '/qidus-assets-' . bin2hex(random_bytes(8));
        $this->assetFile = $this->publicRoot . '/assets/css/app.css';
        if (!mkdir(dirname($this->assetFile), 0700, true) && !is_dir(dirname($this->assetFile))) {
            self::fail('Could not create temporary public asset directory.');
        }
        file_put_contents($this->assetFile, 'body { color: green; }');
    }

    protected function tearDown(): void
    {
        if (is_file($this->assetFile)) {
            unlink($this->assetFile);
        }
        $cssDirectory = dirname($this->assetFile);
        if (is_dir($cssDirectory)) {
            rmdir($cssDirectory);
        }
        $assetsDirectory = dirname($cssDirectory);
        if (is_dir($assetsDirectory)) {
            rmdir($assetsDirectory);
        }
        if (is_dir($this->publicRoot)) {
            rmdir($this->publicRoot);
        }
    }

    public function testUrlFingerprintTracksAssetContent(): void
    {
        $first = AssetUrl::versioned('/assets/css/app.css', $this->publicRoot);
        self::assertSame('/assets/css/app.css?v=' . hash('sha256', 'body { color: green; }'), $first);

        file_put_contents($this->assetFile, 'body { color: blue; }');
        $second = AssetUrl::versioned('/assets/css/app.css', $this->publicRoot);

        self::assertNotSame($first, $second);
        self::assertSame('/assets/css/app.css?v=' . hash('sha256', 'body { color: blue; }'), $second);
    }

    public function testRejectsPathsOutsideThePublicAssetsDirectory(): void
    {
        $this->expectException(InvalidArgumentException::class);
        AssetUrl::versioned('/config/local.php', $this->publicRoot);
    }

    public function testRejectsTraversalSegments(): void
    {
        $this->expectException(InvalidArgumentException::class);
        AssetUrl::versioned('/assets/../config/local.php', $this->publicRoot);
    }

    public function testFailsClosedForMissingAsset(): void
    {
        $this->expectException(RuntimeException::class);
        AssetUrl::versioned('/assets/css/missing.css', $this->publicRoot);
    }
}
