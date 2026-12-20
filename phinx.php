<?php

declare(strict_types=1);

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
        // An isolated target for explicitly gated demo fixtures; never shares production DB env vars.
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
