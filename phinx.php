<?php

declare(strict_types=1);

$localConfig = [];
$localConfigPath = __DIR__ . '/config/local.php';
if (is_file($localConfigPath)) {
    $loadedConfig = require $localConfigPath;
    if (!is_array($loadedConfig)) {
        throw new RuntimeException('Local configuration must return an array.');
    }
    $localConfig = $loadedConfig;
}

$setting = static function (string $name, string $default = '') use ($localConfig): string {
    $environmentValue = getenv($name);
    if ($environmentValue !== false) {
        return $environmentValue;
    }
    $localValue = $localConfig[$name] ?? null;
    return is_string($localValue) ? $localValue : $default;
};
$developmentAppEnv = strtolower($setting('APP_ENV', 'production'));
$allowDevelopmentDatabase = in_array($developmentAppEnv, ['development', 'local', 'testing'], true);
$developmentDatabaseName = $allowDevelopmentDatabase ? $setting('DB_NAME') : '';
if ($allowDevelopmentDatabase && $developmentDatabaseName === '') {
    throw new RuntimeException('Phinx development DB_NAME is empty. Set it in config/local.php or the DB_NAME environment variable.');
}

return [
    'paths' => [
        'migrations' => '%%PHINX_CONFIG_DIR%%/database/migrations',
        'seeds' => '%%PHINX_CONFIG_DIR%%/database/seeds',
    ],
    'environments' => [
        'default_environment' => 'production',
        'production' => [
            'adapter' => 'mysql',
            'host' => getenv('DB_HOST') ?: '127.0.0.1',
            'name' => getenv('DB_NAME') ?: '',
            'user' => getenv('DB_USER') ?: '',
            'pass' => getenv('DB_PASSWORD') ?: '',
            'port' => getenv('DB_PORT') ?: 3306,
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
        ],
        // Development uses the app's original DB settings, including ignored config/local.php.
        'development' => [
            'adapter' => 'mysql',
            'host' => $setting('DB_HOST', '127.0.0.1'),
            'name' => $developmentDatabaseName,
            'user' => $setting('DB_USER'),
            'pass' => $setting('DB_PASSWORD'),
            'port' => $setting('DB_PORT', '3306'),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
        ],
        // A separate optional target for disposable demo databases.
        'demo' => [
            'adapter' => 'mysql',
            'host' => getenv('DEMO_DB_HOST') ?: '127.0.0.1',
            'name' => getenv('DEMO_DB_NAME') ?: '',
            'user' => getenv('DEMO_DB_USER') ?: '',
            'pass' => getenv('DEMO_DB_PASSWORD') ?: '',
            'port' => getenv('DEMO_DB_PORT') ?: 3306,
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
        ],
        'testing' => [
            'adapter' => 'mysql',
            'host' => getenv('TEST_DB_HOST') ?: '127.0.0.1',
            'name' => getenv('TEST_DB_NAME') ?: 'qidus_test',
            'user' => getenv('TEST_DB_USER') ?: 'root',
            'pass' => getenv('TEST_DB_PASSWORD') ?: '',
            'port' => getenv('TEST_DB_PORT') ?: 3306,
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
        ],
    ],
    'version_order' => 'creation',
];
