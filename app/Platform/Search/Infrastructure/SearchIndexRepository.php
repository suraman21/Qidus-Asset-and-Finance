<?php

declare(strict_types=1);

namespace App\Platform\Search\Infrastructure;

use App\Platform\Search\Domain\SearchCatalog;
use App\Platform\Search\Domain\TextNormalizerInterface;
use PDO;
use Throwable;

/**
 * Persistence gateway for `search_documents` and `search_index_state`.
 */
final class SearchIndexRepository
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly TextNormalizerInterface $normalizer,
    ) {
    }

    /**
     * Returns stored freshness state keyed by `entity_type`.
     *
     * @return array<string, array{count:int, max_id:int, max_stamp:string, indexed_count:int, last_indexed_at:string}>
     */
    public function loadAllStates(): array
    {
        $rows = $this->pdo->query(
            'SELECT entity_type, source_row_count, source_max_id, source_max_stamp, indexed_row_count, last_indexed_at
               FROM search_index_state'
        )->fetchAll(PDO::FETCH_ASSOC);
        $out = [];
        foreach ($rows as $r) {
            $out[(string) $r['entity_type']] = [
                'count' => (int) $r['source_row_count'],
                'max_id' => (int) $r['source_max_id'],
                'max_stamp' => (string) $r['source_max_stamp'],
                'indexed_count' => (int) $r['indexed_row_count'],
                'last_indexed_at' => (string) $r['last_indexed_at'],
            ];
        }
        return $out;
    }

    /**
     * Atomically upserts all current rows for `$entityType`, prunes removed rows,
     * and records the updated freshness watermark.
     *
     * @param list<array<string, mixed>> $records
     * @param array{count:int, max_id:int, max_stamp:string} $watermark
     */
    public function replaceType(string $entityType, array $records, array $watermark): int
    {
        if (!SearchCatalog::isValidType($entityType)) {
            return 0;
        }
        $runStamp = gmdate('Y-m-d H:i:s.') . sprintf('%06d', random_int(100000, 999999));
        $started = !$this->pdo->inTransaction();
        if ($started) {
            $this->pdo->beginTransaction();
        }
        try {
            $upsert = $this->prepareUpsert();
            $indexed = 0;
            foreach ($records as $rec) {
                $this->executeUpsert($upsert, $rec, $runStamp);
                $indexed++;
            }

            $prune = $this->pdo->prepare(
                'DELETE FROM search_documents WHERE entity_type = :etype AND indexed_at <> :stamp'
            );
            $prune->execute(['etype' => $entityType, 'stamp' => $runStamp]);

            $state = $this->pdo->prepare(
                'INSERT INTO search_index_state (entity_type, source_row_count, source_max_id, source_max_stamp, indexed_row_count, last_indexed_at)
                 VALUES (:etype, :sc, :mid, :ms, :ic, :ts)
                 ON DUPLICATE KEY UPDATE
                     source_row_count = VALUES(source_row_count),
                     source_max_id = VALUES(source_max_id),
                     source_max_stamp = VALUES(source_max_stamp),
                     indexed_row_count = VALUES(indexed_row_count),
                     last_indexed_at = VALUES(last_indexed_at)'
            );
            $state->execute([
                'etype' => $entityType,
                'sc' => $watermark['count'],
                'mid' => $watermark['max_id'],
                'ms' => $watermark['max_stamp'],
                'ic' => $indexed,
                'ts' => $runStamp,
            ]);

            if ($started) {
                $this->pdo->commit();
            }
            return $indexed;
        } catch (Throwable $e) {
            if ($started && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /** @param array<string, mixed> $record */
    public function upsertOne(array $record): void
    {
        $stamp = gmdate('Y-m-d H:i:s.u');
        $this->executeUpsert($this->prepareUpsert(), $record, $stamp);
    }

    public function deleteOne(string $entityType, int $entityId): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM search_documents WHERE entity_type = :etype AND entity_id = :eid');
        $stmt->execute(['etype' => $entityType, 'eid' => $entityId]);
    }

    private function prepareUpsert(): \PDOStatement
    {
        return $this->pdo->prepare(
            'INSERT INTO search_documents (
                 module, entity_type, entity_id,
                 permission_resource, permission_action, secondary_resource, secondary_action,
                 code, title, subtitle, status_badge, url_path,
                 normalized_code, normalized_title, normalized_body,
                 source_updated_at, indexed_at
             ) VALUES (
                 :module, :entity_type, :entity_id,
                 :perm_res, :perm_act, :sec_res, :sec_act,
                 :code, :title, :subtitle, :status_badge, :url_path,
                 :norm_code, :norm_title, :norm_body,
                 :source_updated_at, :indexed_at
             )
             ON DUPLICATE KEY UPDATE
                 module = VALUES(module),
                 permission_resource = VALUES(permission_resource),
                 permission_action = VALUES(permission_action),
                 secondary_resource = VALUES(secondary_resource),
                 secondary_action = VALUES(secondary_action),
                 code = VALUES(code),
                 title = VALUES(title),
                 subtitle = VALUES(subtitle),
                 status_badge = VALUES(status_badge),
                 url_path = VALUES(url_path),
                 normalized_code = VALUES(normalized_code),
                 normalized_title = VALUES(normalized_title),
                 normalized_body = VALUES(normalized_body),
                 source_updated_at = VALUES(source_updated_at),
                 indexed_at = VALUES(indexed_at)'
        );
    }

    /** @param array<string, mixed> $rec */
    private function executeUpsert(\PDOStatement $stmt, array $rec, string $stamp): void
    {
        $code = mb_substr(trim((string) $rec['code']), 0, 120, 'UTF-8');
        $title = mb_substr(trim((string) $rec['title']), 0, 255, 'UTF-8');
        $subtitle = mb_substr(trim((string) $rec['subtitle']), 0, 320, 'UTF-8');
        $statusBadge = mb_substr(trim((string) $rec['status_badge']), 0, 48, 'UTF-8');
        $urlPath = mb_substr(SearchCatalog::safeUrlPath((string) $rec['url_path']), 0, 255, 'UTF-8');

        $normCode = $this->normalizer->normalizeCode($code);
        $normTitle = mb_substr($this->normalizer->normalize($title), 0, 500, 'UTF-8');

        $bodyChunks = [];
        if ($code !== '') {
            $bodyChunks[] = $this->normalizer->normalize($code);
            $compact = $this->normalizer->compactCode($code);
            if ($compact !== '') {
                $bodyChunks[] = $compact;
            }
        }
        /** @var list<string> $extraCodes */
        $extraCodes = is_array($rec['extra_codes'] ?? null) ? $rec['extra_codes'] : [];
        foreach ($extraCodes as $ec) {
            $nc = $this->normalizer->normalizeCode($ec);
            $cc = $this->normalizer->compactCode($ec);
            if ($nc !== '') {
                $bodyChunks[] = $nc;
            }
            if ($cc !== '' && $cc !== $nc) {
                $bodyChunks[] = $cc;
            }
        }
        /** @var list<string> $bodyParts */
        $bodyParts = is_array($rec['body_parts'] ?? null) ? $rec['body_parts'] : [];
        foreach ($bodyParts as $part) {
            $np = $this->normalizer->normalize($part);
            if ($np !== '') {
                $bodyChunks[] = $np;
            }
        }
        $normBody = mb_substr(trim(implode(' ', $bodyChunks)), 0, 32000, 'UTF-8');

        $sourceUpdated = trim((string) ($rec['source_updated_at'] ?? ''));
        if ($sourceUpdated === '') {
            $sourceUpdated = $stamp;
        }

        $stmt->execute([
            'module' => (string) $rec['module'],
            'entity_type' => (string) $rec['entity_type'],
            'entity_id' => (int) $rec['entity_id'],
            'perm_res' => (string) $rec['permission_resource'],
            'perm_act' => (string) $rec['permission_action'],
            'sec_res' => $rec['secondary_resource'] !== null ? (string) $rec['secondary_resource'] : null,
            'sec_act' => $rec['secondary_action'] !== null ? (string) $rec['secondary_action'] : null,
            'code' => $code,
            'title' => $title,
            'subtitle' => $subtitle,
            'status_badge' => $statusBadge,
            'url_path' => $urlPath,
            'norm_code' => $normCode,
            'norm_title' => $normTitle,
            'norm_body' => $normBody,
            'source_updated_at' => $sourceUpdated,
            'indexed_at' => $stamp,
        ]);
    }
}
