<?php

declare(strict_types=1);

namespace App\Platform\Audit\Infrastructure;

use App\Platform\Audit\Domain\AuditCatalog;
use PDO;

/**
 * Read-only query repository for business_audit_events and asset_events (PRD §5.6, §12.3).
 *
 * Strictly never queries security_audit_events or technical application logs.
 * Uses unique PDO named parameters throughout (compatible with ATTR_EMULATE_PREPARES=false).
 */
final class AuditReadRepository
{
    public const int DEFAULT_PER_PAGE = 50;
    public const int MAX_PER_PAGE = 100;
    public const int EXPORT_MAX_ROWS = 10000;

    /** @var array<string, bool> */
    private array $tableCache = [];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param list<string> $allowedModules
     * @return array{total_audit:int, last_7d:int, non_success:int, distinct_actors:int, total_activity:int}
     */
    public function summary(array $allowedModules, bool $canViewActivity): array
    {
        $out = [
            'total_audit' => 0,
            'last_7d' => 0,
            'non_success' => 0,
            'distinct_actors' => 0,
            'total_activity' => 0,
        ];

        $modules = self::cleanModules($allowedModules);
        if ($modules !== [] && $this->tableExists('business_audit_events')) {
            $params = [];
            $in = self::inClause('sm', $modules, $params);
            $stmt = $this->pdo->prepare(
                "SELECT COUNT(*) AS total_audit,
                        SUM(CASE WHEN occurred_at >= DATE_SUB(UTC_TIMESTAMP(6), INTERVAL 7 DAY) THEN 1 ELSE 0 END) AS last_7d,
                        SUM(CASE WHEN outcome <> 'success' THEN 1 ELSE 0 END) AS non_success,
                        COUNT(DISTINCT actor_name) AS distinct_actors
                   FROM business_audit_events
                  WHERE module IN ({$in})"
            );
            $stmt->execute($params);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (is_array($row)) {
                $out['total_audit'] = (int) ($row['total_audit'] ?? 0);
                $out['last_7d'] = (int) ($row['last_7d'] ?? 0);
                $out['non_success'] = (int) ($row['non_success'] ?? 0);
                $out['distinct_actors'] = (int) ($row['distinct_actors'] ?? 0);
            }
        }

        if ($canViewActivity && $this->tableExists('asset_events')) {
            $out['total_activity'] = (int) $this->pdo->query('SELECT COUNT(*) FROM asset_events')->fetchColumn();
        }

        return $out;
    }

    /**
     * @param list<string> $allowedModules
     * @param array<string, mixed> $filters
     * @return array{items:list<array<string, mixed>>, total:int, page:int, per_page:int, total_pages:int}
     */
    public function searchAudit(array $allowedModules, array $filters = [], int $page = 1, int $perPage = self::DEFAULT_PER_PAGE): array
    {
        $perPage = max(1, min(self::MAX_PER_PAGE, $perPage));
        $page = max(1, $page);
        $built = $this->buildAuditWhere($allowedModules, $filters);
        if ($built === null) {
            return ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => $perPage, 'total_pages' => 1];
        }
        [$whereSql, $params] = $built;

