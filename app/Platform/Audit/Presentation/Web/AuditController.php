<?php

declare(strict_types=1);

namespace App\Platform\Audit\Presentation\Web;

use App\Core\Security\AccessDeniedException;
use App\Modules\Assets\Presentation\Web\AssetWorkspaceContext;
use App\Platform\Audit\BusinessAuditWriter;
use App\Platform\Audit\Domain\AuditCatalog;
use App\Platform\Audit\Domain\AuditDiff;
use App\Platform\Audit\Infrastructure\AuditReadRepository;
use App\Platform\Audit\SecurityAuditWriter;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\Export\CsvExporter;
use App\Platform\I18n\Translator;
use App\Platform\Money\EtbMoney;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Exception\HttpNotFoundException;
use Throwable;

/**
 * Activity & Audit viewer controller (`/asset/audit`, PRD §5.6, §12.2–§12.3).
 *
 * Exposes the append-only business audit trail (`business_audit_events`) with
 * redacted server-rendered before/after diff inspection, the user-facing asset
 * lifecycle timeline (`asset_events`), and formula-safe CSV export.
 * Strictly isolated from `security_audit_events`, technical logs, and `super_admin`.
 */
final class AuditController
{
    public function __construct(
        private readonly AssetWorkspaceContext $ctx,
        private readonly AuditReadRepository $repository,
        private readonly BusinessAuditWriter $businessAudit,
        private readonly SecurityAuditWriter $securityAudit,
    ) {
    }

    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->ctx->requireAccess('assets:audit', 'view');
        $allows = fn (string $res, string $act): bool => $this->ctx->allows($actor['id'], $res, $act);
        $allowedModules = AuditCatalog::allowedModules($allows);
        $canViewActivity = AuditCatalog::canViewActivity($allows);

        $q = $request->getQueryParams();
        $tab = ($q['tab'] ?? '') === AuditCatalog::TAB_ACTIVITY ? AuditCatalog::TAB_ACTIVITY : AuditCatalog::TAB_AUDIT;
        if ($tab === AuditCatalog::TAB_ACTIVITY && !$canViewActivity) {
            throw new AccessDeniedException('You do not have permission to view the asset activity timeline.');
        }

        $dateRange = AuditCatalog::parseEcDateRange(
            is_string($q['from_ec'] ?? null) ? $q['from_ec'] : null,
            is_string($q['to_ec'] ?? null) ? $q['to_ec'] : null,
        );
        $errors = $dateRange['errors'];
        $search = is_string($q['q'] ?? null) ? trim($q['q']) : '';
        $page = max(1, (int) ($q['page'] ?? 1));

        $summary = $this->repository->summary($allowedModules, $canViewActivity);

        $filters = [
            'q' => $search,
            'from_ec' => $dateRange['from_ec'],
            'to_ec' => $dateRange['to_ec'],
            'module' => '',
            'entity_type' => '',
            'operation' => '',
            'outcome' => '',
            'source' => '',
            'actor' => is_string($q['actor'] ?? null) ? trim($q['actor']) : '',
            'has_diff' => ($q['has_diff'] ?? '') === '1',
            'event_type' => '',
        ];

        $inspectEntry = null;
        $inspectDiff = [];
        $inspectBefore = null;
        $inspectAfter = null;
        $filterOptions = ['operations' => [], 'actors' => []];

