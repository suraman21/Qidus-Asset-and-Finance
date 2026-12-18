<?php

declare(strict_types=1);

namespace App\Platform\Documents\Infrastructure;

use App\Platform\Documents\Domain\DocumentCatalog;
use PDO;

/**
 * Persistence and polymorphic target lookup for the shared `documents` table.
 * Guards table availability with cached INFORMATION_SCHEMA checks so partial
 * integration suites (e.g. assets-only without inventory/procurement/documents)
 * remain safe. Uses unique named PDO placeholders (ATTR_EMULATE_PREPARES = false).
 */
final class DocumentRepository
{
    public const int DEFAULT_PER_PAGE = 25;
    public const int MAX_PER_PAGE = 100;

    /** @var array<string, bool> */
    private array $tableCache = [];

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function hasDocumentsSchema(): bool
    {
        return $this->tableExists('documents');
    }

    /** @return ?array<string, mixed> */
    public function findById(int $id, bool $includeDeleted = false): ?array
    {
        if ($id < 1 || !$this->hasDocumentsSchema()) {
            return null;
        }
        $sql = 'SELECT * FROM documents WHERE id = :id' . ($includeDeleted ? '' : ' AND deleted_at IS NULL') . ' LIMIT 1';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? self::hydrate($row) : null;
    }

    /** @return list<array<string, mixed>> */
    public function listForEntity(string $entityType, int $entityId, int $limit = 100): array
    {
        if ($entityId < 1 || !DocumentCatalog::isValidEntityType($entityType) || !$this->hasDocumentsSchema()) {
            return [];
        }
        $limit = max(1, min(200, $limit));
        $stmt = $this->pdo->prepare(
            'SELECT * FROM documents
              WHERE entity_type = :etype AND entity_id = :eid AND deleted_at IS NULL
              ORDER BY uploaded_at DESC, id DESC
              LIMIT :lim'
        );
        $stmt->bindValue(':etype', $entityType, PDO::PARAM_STR);
        $stmt->bindValue(':eid', $entityId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return array_map(self::hydrate(...), $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function countForEntity(string $entityType, int $entityId): int
    {
        if ($entityId < 1 || !DocumentCatalog::isValidEntityType($entityType) || !$this->hasDocumentsSchema()) {
            return 0;
        }
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM documents WHERE entity_type = :etype AND entity_id = :eid AND deleted_at IS NULL'
        );
        $stmt->execute([':etype' => $entityType, ':eid' => $entityId]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * @param list<string> $allowedEntityTypes
     * @return array{total_count:int, total_bytes:int, image_count:int, linked_count:int}
     */
    public function summary(array $allowedEntityTypes): array
    {
        $empty = ['total_count' => 0, 'total_bytes' => 0, 'image_count' => 0, 'linked_count' => 0];
        $types = self::cleanTypes($allowedEntityTypes);
        if ($types === [] || !$this->hasDocumentsSchema()) {
            return $empty;
        }
        $params = [];
        $in = self::inClause('st', $types, $params);
        $stmt = $this->pdo->prepare(
            "SELECT
                COUNT(*) AS total_count,
                COALESCE(SUM(size_bytes), 0) AS total_bytes,
                COALESCE(SUM(CASE WHEN is_image = 1 THEN 1 ELSE 0 END), 0) AS image_count,
                COALESCE(SUM(CASE WHEN entity_id IS NOT NULL THEN 1 ELSE 0 END), 0) AS linked_count
               FROM documents
              WHERE deleted_at IS NULL AND entity_type IN ({$in})"
        );
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return $empty;
        }
        return [
            'total_count' => (int) $row['total_count'],
            'total_bytes' => (int) $row['total_bytes'],
            'image_count' => (int) $row['image_count'],
            'linked_count' => (int) $row['linked_count'],
        ];
    }

    /**
     * @param list<string> $allowedEntityTypes
     * @param array{q?:string, entity_type?:string, category?:string, module?:string} $filters
     * @return array{items:list<array<string, mixed>>, total:int, page:int, per_page:int, total_pages:int}
     */
    public function search(array $allowedEntityTypes, array $filters = [], int $page = 1, int $perPage = self::DEFAULT_PER_PAGE): array
    {
        $perPage = max(1, min(self::MAX_PER_PAGE, $perPage));
        $page = max(1, $page);
        $types = self::cleanTypes($allowedEntityTypes);
        if ($types === [] || !$this->hasDocumentsSchema()) {
            return ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => $perPage, 'total_pages' => 1];
        }

        $filterType = trim((string) ($filters['entity_type'] ?? ''));
        if ($filterType !== '') {
            if (!in_array($filterType, $types, true)) {
                return ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => $perPage, 'total_pages' => 1];
            }
            $types = [$filterType];
        }

        $params = [];
        $where = ['deleted_at IS NULL'];
        $in = self::inClause('ft', $types, $params);
        $where[] = "entity_type IN ({$in})";

        $category = trim((string) ($filters['category'] ?? ''));
        if ($category !== '' && DocumentCatalog::isValidCategory($category)) {
            $where[] = 'category = :cat';
            $params[':cat'] = $category;
        }

        $module = trim((string) ($filters['module'] ?? ''));
        if ($module !== '' && in_array($module, DocumentCatalog::MODULES, true)) {
            $where[] = 'module = :mod';
            $params[':mod'] = $module;
        }

        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
            $where[] = '(document_number LIKE :q1 OR title LIKE :q2 OR original_filename LIKE :q3 OR entity_code LIKE :q4 OR notes LIKE :q5)';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
            $params[':q3'] = $like;
            $params[':q4'] = $like;
            $params[':q5'] = $like;
        }

        $whereSql = implode(' AND ', $where);
        $cStmt = $this->pdo->prepare("SELECT COUNT(*) FROM documents WHERE {$whereSql}");
        $cStmt->execute($params);
        $total = (int) $cStmt->fetchColumn();
        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = min($page, $totalPages);
        $offset = ($page - 1) * $perPage;

        if ($total === 0) {
            return ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => $perPage, 'total_pages' => 1];
        }

