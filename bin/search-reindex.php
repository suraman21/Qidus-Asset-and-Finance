#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * CLI-only Global Search reindex utility (Track D PR #27, cPanel Cron safe).
 *
 * Usage:
 *   php bin/search-reindex.php                  # Full rebuild of all 12 entity types
 *   php bin/search-reindex.php --if-stale       # Refresh only types whose watermark changed
 *   php bin/search-reindex.php --type=asset     # Rebuild a single entity type
 *   php bin/search-reindex.php --json           # Machine-readable JSON output
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    echo "Forbidden: CLI only.\n";
    exit(1);
}

$projectRoot = dirname(__DIR__);
require_once $projectRoot . '/vendor/autoload.php';

// Explicit requires keep the CLI resilient on source-only cPanel deployments with a
// pre-generated optimized class map (mirroring public/index.php lazy-loaders).
$files = [
    '/app/Core/Config/Settings.php',
    '/app/Core/Database/PdoFactory.php',
    '/app/Platform/Access/PermissionCatalog.php',
    '/app/Platform/Access/PlatformPolicyUpgrader.php',
    '/app/Platform/Documents/Domain/DocumentCatalog.php',
    '/app/Platform/Search/Domain/TextNormalizerInterface.php',
    '/app/Platform/Search/Domain/SearchCatalog.php',
    '/app/Platform/Search/Domain/AmharicNormalizer.php',
    '/app/Platform/Search/Infrastructure/SearchSourceExtractor.php',
    '/app/Platform/Search/Infrastructure/SearchIndexRepository.php',
    '/app/Platform/Search/Application/SearchIndexer.php',
];
foreach ($files as $rel) {
    require_once $projectRoot . $rel;
}

use App\Core\Config\Settings;
use App\Core\Database\PdoFactory;
use App\Platform\Access\PlatformPolicyUpgrader;
use App\Platform\Search\Application\SearchIndexer;
use App\Platform\Search\Domain\AmharicNormalizer;
use App\Platform\Search\Domain\SearchCatalog;
use App\Platform\Search\Infrastructure\SearchIndexRepository;
use App\Platform\Search\Infrastructure\SearchSourceExtractor;

$ifStale = false;
$asJson = false;
$onlyType = null;

foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--if-stale') {
        $ifStale = true;
    } elseif ($arg === '--json') {
        $asJson = true;
    } elseif (str_starts_with($arg, '--type=')) {
        $onlyType = trim(substr($arg, 7));
    } elseif ($arg === '--help' || $arg === '-h') {
        fwrite(STDOUT, "Usage: php bin/search-reindex.php [--if-stale] [--type=<entity_type>] [--json]\n");
        fwrite(STDOUT, 'Types: ' . implode(', ', SearchCatalog::allTypes()) . "\n");
        exit(0);
    } else {
        fwrite(STDERR, "Unknown argument: {$arg}\n");
        exit(2);
    }
}

if ($onlyType !== null && !SearchCatalog::isValidType($onlyType)) {
    fwrite(STDERR, "Unknown entity type: {$onlyType}\n");
    fwrite(STDERR, 'Allowed: ' . implode(', ', SearchCatalog::allTypes()) . "\n");
    exit(2);
}

$started = microtime(true);
try {
    $pdo = PdoFactory::create(Settings::fromEnvironment());
    PlatformPolicyUpgrader::ensureSearchSchema($pdo);
    $indexer = new SearchIndexer(
        new SearchSourceExtractor($pdo),
        new SearchIndexRepository($pdo, new AmharicNormalizer()),
    );
    $types = $onlyType !== null ? [$onlyType] : SearchCatalog::allTypes();
    $counts = $ifStale ? $indexer->syncIfStale($types) : $indexer->rebuildAll($onlyType);
    $elapsedMs = (int) round((microtime(true) - $started) * 1000);
    $total = array_sum($counts);

    if ($asJson) {
        fwrite(STDOUT, json_encode([
            'ok' => true,
            'mode' => $ifStale ? 'if_stale' : 'rebuild',
            'total_indexed' => $total,
            'elapsed_ms' => $elapsedMs,
            'counts' => $counts,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
    } else {
        $modeLabel = $ifStale ? 'incremental sync' : 'full rebuild';
        fwrite(STDOUT, sprintf("Search %s complete: %d row(s) indexed across %d type(s) in %d ms.\n", $modeLabel, $total, count($counts), $elapsedMs));
        foreach ($counts as $type => $cnt) {
            fwrite(STDOUT, sprintf("  - %-20s %d\n", $type, $cnt));
        }
    }
    exit(0);
} catch (Throwable $e) {
    fwrite(STDERR, 'Search reindex failed: ' . $e->getMessage() . "\n");
    exit(1);
}