        if ($tab === AuditCatalog::TAB_AUDIT) {
            $mod = is_string($q['module'] ?? null) ? trim($q['module']) : '';
            if ($mod !== '' && in_array($mod, $allowedModules, true)) {
                $filters['module'] = $mod;
            }
            $et = is_string($q['entity_type'] ?? null) ? trim($q['entity_type']) : '';
            if ($et !== '' && AuditCatalog::isValidEntityType($et)) {
                $filters['entity_type'] = $et;
            }
            $op = is_string($q['operation'] ?? null) ? trim($q['operation']) : '';
            if ($op !== '' && strlen($op) <= 64) {
                $filters['operation'] = $op;
            }
            $oc = is_string($q['outcome'] ?? null) ? trim($q['outcome']) : '';
            if ($oc !== '' && AuditCatalog::isValidOutcome($oc)) {
                $filters['outcome'] = $oc;
            }
            $src = is_string($q['source'] ?? null) ? trim($q['source']) : '';
            if ($src !== '' && AuditCatalog::isValidSource($src)) {
                $filters['source'] = $src;
            }

            $filterOptions = $this->repository->listAuditFilterOptions($allowedModules);
            $result = $errors === []
                ? $this->repository->searchAudit($allowedModules, [
                    ...$filters,
                    'from_utc' => $dateRange['from_utc'],
                    'to_utc' => $dateRange['to_utc'],
                ], $page, AuditReadRepository::DEFAULT_PER_PAGE)
                : ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => AuditReadRepository::DEFAULT_PER_PAGE, 'total_pages' => 1];

            $items = [];
            foreach ($result['items'] as $row) {
                $row['has_payload'] = AuditDiff::hasPayload(
                    is_string($row['before_json'] ?? null) ? $row['before_json'] : null,
                    is_string($row['after_json'] ?? null) ? $row['after_json'] : null,
                );
                $row['entity_url'] = AuditCatalog::entityUrl(
                    (string) $row['entity_type'],
                    $row['entity_id'] !== null ? (int) $row['entity_id'] : null,
                    $allows,
                );
                $items[] = $row;
            }
            $result['items'] = $items;