        $stmt = $this->pdo->prepare(
            "SELECT * FROM documents
              WHERE {$whereSql}
              ORDER BY uploaded_at DESC, id DESC
              LIMIT :lim OFFSET :off"
        );
        foreach ($params as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_STR);
        }
        $stmt->bindValue(':lim', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'items' => array_map(self::hydrate(...), $stmt->fetchAll(PDO::FETCH_ASSOC)),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
        ];
    }

    /**
     * Resolves a polymorphic target by numeric ID or reference code and reports whether
     * PRD retention rules lock attached historical documents against deletion.
     *
     * @return ?array{id:int, code:string, label:string, module:string, locked:bool, lock_reason:?string, url:?string}
     */
    public function resolveEntity(string $entityType, ?int $entityId, ?string $entityCode = null): ?array
    {
        $code = $entityCode !== null ? strtoupper(trim($entityCode)) : '';
        $byId = $entityId !== null && $entityId > 0;
        if (!$byId && $code === '') {
            return null;
        }

        if ($entityType === DocumentCatalog::TYPE_ASSET && $this->tableExists('assets')) {
            $row = $byId
                ? $this->fetchOne('SELECT id, asset_number, name, status FROM assets WHERE id = :v LIMIT 1', $entityId)
                : $this->fetchOne('SELECT id, asset_number, name, status FROM assets WHERE UPPER(asset_number) = :v LIMIT 1', $code);
            if ($row === null) {
                return null;
            }
            $locked = (string) $row['status'] === 'disposed';
            return [
                'id' => (int) $row['id'],
                'code' => (string) $row['asset_number'],
                'label' => (string) $row['name'],
                'module' => 'assets',
                'locked' => $locked,
                'lock_reason' => $locked ? 'Documents attached to a disposed asset are retained for audit history and cannot be deleted.' : null,
                'url' => DocumentCatalog::entityUrl($entityType, (int) $row['id']),
            ];
        }

        if ($entityType === DocumentCatalog::TYPE_MAINTENANCE && $this->tableExists('asset_maintenance_records')) {
            $row = $byId
                ? $this->fetchOne('SELECT id, reference_code, title FROM asset_maintenance_records WHERE id = :v LIMIT 1', $entityId)
                : $this->fetchOne('SELECT id, reference_code, title FROM asset_maintenance_records WHERE UPPER(reference_code) = :v LIMIT 1', $code);
            return $row === null ? null : [
                'id' => (int) $row['id'],
                'code' => (string) $row['reference_code'],
                'label' => (string) $row['title'],
                'module' => 'assets',
                'locked' => false,
                'lock_reason' => null,
                'url' => DocumentCatalog::entityUrl($entityType, (int) $row['id']),
            ];
        }

        if ($entityType === DocumentCatalog::TYPE_DISPOSAL && $this->tableExists('asset_requests')) {
            $row = $byId
                ? $this->fetchOne("SELECT id, reference_code, title, status FROM asset_requests WHERE request_type = 'disposal' AND id = :v LIMIT 1", $entityId)
                : $this->fetchOne("SELECT id, reference_code, title, status FROM asset_requests WHERE request_type = 'disposal' AND UPPER(reference_code) = :v LIMIT 1", $code);
            if ($row === null) {
                return null;
            }
            $locked = (string) $row['status'] === 'approved';
            return [
                'id' => (int) $row['id'],
                'code' => (string) $row['reference_code'],
                'label' => (string) $row['title'],
                'module' => 'assets',
                'locked' => $locked,
                'lock_reason' => $locked ? 'Evidence attached to an approved disposal request is retained for audit history and cannot be deleted.' : null,
                'url' => DocumentCatalog::entityUrl($entityType, (int) $row['id']),
            ];
        }

        if ($entityType === DocumentCatalog::TYPE_LOCATION && $this->tableExists('asset_locations')) {
            $row = $byId
                ? $this->fetchOne('SELECT id, code, name FROM asset_locations WHERE id = :v LIMIT 1', $entityId)
                : $this->fetchOne('SELECT id, code, name FROM asset_locations WHERE UPPER(code) = :v LIMIT 1', $code);
            return $row === null ? null : [
                'id' => (int) $row['id'],
                'code' => (string) $row['code'],
                'label' => (string) $row['name'],
                'module' => 'assets',
                'locked' => false,
                'lock_reason' => null,
                'url' => DocumentCatalog::entityUrl($entityType, (int) $row['id']),
            ];
        }

        if ($entityType === DocumentCatalog::TYPE_INVENTORY_ITEM && $this->tableExists('inventory_items')) {
            $row = $byId
                ? $this->fetchOne('SELECT id, item_code, name FROM inventory_items WHERE id = :v LIMIT 1', $entityId)
                : $this->fetchOne('SELECT id, item_code, name FROM inventory_items WHERE UPPER(item_code) = :v LIMIT 1', $code);
            return $row === null ? null : [
                'id' => (int) $row['id'],
                'code' => (string) $row['item_code'],
                'label' => (string) $row['name'],
                'module' => 'inventory',
                'locked' => false,
                'lock_reason' => null,
                'url' => DocumentCatalog::entityUrl($entityType, (int) $row['id']),
            ];
        }

        if ($entityType === DocumentCatalog::TYPE_PURCHASE_REQUEST && $this->tableExists('procurement_requests')) {
            $row = $byId
                ? $this->fetchOne('SELECT id, request_number, title FROM procurement_requests WHERE id = :v LIMIT 1', $entityId)
                : $this->fetchOne('SELECT id, request_number, title FROM procurement_requests WHERE UPPER(request_number) = :v LIMIT 1', $code);
            return $row === null ? null : [
                'id' => (int) $row['id'],
                'code' => (string) $row['request_number'],
                'label' => (string) $row['title'],
                'module' => 'procurement',
                'locked' => false,
                'lock_reason' => null,
                'url' => DocumentCatalog::entityUrl($entityType, (int) $row['id']),
            ];
        }

        if ($entityType === DocumentCatalog::TYPE_PURCHASE_ORDER && $this->tableExists('procurement_orders')) {
            $row = $byId
                ? $this->fetchOne(
                    'SELECT o.id, o.po_number, COALESCE(s.name, o.po_number) AS label
                       FROM procurement_orders o
                       LEFT JOIN procurement_suppliers s ON s.id = o.supplier_id
                      WHERE o.id = :v LIMIT 1',
                    $entityId,
                )
                : $this->fetchOne(
                    'SELECT o.id, o.po_number, COALESCE(s.name, o.po_number) AS label
                       FROM procurement_orders o
                       LEFT JOIN procurement_suppliers s ON s.id = o.supplier_id
                      WHERE UPPER(o.po_number) = :v LIMIT 1',
                    $code,
                );
            return $row === null ? null : [
                'id' => (int) $row['id'],
                'code' => (string) $row['po_number'],
                'label' => (string) $row['label'],
                'module' => 'procurement',
                'locked' => false,
                'lock_reason' => null,
                'url' => DocumentCatalog::entityUrl($entityType, (int) $row['id']),
            ];
        }

        if ($entityType === DocumentCatalog::TYPE_GOODS_RECEIPT && $this->tableExists('procurement_receipts')) {
            $hasLines = $this->tableExists('procurement_receipt_lines');
            $postedExpr = $hasLines
                ? "EXISTS (SELECT 1 FROM procurement_receipt_lines l WHERE l.receipt_id = r.id AND l.posting_status = 'posted')"
                : '0';
            $row = $byId
                ? $this->fetchOne("SELECT r.id, r.grn_number, {$postedExpr} AS is_posted FROM procurement_receipts r WHERE r.id = :v LIMIT 1", $entityId)
                : $this->fetchOne("SELECT r.id, r.grn_number, {$postedExpr} AS is_posted FROM procurement_receipts r WHERE UPPER(r.grn_number) = :v LIMIT 1", $code);
            if ($row === null) {
                return null;
            }
            $locked = ((int) $row['is_posted']) === 1;
            return [
                'id' => (int) $row['id'],
                'code' => (string) $row['grn_number'],
                'label' => (string) $row['grn_number'],
                'module' => 'procurement',
                'locked' => $locked,
                'lock_reason' => $locked ? 'Documents attached to a posted goods receipt are retained for audit history and cannot be deleted.' : null,
                'url' => DocumentCatalog::entityUrl($entityType, (int) $row['id']),
            ];
        }

        return null;
    }

    /**
     * Returns recent reference codes grouped by entity type for autocomplete hints on the Document Centre.
     *
     * @param list<string> $allowedWriteTypes
     * @return list<array{entity_type:string, code:string, label:string}>
     */
    public function listRecentReferenceHints(array $allowedWriteTypes, int $perType = 12): array
    {
        $perType = max(1, min(30, $perType));
        $hints = [];
        $queries = [
            DocumentCatalog::TYPE_ASSET => ['assets', 'SELECT asset_number AS code, name AS label FROM assets ORDER BY id DESC LIMIT ' . $perType],
            DocumentCatalog::TYPE_MAINTENANCE => ['asset_maintenance_records', 'SELECT reference_code AS code, title AS label FROM asset_maintenance_records ORDER BY id DESC LIMIT ' . $perType],
            DocumentCatalog::TYPE_DISPOSAL => ['asset_requests', "SELECT reference_code AS code, title AS label FROM asset_requests WHERE request_type = 'disposal' ORDER BY id DESC LIMIT " . $perType],
            DocumentCatalog::TYPE_INVENTORY_ITEM => ['inventory_items', 'SELECT item_code AS code, name AS label FROM inventory_items ORDER BY id DESC LIMIT ' . $perType],
            DocumentCatalog::TYPE_PURCHASE_REQUEST => ['procurement_requests', 'SELECT request_number AS code, title AS label FROM procurement_requests ORDER BY id DESC LIMIT ' . $perType],
            DocumentCatalog::TYPE_PURCHASE_ORDER => ['procurement_orders', 'SELECT po_number AS code, po_number AS label FROM procurement_orders ORDER BY id DESC LIMIT ' . $perType],
            DocumentCatalog::TYPE_GOODS_RECEIPT => ['procurement_receipts', 'SELECT grn_number AS code, grn_number AS label FROM procurement_receipts ORDER BY id DESC LIMIT ' . $perType],
            DocumentCatalog::TYPE_LOCATION => ['asset_locations', 'SELECT code, name AS label FROM asset_locations ORDER BY id DESC LIMIT ' . $perType],
        ];
        foreach ($allowedWriteTypes as $type) {
            if (!isset($queries[$type])) {
                continue;
            }
            [$tbl, $sql] = $queries[$type];
            if (!$this->tableExists($tbl)) {
                continue;
            }
            foreach ($this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $hints[] = [
                    'entity_type' => $type,
                    'code' => (string) $r['code'],
                    'label' => (string) $r['label'],
                ];
            }
        }
        return $hints;
    }

    /** @param array<string, mixed> $data */
    public function insert(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO documents (
                document_number, module, entity_type, entity_id, entity_code, category,
                title, notes, original_filename, storage_disk, storage_key, mime_type,
                extension, size_bytes, sha256, is_image, is_reencoded,
                uploaded_by_user_id, uploaded_by_name, uploaded_at
             ) VALUES (
                :doc_num, :module, :etype, :eid, :ecode, :category,
                :title, :notes, :orig_name, :disk, :skey, :mime,
                :ext, :size_bytes, :sha256, :is_image, :is_reencoded,
                :uid, :uname, UTC_TIMESTAMP(6)
             )'
        );
        $stmt->bindValue(':doc_num', (string) $data['document_number'], PDO::PARAM_STR);
        $stmt->bindValue(':module', (string) $data['module'], PDO::PARAM_STR);
        $stmt->bindValue(':etype', (string) $data['entity_type'], PDO::PARAM_STR);
        $stmt->bindValue(':eid', $data['entity_id'] !== null ? (int) $data['entity_id'] : null, $data['entity_id'] !== null ? PDO::PARAM_INT : PDO::PARAM_NULL);
        $stmt->bindValue(':ecode', $data['entity_code'] !== null ? (string) $data['entity_code'] : null, $data['entity_code'] !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':category', (string) $data['category'], PDO::PARAM_STR);
        $stmt->bindValue(':title', (string) $data['title'], PDO::PARAM_STR);
        $stmt->bindValue(':notes', $data['notes'] !== null ? (string) $data['notes'] : null, $data['notes'] !== null ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':orig_name', (string) $data['original_filename'], PDO::PARAM_STR);
        $stmt->bindValue(':disk', (string) $data['storage_disk'], PDO::PARAM_STR);
        $stmt->bindValue(':skey', (string) $data['storage_key'], PDO::PARAM_STR);
        $stmt->bindValue(':mime', (string) $data['mime_type'], PDO::PARAM_STR);
        $stmt->bindValue(':ext', (string) $data['extension'], PDO::PARAM_STR);
        $stmt->bindValue(':size_bytes', (int) $data['size_bytes'], PDO::PARAM_INT);
        $stmt->bindValue(':sha256', (string) $data['sha256'], PDO::PARAM_STR);
        $stmt->bindValue(':is_image', !empty($data['is_image']) ? 1 : 0, PDO::PARAM_INT);
        $stmt->bindValue(':is_reencoded', !empty($data['is_reencoded']) ? 1 : 0, PDO::PARAM_INT);
        $stmt->bindValue(':uid', $data['uploaded_by_user_id'] !== null ? (int) $data['uploaded_by_user_id'] : null, $data['uploaded_by_user_id'] !== null ? PDO::PARAM_INT : PDO::PARAM_NULL);
        $stmt->bindValue(':uname', (string) $data['uploaded_by_name'], PDO::PARAM_STR);
        $stmt->execute();
        return (int) $this->pdo->lastInsertId();
    }

    public function softDelete(int $id, int $userId, string $userName, ?string $reason): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE documents
                SET deleted_at = UTC_TIMESTAMP(6),
                    deleted_by_user_id = :uid,
                    deleted_by_name = :uname,
                    delete_reason = :reason
              WHERE id = :id AND deleted_at IS NULL'
        );
        $stmt->bindValue(':uid', $userId > 0 ? $userId : null, $userId > 0 ? PDO::PARAM_INT : PDO::PARAM_NULL);
        $stmt->bindValue(':uname', substr(trim($userName) !== '' ? trim($userName) : 'System', 0, 160), PDO::PARAM_STR);
        $stmt->bindValue(':reason', $reason !== null && trim($reason) !== '' ? substr(trim($reason), 0, 255) : null, $reason !== null && trim($reason) !== '' ? PDO::PARAM_STR : PDO::PARAM_NULL);
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->rowCount() === 1;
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

    /** @return ?array<string, mixed> */
    private function fetchOne(string $sql, int|string $value): ?array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':v', $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function hydrate(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['entity_id'] = $row['entity_id'] !== null ? (int) $row['entity_id'] : null;
        $row['size_bytes'] = (int) $row['size_bytes'];
        $row['is_image'] = (int) $row['is_image'] === 1;
        $row['is_reencoded'] = (int) $row['is_reencoded'] === 1;
        $row['uploaded_by_user_id'] = $row['uploaded_by_user_id'] !== null ? (int) $row['uploaded_by_user_id'] : null;
        $row['deleted_by_user_id'] = $row['deleted_by_user_id'] !== null ? (int) $row['deleted_by_user_id'] : null;
        $row['entity_url'] = DocumentCatalog::entityUrl((string) $row['entity_type'], $row['entity_id']);
        return $row;
    }

    /**
     * @param list<string> $types
     * @return list<string>
     */
    private static function cleanTypes(array $types): array
    {
        $out = [];
        $seen = [];
        foreach ($types as $t) {
            if (DocumentCatalog::isValidEntityType($t) && !isset($seen[$t])) {
                $seen[$t] = true;
                $out[] = $t;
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
        foreach ($values as $i => $v) {
            $key = ':' . $prefix . '_' . $i;
            $holders[] = $key;
            $params[$key] = $v;
        }
        return implode(', ', $holders);
    }
}
