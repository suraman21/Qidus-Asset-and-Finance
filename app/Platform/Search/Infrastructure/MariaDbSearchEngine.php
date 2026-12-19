<?php

declare(strict_types=1);

namespace App\Platform\Search\Infrastructure;

use App\Platform\Documents\Domain\DocumentCatalog;
use App\Platform\Search\Domain\SearchCatalog;
use App\Platform\Search\Domain\SearchEngineInterface;
use App\Platform\Search\Domain\SearchHit;
use App\Platform\Search\Domain\SearchQuery;
use App\Platform\Search\Domain\SearchResult;
use PDO;

/**
 * MariaDB-backed Amharic-normalized search engine (cPanel shared hosting safe).
 *
 * Uses normalized token matching (supports 1- and 2-character Ethiopic words such
 * as `ሰው`/`ሠው`, `ዕቃ`/`እቃ`, `IT`, `HP` without hitting InnoDB's default 3-char
 * `innodb_ft_min_token_size`), deterministic relevance scoring, distinct bound
 * parameters (safe with `PDO::ATTR_EMULATE_PREPARES => false`), and double-layer
 * server-side RBAC enforcement (SQL pre-filter + post-filter, incl. parent-entity
 * view checks on polymorphic documents per AC-19).
 */
final class MariaDbSearchEngine implements SearchEngineInterface
{
    public const string ENGINE_NAME = 'mariadb_normalized';

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function name(): string
    {
        return self::ENGINE_NAME;
    }