            $inspectId = (int) ($q['inspect'] ?? 0);
            if ($inspectId > 0) {
                $found = $this->repository->findAuditById($inspectId, $allowedModules);
                if ($found === null) {
                    throw new HttpNotFoundException($request);
                }
                $found['entity_url'] = AuditCatalog::entityUrl(
                    (string) $found['entity_type'],
                    $found['entity_id'] !== null ? (int) $found['entity_id'] : null,
                    $allows,
                );
                $bJson = is_string($found['before_json'] ?? null) ? $found['before_json'] : null;
                $aJson = is_string($found['after_json'] ?? null) ? $found['after_json'] : null;
                $inspectEntry = $found;
                $inspectDiff = AuditDiff::computeFromJson($bJson, $aJson);
                $inspectBefore = AuditDiff::formatPayload($bJson);
                $inspectAfter = AuditDiff::formatPayload($aJson);
            }
        } else {
            $evt = is_string($q['event_type'] ?? null) ? trim($q['event_type']) : '';
            if ($evt !== '' && AuditCatalog::isValidActivityEventType($evt)) {
                $filters['event_type'] = $evt;
            }
            $filterOptions['actors'] = $this->repository->listActivityActors();
            $result = $errors === []
                ? $this->repository->searchActivity([
                    ...$filters,
                    'from_utc' => $dateRange['from_utc'],
                    'to_utc' => $dateRange['to_utc'],
                ], $page, AuditReadRepository::DEFAULT_PER_PAGE)
                : ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => AuditReadRepository::DEFAULT_PER_PAGE, 'total_pages' => 1];
        }

        return $this->ctx->renderView(
            response: $response,
            viewFile: 'audit/index.php',
            actorDisplay: $actor['display_name'],
            activeNav: 'audit',
            pageTitle: Translator::text('audit.page_title'),
            pageDescription: Translator::text('audit.page_desc'),
            breadcrumbs: [
                ['label' => Translator::text('common.brand_name'), 'href' => '/asset/dashboard'],
                ['label' => Translator::text('assets.nav_activity_audit'), 'href' => null],
            ],
            vars: [
                'tab' => $tab,
                'summary' => $summary,
                'result' => $result,
                'filters' => $filters,
                'errors' => $errors,
                'allowedModules' => $allowedModules,
                'canViewActivity' => $canViewActivity,
                'filterOptions' => $filterOptions,
                'inspectEntry' => $inspectEntry,
                'inspectDiff' => $inspectDiff,
                'inspectBefore' => $inspectBefore,
                'inspectAfter' => $inspectAfter,
                'exportLimit' => AuditReadRepository::EXPORT_MAX_ROWS,
            ],
            includeDatepickerJs: true,
        );
    }

    public function export(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->ctx->requireAccess('assets:audit', 'view');
        $allows = fn (string $res, string $act): bool => $this->ctx->allows($actor['id'], $res, $act);
        $allowedModules = AuditCatalog::allowedModules($allows);
        $canViewActivity = AuditCatalog::canViewActivity($allows);

        $q = $request->getQueryParams();
        $tab = ($q['tab'] ?? '') === AuditCatalog::TAB_ACTIVITY ? AuditCatalog::TAB_ACTIVITY : AuditCatalog::TAB_AUDIT;
        if ($tab === AuditCatalog::TAB_ACTIVITY && !$canViewActivity) {
            throw new AccessDeniedException('You do not have permission to export the asset activity timeline.');
        }

        $dateRange = AuditCatalog::parseEcDateRange(
            is_string($q['from_ec'] ?? null) ? $q['from_ec'] : null,
            is_string($q['to_ec'] ?? null) ? $q['to_ec'] : null,
        );
        if ($dateRange['errors'] !== []) {
            $firstErr = (string) reset($dateRange['errors']);
            $this->ctx->flash('danger', $firstErr);
            return $this->ctx->redirect($response, '/asset/audit' . ($tab === AuditCatalog::TAB_ACTIVITY ? '?tab=activity' : ''));
        }

        $todayEc = EthiopianCalendar::today();
        $stamp = sprintf('%04d-%02d-%02d-ec', $todayEc->year, $todayEc->month, $todayEc->day);
        $search = is_string($q['q'] ?? null) ? trim($q['q']) : '';
        $actorFilter = is_string($q['actor'] ?? null) ? trim($q['actor']) : '';

        if ($tab === AuditCatalog::TAB_AUDIT) {
            $mod = is_string($q['module'] ?? null) ? trim($q['module']) : '';
            $et = is_string($q['entity_type'] ?? null) ? trim($q['entity_type']) : '';
            $op = is_string($q['operation'] ?? null) ? trim($q['operation']) : '';
            $oc = is_string($q['outcome'] ?? null) ? trim($q['outcome']) : '';
            $src = is_string($q['source'] ?? null) ? trim($q['source']) : '';
            $hasDiff = ($q['has_diff'] ?? '') === '1';

            $exported = $this->repository->exportAuditRows($allowedModules, [
                'q' => $search,
                'module' => ($mod !== '' && in_array($mod, $allowedModules, true)) ? $mod : '',
                'entity_type' => AuditCatalog::isValidEntityType($et) ? $et : '',
                'operation' => strlen($op) <= 64 ? $op : '',
                'outcome' => AuditCatalog::isValidOutcome($oc) ? $oc : '',
                'source' => AuditCatalog::isValidSource($src) ? $src : '',
                'actor' => $actorFilter,
                'has_diff' => $hasDiff,
                'from_utc' => $dateRange['from_utc'],
                'to_utc' => $dateRange['to_utc'],
            ]);

            $headers = [
                'ID',
                Translator::text('audit.col_timestamp'),
                Translator::text('audit.col_module'),
                Translator::text('audit.col_actor'),
                Translator::text('audit.col_operation'),
                Translator::text('audit.col_entity_type'),
                Translator::text('audit.col_entity_code'),
                Translator::text('audit.col_summary'),
                Translator::text('audit.col_outcome'),
                Translator::text('audit.col_source'),
                Translator::text('audit.col_changes'),
            ];

            $csvRows = [];
            foreach ($exported['rows'] as $row) {
                $csvRows[] = [
                    (int) $row['id'],
                    EthiopianCalendar::formatUtcTimestamp((string) $row['occurred_at'], true),
                    (string) $row['module'],
                    (string) $row['actor_name'],
                    (string) $row['operation'],
                    (string) $row['entity_type'],
                    (string) ($row['entity_code'] ?? ''),
                    (string) $row['summary'],
                    (string) $row['outcome'],
                    (string) $row['source'],
                    AuditDiff::summarizeForCsv(
                        is_string($row['before_json'] ?? null) ? $row['before_json'] : null,
                        is_string($row['after_json'] ?? null) ? $row['after_json'] : null,
                    ),
                ];
            }
            $filename = "qidus-audit-trail-{$stamp}.csv";
            $auditMeta = [
                'tab' => $tab,
                'row_count' => count($csvRows),
                'truncated' => $exported['truncated'],
                'module_filter' => $mod !== '' ? $mod : null,
                'outcome_filter' => $oc !== '' ? $oc : null,
                'from_ec' => $dateRange['from_ec'] !== '' ? $dateRange['from_ec'] : null,
                'to_ec' => $dateRange['to_ec'] !== '' ? $dateRange['to_ec'] : null,
            ];
        } else {
            $evt = is_string($q['event_type'] ?? null) ? trim($q['event_type']) : '';
            $exported = $this->repository->exportActivityRows([
                'q' => $search,
                'event_type' => AuditCatalog::isValidActivityEventType($evt) ? $evt : '',
                'actor' => $actorFilter,
                'from_utc' => $dateRange['from_utc'],
                'to_utc' => $dateRange['to_utc'],
            ]);

            $headers = [
                'ID',
                Translator::text('audit.col_timestamp'),
                Translator::text('audit.col_event_type'),
                Translator::text('audit.col_asset'),
                Translator::text('audit.col_title'),
                Translator::text('audit.col_ref'),
                Translator::text('audit.col_actor'),
                Translator::text('audit.col_amount'),
            ];

            $csvRows = [];
            foreach ($exported['rows'] as $row) {
                $csvRows[] = [
                    (int) $row['id'],
                    EthiopianCalendar::formatUtcTimestamp((string) $row['occurred_at'], true),
                    (string) $row['event_type'],
                    (string) ($row['asset_number'] ?? ''),
                    (string) $row['title'],
                    (string) ($row['reference_code'] ?? ''),
                    (string) ($row['actor_name'] ?? ''),
                    $row['amount_cents'] !== null ? EtbMoney::ofMinor((int) $row['amount_cents'])->formatInput() : '',
                ];
            }
            $filename = "qidus-asset-activity-{$stamp}.csv";
            $auditMeta = [
                'tab' => $tab,
                'row_count' => count($csvRows),
                'truncated' => $exported['truncated'],
                'event_type_filter' => $evt !== '' ? $evt : null,
                'from_ec' => $dateRange['from_ec'] !== '' ? $dateRange['from_ec'] : null,
                'to_ec' => $dateRange['to_ec'] !== '' ? $dateRange['to_ec'] : null,
            ];
        }

        $csv = CsvExporter::encode($headers, $csvRows, true);

        // Log the export itself in both business and security audit trails (PRD §12.3, §14).
        try {
            $this->businessAudit->record(
                'assets',
                $actor['id'],
                $actor['display_name'],
                'audit.exported',
                'audit_log',
                null,
                strtoupper($tab),
                sprintf('Exported %d %s row(s) to CSV.', count($csvRows), $tab === AuditCatalog::TAB_ACTIVITY ? 'activity timeline' : 'audit trail'),
                null,
                $auditMeta,
            );
            $requestId = bin2hex(random_bytes(16));
            $ip = is_string($_SERVER['REMOTE_ADDR'] ?? null) ? $_SERVER['REMOTE_ADDR'] : null;
            $this->securityAudit->record(
                $actor['id'],
                'assets.audit.exported',
                'audit_log',
                $tab,
                'success',
                $requestId,
                $ip,
                ['row_count' => count($csvRows), 'truncated' => $exported['truncated']],
            );
        } catch (Throwable) {
            // Do not block an authorized CSV download on transient audit-log error.
        }

        $response->getBody()->write($csv);
        $out = $response
            ->withHeader('Content-Type', 'text/csv; charset=utf-8')
            ->withHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('Cache-Control', 'no-store, private');
        if ($exported['truncated']) {
            $out = $out->withHeader('X-Qidus-Export-Truncated', '1');
        }
        return $out;
    }
}
