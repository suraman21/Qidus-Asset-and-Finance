<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateIdentitySchema extends AbstractMigration
{
    public function up(): void
    {
        $path = dirname(__DIR__) . '/schema/identity.sql';
        $sql = file_get_contents($path);
        if (!is_string($sql)) {
            throw new RuntimeException('Identity schema source is unavailable.');
        }
        $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
        foreach (preg_split('/;\s*(?:\r?\n|$)/', $sql, -1, PREG_SPLIT_NO_EMPTY) as $statement) {
            $statement = trim($statement);
            if ($statement !== '') {
                $this->execute($statement);
            }
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Identity data is security-critical and this migration is intentionally irreversible.');
    }
}