    public function search(SearchQuery $query, callable $allows): SearchResult
    {
        $authorizedTypes = SearchCatalog::authorizedTypes($allows);
        if ($authorizedTypes === [] || $query->isEmpty()) {
            return new SearchResult(
                query: $query,
                hits: [],
                total: 0,
                totalFiltered: 0,
                totalPages: 0,
                countsByType: [],
                countsByModule: [],
                authorizedTypes: $authorizedTypes,
                engineName: self::ENGINE_NAME,
            );
        }

        $pIdx = 0;
        $bind = static function (string $value, array &$params) use (&$pIdx): string {
            $name = ':sp' . (++$pIdx);
            $params[$name] = $value;
            return $name;
        };

        $baseParams = [];
        $authSql = $this->buildAuthClause($authorizedTypes, $allows, $bind, $baseParams);
        $matchSql = $this->buildMatchClause($query, $bind, $baseParams);

        // 1. Authorized facet counts across all permitted types/modules (never leaks denied rows).
        $countStmt = $this->pdo->prepare(
            "SELECT module, entity_type, COUNT(*) AS cnt
               FROM search_documents
              WHERE ({$authSql}) AND ({$matchSql})
              GROUP BY module, entity_type"
        );
        $countStmt->execute($baseParams);
        $countsByType = [];
        $countsByModule = [];
        $total = 0;
        foreach ($countStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $mod = (string) $row['module'];
            $etype = (string) $row['entity_type'];
            $cnt = (int) $row['cnt'];
            if ($cnt <= 0 || !SearchCatalog::isValidType($etype)) {
                continue;
            }
            $countsByType[$etype] = ($countsByType[$etype] ?? 0) + $cnt;
            $countsByModule[$mod] = ($countsByModule[$mod] ?? 0) + $cnt;
            $total += $cnt;
        }

        // 2. Apply optional module/entity_type filter (only if already authorized).
        $filterSql = '';
        $filterParams = [];
        $totalFiltered = $total;
        if ($query->entityType !== null && in_array($query->entityType, $authorizedTypes, true)) {
            $filterSql = ' AND entity_type = ' . $bind($query->entityType, $filterParams);
            $totalFiltered = $countsByType[$query->entityType] ?? 0;
        } elseif ($query->module !== null && in_array($query->module, SearchCatalog::authorizedModules($authorizedTypes), true)) {
            $filterSql = ' AND module = ' . $bind($query->module, $filterParams);
            $totalFiltered = $countsByModule[$query->module] ?? 0;
        }

        if ($totalFiltered === 0) {
            return new SearchResult(
                query: $query,
                hits: [],
                total: $total,
                totalFiltered: 0,
                totalPages: 0,
                countsByType: $countsByType,
                countsByModule: $countsByModule,
                authorizedTypes: $authorizedTypes,
                engineName: self::ENGINE_NAME,
            );
        }

        $perPage = max(1, min(50, $query->perPage));
        $totalPages = (int) ceil($totalFiltered / $perPage);
        $page = max(1, min($totalPages, $query->page));
        $offset = ($page - 1) * $perPage;

        $scoreParams = [];
        $scoreParts = ['0'];
        if ($query->normalizedCode !== '') {
            $scoreParts[] = 'CASE WHEN normalized_code = ' . $bind($query->normalizedCode, $scoreParams) . ' THEN 1000 ELSE 0 END';
            $scoreParts[] = 'CASE WHEN normalized_code LIKE ' . $bind(self::escapeLike($query->normalizedCode) . '%', $scoreParams) . " ESCAPE '|' THEN 450 ELSE 0 END";
        }
        if ($query->normalizedQuery !== '') {
            $scoreParts[] = 'CASE WHEN normalized_title = ' . $bind($query->normalizedQuery, $scoreParams) . ' THEN 700 ELSE 0 END';
            $scoreParts[] = 'CASE WHEN normalized_title LIKE ' . $bind(self::escapeLike($query->normalizedQuery) . '%', $scoreParams) . " ESCAPE '|' THEN 350 ELSE 0 END";
            $scoreParts[] = 'CASE WHEN normalized_title LIKE ' . $bind('%' . self::escapeLike($query->normalizedQuery) . '%', $scoreParams) . " ESCAPE '|' THEN 220 ELSE 0 END";
            $scoreParts[] = 'CASE WHEN normalized_body LIKE ' . $bind('%' . self::escapeLike($query->normalizedQuery) . '%', $scoreParams) . " ESCAPE '|' THEN 100 ELSE 0 END";
        }
        foreach ($query->tokens as $tok) {
            $likeTok = '%' . self::escapeLike($tok) . '%';
            $scoreParts[] = 'CASE WHEN normalized_title LIKE ' . $bind($likeTok, $scoreParams) . " ESCAPE '|' THEN 60 ELSE 0 END";
        }
        if ($query->strippedQrType !== null && SearchCatalog::isValidType($query->strippedQrType)) {
            $scoreParts[] = 'CASE WHEN entity_type = ' . $bind($query->strippedQrType, $scoreParams) . ' THEN 150 ELSE 0 END';
        }
        $scoreExpr = '(' . implode(' + ', $scoreParts) . ')';

        $dataSql = "SELECT entity_type, entity_id, module, permission_resource, permission_action,
                           secondary_resource, secondary_action, code, title, subtitle,
                           status_badge, url_path, source_updated_at, {$scoreExpr} AS score
                      FROM search_documents
                     WHERE ({$authSql}) AND ({$matchSql}){$filterSql}
                     ORDER BY score DESC, source_updated_at DESC, id DESC
                     LIMIT :slim OFFSET :soff";

        $stmt = $this->pdo->prepare($dataSql);
        foreach ($scoreParams as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_STR);
        }
        foreach ($baseParams as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_STR);
        }
        foreach ($filterParams as $k => $v) {
            $stmt->bindValue($k, $v, PDO::PARAM_STR);
        }
        $stmt->bindValue(':slim', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':soff', $offset, PDO::PARAM_INT);
        $stmt->execute();

        // 3. Defense-in-depth post-filter: every returned hit MUST pass `$allows` directly.
        $hits = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $permRes = (string) $row['permission_resource'];
            $permAct = (string) $row['permission_action'];
            if (!$allows($permRes, $permAct)) {
                continue;
            }
            $secRes = $row['secondary_resource'] !== null ? (string) $row['secondary_resource'] : null;
            $secAct = $row['secondary_action'] !== null ? (string) $row['secondary_action'] : null;
            if ($secRes !== null && !$allows($secRes, $secAct ?? 'view')) {
                continue;
            }
            $hits[] = new SearchHit(
                entityType: (string) $row['entity_type'],
                entityId: (int) $row['entity_id'],
                module: (string) $row['module'],
                permissionResource: $permRes,
                permissionAction: $permAct,
                secondaryResource: $secRes,
                secondaryAction: $secAct,
                code: (string) $row['code'],
                title: (string) $row['title'],
                subtitle: (string) $row['subtitle'],
                statusBadge: (string) $row['status_badge'],
                urlPath: SearchCatalog::safeUrlPath((string) $row['url_path']),
                sourceUpdatedAt: (string) $row['source_updated_at'],
                score: (int) $row['score'],
            );
        }

        return new SearchResult(
            query: $query,
            hits: $hits,
            total: $total,
            totalFiltered: $totalFiltered,
            totalPages: $totalPages,
            countsByType: $countsByType,
            countsByModule: $countsByModule,
            authorizedTypes: $authorizedTypes,
            engineName: self::ENGINE_NAME,
        );
    }

    /**
     * @param list<string> $authorizedTypes
     * @param callable(string, string): bool $allows
     * @param callable(string, array<string, string>&): string $bind
     * @param array<string, string> $params
     */
    private function buildAuthClause(array $authorizedTypes, callable $allows, callable $bind, array &$params): string
    {
        $branches = [];
        foreach ($authorizedTypes as $type) {
            $meta = SearchCatalog::TYPES[$type];
            $typeExpr = 'entity_type = ' . $bind($type, $params)
                . ' AND permission_resource = ' . $bind($meta['resource'], $params)
                . ' AND permission_action = ' . $bind($meta['action'], $params);

            if ($type === SearchCatalog::TYPE_DOCUMENT) {
                $secClauses = ['secondary_resource IS NULL'];
                $seenSec = [];
                foreach (DocumentCatalog::ENTITY_TYPES as $docMeta) {
                    $rule = $docMeta['view'] ?? null;
                    if (!is_array($rule)) {
                        continue;
                    }
                    $key = $rule[0] . '|' . $rule[1];
                    if (isset($seenSec[$key])) {
                        continue;
                    }
                    $seenSec[$key] = true;
                    if ($allows($rule[0], $rule[1])) {
                        $secClauses[] = '(secondary_resource = ' . $bind($rule[0], $params)
                            . ' AND secondary_action = ' . $bind($rule[1], $params) . ')';
                    }
                }
                $branches[] = '(' . $typeExpr . ' AND (' . implode(' OR ', $secClauses) . '))';
            } else {
                $branches[] = '(' . $typeExpr . ' AND secondary_resource IS NULL)';
            }
        }
        return $branches !== [] ? implode(' OR ', $branches) : '1 = 0';
    }

    /**
     * @param callable(string, array<string, string>&): string $bind
     * @param array<string, string> $params
     */
    private function buildMatchClause(SearchQuery $query, callable $bind, array &$params): string
    {
        $alternatives = [];

        // Keep hyphenated/slashed/dotted single-token identifiers (e.g. PO-000001, SKU-A4-01, BLD-A)
        // intact so `PO-000001` never false-matches unrelated rows containing "temporarily" + "AST-000001".
        $isIdentifier = $query->effectiveQuery !== ''
            && preg_match('/\A[\p{L}\p{N}]+(?:[-_\/.][\p{L}\p{N}]+)+\z/u', $query->effectiveQuery) === 1;

        if ($isIdentifier) {
            if ($query->normalizedCode !== '') {
                $likeCode = '%' . self::escapeLike($query->normalizedCode) . '%';
                $alternatives[] = 'normalized_code LIKE ' . $bind($likeCode, $params) . " ESCAPE '|'";
                $alternatives[] = 'normalized_body LIKE ' . $bind($likeCode, $params) . " ESCAPE '|'";
            }
            if ($query->compactCode !== '' && $query->compactCode !== $query->normalizedCode) {
                $likeCompact = '%' . self::escapeLike($query->compactCode) . '%';
                $alternatives[] = 'normalized_body LIKE ' . $bind($likeCompact, $params) . " ESCAPE '|'";
            }
            if ($query->normalizedQuery !== '' && $query->normalizedQuery !== $query->normalizedCode) {
                $likePhrase = '%' . self::escapeLike($query->normalizedQuery) . '%';
                $alternatives[] = 'normalized_title LIKE ' . $bind($likePhrase, $params) . " ESCAPE '|'";
                $alternatives[] = 'normalized_body LIKE ' . $bind($likePhrase, $params) . " ESCAPE '|'";
            }
            return $alternatives !== [] ? implode(' OR ', $alternatives) : '1 = 0';
        }

        $tokenAnd = [];
        foreach ($query->tokens as $tok) {
            $like = '%' . self::escapeLike($tok) . '%';
            $tokenAnd[] = '('
                . 'normalized_code LIKE ' . $bind($like, $params) . " ESCAPE '|'"
                . ' OR normalized_title LIKE ' . $bind($like, $params) . " ESCAPE '|'"
                . ' OR normalized_body LIKE ' . $bind($like, $params) . " ESCAPE '|'"
                . ')';
        }
        if ($tokenAnd !== []) {
            $alternatives[] = '(' . implode(' AND ', $tokenAnd) . ')';
        }
        if ($query->normalizedCode !== '') {
            $alternatives[] = 'normalized_code LIKE ' . $bind('%' . self::escapeLike($query->normalizedCode) . '%', $params) . " ESCAPE '|'";
        }
        return $alternatives !== [] ? implode(' OR ', $alternatives) : '1 = 0';
    }

    private static function escapeLike(string $value): string
    {
        return str_replace(['|', '%', '_'], ['||', '|%', '|_'], $value);
    }
}
