<?php

declare(strict_types=1);

namespace App\Platform\Access;

use Casbin\Model\Model;
use Casbin\Persist\Adapter;
use Casbin\Persist\AdapterHelper;
use PDO;
use RuntimeException;

/** MariaDB-backed Casbin adapter; policy writes use prepared statements. */
final class PdoCasbinAdapter implements Adapter
{
    use AdapterHelper;

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function loadPolicy(Model $model): void
    {
        $statement = $this->pdo->query('SELECT ptype, v0, v1, v2, v3, v4, v5 FROM casbin_rule ORDER BY id');
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $values = [];
            for ($i = 0; $i <= 5; $i++) {
                $values[] = (string)$row['v' . $i];
            }
            while ($values !== [] && end($values) === '') {
                array_pop($values);
            }
            $this->loadPolicyArray(array_merge([(string)$row['ptype']], $values), $model);
        }
    }

    public function savePolicy(Model $model): void
    {
        $wasInTransaction = $this->pdo->inTransaction();
        if (!$wasInTransaction) {
            $this->pdo->beginTransaction();
        }
        try {
            $this->pdo->exec('DELETE FROM casbin_rule');
            foreach (['p', 'g'] as $section) {
                if (!isset($model[$section])) {
                    continue;
                }
                foreach ($model[$section] as $ptype => $assertion) {
                    foreach ($assertion->policy as $rule) {
                        $this->insertRule((string)$ptype, $rule);
                    }
                }
            }
            if (!$wasInTransaction) {
                $this->pdo->commit();
            }
        } catch (\Throwable $error) {
            if (!$wasInTransaction && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw new RuntimeException('Could not persist authorization policies.', 0, $error);
        }
    }

    public function addPolicy(string $sec, string $ptype, array $rule): void
    {
        $this->insertRule($ptype, $rule);
    }

    public function removePolicy(string $sec, string $ptype, array $rule): void
    {
        $values = $this->normalizeRule($rule);
        $where = ['ptype = :ptype'];
        $params = ['ptype' => $ptype];
        for ($i = 0; $i < 6; $i++) {
            $where[] = 'v' . $i . ' = :v' . $i;
            $params['v' . $i] = $values[$i];
        }
        $statement = $this->pdo->prepare('DELETE FROM casbin_rule WHERE ' . implode(' AND ', $where));
        $statement->execute($params);
    }

    public function removeFilteredPolicy(string $sec, string $ptype, int $fieldIndex, string ...$fieldValues): void
    {
        if ($fieldIndex < 0 || $fieldIndex > 5 || count($fieldValues) > 6 - $fieldIndex) {
            throw new \InvalidArgumentException('Invalid Casbin policy filter.');
        }
        $where = ['ptype = :ptype'];
        $params = ['ptype' => $ptype];
        foreach ($fieldValues as $offset => $value) {
            if ($value === '') {
                continue;
            }
            $columnIndex = $fieldIndex + $offset;
            $where[] = 'v' . $columnIndex . ' = :v' . $columnIndex;
            $params['v' . $columnIndex] = $value;
        }
        $statement = $this->pdo->prepare('DELETE FROM casbin_rule WHERE ' . implode(' AND ', $where));
        $statement->execute($params);
    }

    /** @param array<int,string> $rule */
    private function insertRule(string $ptype, array $rule): void
    {
        $values = $this->normalizeRule($rule);
        $hash = hash('sha256', json_encode([$ptype, $values], JSON_THROW_ON_ERROR), true);
        $statement = $this->pdo->prepare(
            'INSERT INTO casbin_rule (ptype,v0,v1,v2,v3,v4,v5,rule_hash)
             VALUES (:ptype,:v0,:v1,:v2,:v3,:v4,:v5,:rule_hash)'
        );
        $statement->execute([
            'ptype' => $ptype,
            'v0' => $values[0], 'v1' => $values[1], 'v2' => $values[2],
            'v3' => $values[3], 'v4' => $values[4], 'v5' => $values[5],
            'rule_hash' => $hash,
        ]);
    }

    /** @param array<int,string> $rule @return array<int,string> */
    private function normalizeRule(array $rule): array
    {
        if (count($rule) > 6) {
            throw new \InvalidArgumentException('Casbin policy exceeds the supported field count.');
        }
        $values = array_map(static fn($value): string => (string)$value, array_values($rule));
        return array_pad($values, 6, '');
    }
}
