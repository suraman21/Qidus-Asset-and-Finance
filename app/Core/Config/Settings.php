<?php

declare(strict_types=1);

namespace App\Core\Config;

use RuntimeException;

final class Settings
{
    /** @param array<string,string> $values */
    public function __construct(private readonly array $values)
    {
    }

    public static function fromEnvironment(): self
    {
        $names = ['APP_ENV', 'DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASSWORD', 'DB_PORT', 'QIDUS_INSTALL_KEY', 'QIDUS_RATE_LIMIT_KEY'];
        $values = [];
        $localConfig = dirname(__DIR__, 3) . '/config/local.php';
        if (is_file($localConfig)) {
            $localValues = require $localConfig;
            if (!is_array($localValues)) {
                throw new RuntimeException('Local application configuration must return an array.');
            }
            foreach ($names as $name) {
                if (array_key_exists($name, $localValues)) {
                    if (!is_string($localValues[$name])) {
                        throw new RuntimeException('Local application configuration values must be strings.');
                    }
                    $values[$name] = $localValues[$name];
                }
            }
        }
        // Process environment values intentionally override the private local file.
        foreach ($names as $name) {
            $value = getenv($name);
            if ($value !== false) {
                $values[$name] = $value;
            }
        }
        return new self($values);
    }

    public function get(string $name, ?string $default = null): ?string
    {
        return $this->values[$name] ?? $default;
    }

    public function required(string $name): string
    {
        $value = $this->get($name);
        if ($value === null || $value === '') {
            throw new RuntimeException('Required application configuration is missing: ' . $name);
        }
        return $value;
    }

    public function isProduction(): bool
    {
        return $this->get('APP_ENV', 'production') === 'production';
    }

    public function databaseDsn(): string
    {
        return sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $this->required('DB_HOST'), $this->get('DB_PORT', '3306'), $this->required('DB_NAME'));
    }
}