        $cStmt = $this->pdo->prepare("SELECT COUNT(*) FROM business_audit_events WHERE {$whereSql}");
        $cStmt->execute($params);
        $total = (int) $cStmt->fetchColumn();
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        if ($total === 0) {
            return ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => $perPage, 'total_pages' => 1];
        }

        $stmt = $this->pdo->prepare(
            "SELECT id, module, actor_user_id, actor_name, operation, entity_type, entity_id,
                    entity_code, summary, before_json, after_json, outcome, source, occurred_at
               FROM business_audit_events
              WHERE {$whereSql}
              ORDER BY occurred_at DESC, id DESC
              LIMIT :lim OFFSET :off"
        );
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_STR);
        }
        $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'items' => $stmt->fetchAll(PDO::FETCH_ASSOC),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
        ];
    }

    /**
     * @param list<string> $allowedModules
     * @return ?array<string, mixed>
     */
    public function findAuditById(int $id, array $allowedModules): ?array
    {
        $modules = self::cleanModules($allowedModules);
        if ($id < 1 || $modules === [] || !$this->tableExists('business_audit_events')) {
            return null;
        }
        $params = [];
        $in = self::inClause('fm', $modules, $params);
        $stmt = $this->pdo->prepare(
            "SELECT id, module, actor_user_id, actor_name, operation, entity_type, entity_id,
                    entity_code, summary, before_json, after_json, outcome, source, occurred_at
               FROM business_audit_events
              WHERE id = :id AND module IN ({$in})
              LIMIT 1"
        );
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_STR);
        }
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /**
     * @param list<string> $allowedModules
     * @param array<string, mixed> $filters
     * @return array{rows:list<array<string, mixed>>, truncated:bool}
     */
    public function exportAuditRows(array $allowedModules, array $filters = [], int $limit = self::EXPORT_MAX_ROWS): array
    {
        $limit = max(1, min(self::EXPORT_MAX_ROWS, $limit));
        $built = $this->buildAuditWhere($allowedModules, $filters);
        if ($built === null) {
            return ['rows' => [], 'truncated' => false];
        }
        [$whereSql, $params] = $built;

        $stmt = $this->pdo->prepare(
            "SELECT id, module, actor_user_id, actor_name, operation, entity_type, entity_id,
                    entity_code, summary, before_json, after_json, outcome, source, occurred_at
               FROM business_audit_events
              WHERE {$whereSql}
              ORDER BY occurred_at DESC, id DESC
              LIMIT :lim"
        );
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_STR);
        }
        $stmt->bindValue(':lim', $limit + 1, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $truncated = count($rows) > $limit;
        if ($truncated) {
            $rows = array_slice($rows, 0, $limit);
        }
        return ['rows' => $rows, 'truncated' => $truncated];
    }

    /**
     * Returns distinct operations, actors, and entity types strictly within $allowedModules.
     *
     * @param list<string> $allowedModules
     * @return array{operations:list<string>, actors:list<string>}
     */
    public function listAuditFilterOptions(array $allowedModules): array
    {
        $modules = self::cleanModules($allowedModules);
        if ($modules === [] || !$this->tableExists('business_audit_events')) {
            return ['operations' => [], 'actors' => []];
        }

        $p1 = [];
        $in1 = self::inClause('om', $modules, $p1);
        $s1 = $this->pdo->prepare("SELECT DISTINCT operation FROM business_audit_events WHERE module IN ({$in1}) ORDER BY operation ASC LIMIT 200");
        $s1->execute($p1);
        $ops = array_values(array_filter(array_map('strval', $s1->fetchAll(PDO::FETCH_COLUMN)), static fn (string $v): bool => $v !== ''));

        $p2 = [];
        $in2 = self::inClause('am', $modules, $p2);
        $s2 = $this->pdo->prepare("SELECT DISTINCT actor_name FROM business_audit_events WHERE module IN ({$in2}) ORDER BY actor_name ASC LIMIT 200");
        $s2->execute($p2);
        $actors = array_values(array_filter(array_map('strval', $s2->fetchAll(PDO::FETCH_COLUMN)), static fn (string $v): bool => $v !== ''));

        return ['operations' => $ops, 'actors' => $actors];
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{items:list<array<string, mixed>>, total:int, page:int, per_page:int, total_pages:int}
     */
    public function searchActivity(array $filters = [], int $page = 1, int $perPage = self::DEFAULT_PER_PAGE): array
    {
        $perPage = max(1, min(self::MAX_PER_PAGE, $perPage));
        $page = max(1, $page);
        if (!$this->tableExists('asset_events')) {
            return ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => $perPage, 'total_pages' => 1];
        }
        [$whereSql, $params] = $this->buildActivityWhere($filters);

        $cStmt = $this->pdo->prepare("SELECT COUNT(*) FROM asset_events WHERE {$whereSql}");
        $cStmt->execute($params);
        $total = (int) $cStmt->fetchColumn();
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        if ($total === 0) {
            return ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => $perPage, 'total_pages' => 1];
        }

        $stmt = $this->pdo->prepare(
            "SELECT id, asset_id, asset_number, event_type, title, reference_code,
                    actor_user_id, actor_name, amount_cents, occurred_at
               FROM asset_events
              WHERE {$whereSql}
              ORDER BY occurred_at DESC, id DESC
              LIMIT :lim OFFSET :off"
        );
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_STR);
        }
        $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'items' => $stmt->fetchAll(PDO::FETCH_ASSOC),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
        ];
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{rows:list<array<string, mixed>>, truncated:bool}
     */
    public function exportActivityRows(array $filters = [], int $limit = self::EXPORT_MAX_ROWS): array
    {
        $limit = max(1, min(self::EXPORT_MAX_ROWS, $limit));
        if (!$this->tableExists('asset_events')) {
            return ['rows' => [], 'truncated' => false];
        }
        [$whereSql, $params] = $this->buildActivityWhere($filters);

        $stmt = $this->pdo->prepare(
            "SELECT id, asset_id, asset_number, event_type, title, reference_code,
                    actor_user_id, actor_name, amount_cents, occurred_at
               FROM asset_events
              WHERE {$whereSql}
              ORDER BY occurred_at DESC, id DESC
              LIMIT :lim"
        );
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_STR);
        }
        $stmt->bindValue(':lim', $limit + 1, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $truncated = count($rows) > $limit;
        if ($truncated) {
            $rows = array_slice($rows, 0, $limit);
        }
        return ['rows' => $rows, 'truncated' => $truncated];
    }

    /** @return list<string> */
    public function listActivityActors(): array
    {
        if (!$this->tableExists('asset_events')) {
            return [];
        }
        $stmt = $this->pdo->query("SELECT DISTINCT actor_name FROM asset_events WHERE actor_name IS NOT NULL AND actor_name <> '' ORDER BY actor_name ASC LIMIT 200");
        return array_values(array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN)));
    }

    /**
     * @param list<string> $allowedModules
     * @param array<string, mixed> $filters
     * @return ?array{0:string, 1:array<string, string>}
     */
    private function buildAuditWhere(array $allowedModules, array $filters): ?array
    {
        $modules = self::cleanModules($allowedModules);
        if ($modules === [] || !$this->tableExists('business_audit_events')) {
            return null;
        }
        $modFilter = trim((string) ($filters['module'] ?? ''));
        if ($modFilter !== '') {
            if (!in_array($modFilter, $modules, true)) {
                return null;
            }
            $modules = [$modFilter];
        }

        $params = [];
        $where = [];
        $in = self::inClause('bm', $modules, $params);
        $where[] = "module IN ({$in})";

        $entityType = trim((string) ($filters['entity_type'] ?? ''));
        if ($entityType !== '' && AuditCatalog::isValidEntityType($entityType)) {
            $where[] = 'entity_type = :etype';
            $params[':etype'] = $entityType;
        }

        $operation = trim((string) ($filters['operation'] ?? ''));
        if ($operation !== '' && strlen($operation) <= 64) {
            $where[] = 'operation = :op';
            $params[':op'] = $operation;
        }

        $outcome = trim((string) ($filters['outcome'] ?? ''));
        if ($outcome !== '' && AuditCatalog::isValidOutcome($outcome)) {
            $where[] = 'outcome = :outcome';
            $params[':outcome'] = $outcome;
        }

        $source = trim((string) ($filters['source'] ?? ''));
        if ($source !== '' && AuditCatalog::isValidSource($source)) {
            $where[] = 'source = :src';
            $params[':src'] = $source;
        }

        $actor = trim((string) ($filters['actor'] ?? ''));
        if ($actor !== '' && mb_strlen($actor, 'UTF-8') <= 160) {
            $where[] = 'actor_name = :actor';
            $params[':actor'] = $actor;
        }

        if (!empty($filters['has_diff'])) {
            $where[] = "((before_json IS NOT NULL AND before_json <> '' AND before_json <> 'null') OR (after_json IS NOT NULL AND after_json <> '' AND after_json <> 'null'))";
        }

        $fromUtc = is_string($filters['from_utc'] ?? null) ? trim($filters['from_utc']) : '';
        if ($fromUtc !== '') {
            $where[] = 'occurred_at >= :from_utc';
            $params[':from_utc'] = $fromUtc;
        }

        $toUtc = is_string($filters['to_utc'] ?? null) ? trim($filters['to_utc']) : '';
        if ($toUtc !== '') {
            $where[] = 'occurred_at < :to_utc';
            $params[':to_utc'] = $toUtc;
        }

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
            $where[] = '(actor_name LIKE :q1 OR operation LIKE :q2 OR entity_code LIKE :q3 OR summary LIKE :q4 OR entity_type LIKE :q5)';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
            $params[':q5'] = $like;
        }

        return [implode(' AND ', $where), $params];
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{0:string, 1:array<string, string>}
     */
    private function buildActivityWhere(array $filters): array
    {
        $params = [];
        $where = ['1 = 1'];

        $eventType = trim((string) ($filters['event_type'] ?? ''));
        if ($eventType !== '' && AuditCatalog::isValidActivityEventType($eventType)) {
            $where[] = 'event_type = :evtype';
            $params[':evtype'] = $eventType;
        }

        $actor = trim((string) ($filters['actor'] ?? ''));
        if ($actor !== '' && mb_strlen($actor, 'UTF-8') <= 160) {
            $where[] = 'actor_name = :actor';
            $params[':actor'] = $actor;
        }

        $fromUtc = is_string($filters['from_utc'] ?? null) ? trim($filters['from_utc']) : '';
        if ($fromUtc !== '') {
            $where[] = 'occurred_at >= :from_utc';
            $params[':from_utc'] = $fromUtc;
        }

        $toUtc = is_string($filters['to_utc'] ?? null) ? trim($filters['to_utc']) : '';
        if ($toUtc !== '') {
            $where[] = 'occurred_at < :to_utc';
            $params[':to_utc'] = $toUtc;
        }

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
            $where[] = '(asset_number LIKE :aq1 OR title LIKE :aq2 OR reference_code LIKE :aq3 OR actor_name LIKE :aq4)';
            $params[':aq1'] = $like;
            $params[':aq2'] = $like;
            $params[':aq3'] = $like;
            $params[':aq4'] = $like;
        }

        return [implode(' AND ', $where), $params];
    }

    private function tableExists(string $table): bool
    {
        if (isset($this->tableCache[$table])) {
            return $this->tableCache[$table];
        }
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :tbl'
        );
        $stmt->execute([':tbl' => $table]);
        $exists = (int) $stmt->fetchColumn() > 0;
        $this->tableCache[$table] = $exists;
        return $exists;
    }

    /**
     * @param list<string> $modules
     * @return list<string>
     */
    private static function cleanModules(array $modules): array
    {
        $out = [];
        foreach ($modules as $m) {
            if (AuditCatalog::isValidModule($m) && !in_array($m, $out, true)) {
                $out[] = $m;
            }
        }
        return $out;
    }

    /**
     * @param list<string> $values
     * @param array<string, string> $params
     */
    private static function inClause(string $prefix, array $values, array &$params): string
    {
        $holders = [];
        foreach (array_values($values) as $i => $val) {
            $ph = ':' . $prefix . $i;
            $holders[] = $ph;
            $params[$ph] = $val;
        }
        return implode(', ', $holders);
    }
}
