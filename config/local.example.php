<?php

declare(strict_types=1);

// Copy to config/local.php on the server, fill with protected values, and chmod 600.
// This file is outside public/ when the web root is configured as the repository's public/ directory.
return [
    'APP_ENV' => 'production',
    'DB_HOST' => 'localhost',
    'DB_PORT' => '3306',
    'DB_NAME' => 'cpanel_account_qidus',
    'DB_USER' => 'cpanel_account_qidusapp',
    'DB_PASSWORD' => 'replace-with-database-password',
    'QIDUS_INSTALL_KEY' => 'replace-with-a-unique-random-secret-of-at-least-32-bytes',
    'QIDUS_RATE_LIMIT_KEY' => 'replace-with-a-different-random-secret-of-at-least-32-bytes',
];
