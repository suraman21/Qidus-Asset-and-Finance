<?php

declare(strict_types=1);

namespace App\Core\Database;

use App\Core\Config\Settings;
use PDO;

final class PdoFactory
{
    public static function create(Settings $settings): PDO
    {
        return new PDO(
            $settings->databaseDsn(),
            $settings->required('DB_USER'),
            $settings->required('DB_PASSWORD'),
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_STRINGIFY_FETCHES => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
            ]
        );
    }
}
