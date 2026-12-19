<?php

declare(strict_types=1);

namespace App\Platform\Reports\Presentation\Web;

use App\Core\Security\AccessDeniedException;
use App\Modules\Assets\Presentation\Web\AssetWorkspaceContext;
use App\Platform\Audit\BusinessAuditWriter;
use App\Platform\Audit\SecurityAuditWriter;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\Export\CsvExporter;
use App\Platform\I18n\Translator;
use App\Platform\Pdf\Domain\PdfRendererInterface;
use App\Platform\Reports\Application\RunAssetReportUseCase;
use App\Platform\Reports\Domain\ReportCatalog;
use App\Platform\Reports\Infrastructure\AssetReportRepository;
use App\Platform\Settings\Domain\SettingsSnapshot;
use App\Platform\Settings\Infrastructure\PlatformSettingsRepository;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Exception\HttpNotFoundException;
use Throwable;

/**
 * Asset Department Reports & Exports controller (`/asset/reports`, PRD §14).
 *
 * Enforces per-report Casbin permissions (never exposes reports from unauthorized
 * modules or to Super Administrators), renders strict-CSP hub/preview/print views
 * (CSP_DATEPICKER only when a report uses Ethiopian date filters), and logs every
 * CSV, PDF, and print-view generation to both business and security audit trails.
 */
final class ReportController
{
    public function __construct(
        private readonly AssetWorkspaceContext $ctx,
        private readonly AssetReportRepository $repository,
        private readonly RunAssetReportUseCase $useCase,
        private readonly BusinessAuditWriter $businessAudit,
        private readonly SecurityAuditWriter $securityAudit,
        private readonly ?PlatformSettingsRepository $settings = null,
        private readonly ?PdfRendererInterface $pdfRenderer = null,
    ) {
    }

    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->ctx->requireBusinessUser();
        $allows = fn (string $res, string $act): bool => $this->ctx->allows($actor['id'], $res, $act);
        $counts = ReportCatalog::groupCounts($allows);
        if ($counts['all'] === 0) {
            throw new AccessDeniedException('You do not have permission to view department reports.');
        }

        $q = $request->getQueryParams();
        $groupRaw = is_string($q['group'] ?? null) ? trim($q['group']) : '';
        $group = ($groupRaw !== '' && ReportCatalog::isValidGroup($groupRaw) && ($counts[$groupRaw] ?? 0) > 0) ? $groupRaw : null;
        $reports = ReportCatalog::availableReports($allows, $group);
        $exportableCount = 0;
        foreach ($reports as $rep) {
            if (!empty($rep['can_export'])) {
                $exportableCount++;
            }
        }

        return $this->ctx->renderView(
            response: $response,
            viewFile: 'reports/index.php',
            actorDisplay: $actor['display_name'],
            activeNav: $group === ReportCatalog::GROUP_ASSETS ? 'asset_reports' : 'reports',
            pageTitle: Translator::text('reports.hub_title'),
            pageDescription: Translator::text('reports.hub_desc'),
            breadcrumbs: [
                ['label' => Translator::text('common.brand_name'), 'href' => $this->ctx->allows($actor['id'], 'assets:dashboard', 'view') ? '/asset/dashboard' : null],
                ['label' => Translator::text('assets.nav_reports'), 'href' => null],
            ],
            vars: [
                'group' => $group,
                'counts' => $counts,
                'reports' => $reports,
                'exportableCount' => $exportableCount,
                'exportLimit' => AssetReportRepository::EXPORT_MAX_ROWS,
                'printLimit' => AssetReportRepository::PRINT_MAX_ROWS,
            ],
            includeDatepickerJs: false,
        );
    }

    /** @param array<string, string> $args */
    public function show(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        [$actor, $def, $canExport, $caps] = $this->authorizeReport($request, $args, false);
        $q = $request->getQueryParams();
        $page = max(1, (int) ($q['page'] ?? 1));
        $options = $this->repository->listFilterOptions($def['filters']);
        $parsed = $this->useCase->parseFilters($def, $q);

        $result = $this->useCase->run(
            def: $def,
            filters: $parsed['filters'],
            errors: $parsed['errors'],
            options: $options,
            page: $page,
            perPage: AssetReportRepository::DEFAULT_PER_PAGE,
            exportLimit: null,
            includeCsv: false,
            caps: $caps,
        );

        $generatedEc = EthiopianCalendar::formatUtcTimestamp(gmdate('Y-m-d H:i:s'), true);
        $title = Translator::text((string) $def['title_key']);

        return $this->ctx->renderView(
            response: $response,
            viewFile: 'reports/show.php',
            actorDisplay: $actor['display_name'],
            activeNav: $def['group'] === ReportCatalog::GROUP_ASSETS ? 'asset_reports' : 'reports',
            pageTitle: $title,
            pageDescription: Translator::text((string) $def['desc_key']),
            breadcrumbs: [
                ['label' => Translator::text('common.brand_name'), 'href' => $this->ctx->allows($actor['id'], 'assets:dashboard', 'view') ? '/asset/dashboard' : null],
                ['label' => Translator::text('assets.nav_reports'), 'href' => '/asset/reports'],
                ['label' => $title, 'href' => null],
            ],
            vars: [
                'def' => $def,
                'filters' => $parsed['filters'],
                'options' => $options,
                'result' => $result,
                'canExport' => $canExport,
                'generatedEc' => $generatedEc,
                'actorDisplay' => $actor['display_name'],
                'exportLimit' => AssetReportRepository::EXPORT_MAX_ROWS,
                'printLimit' => AssetReportRepository::PRINT_MAX_ROWS,
                'queryParams' => self::cleanQueryForLinks($def, $parsed['filters']),
                'orgIdentity' => ($this->settings !== null ? $this->settings->load() : SettingsSnapshot::defaults())->organizationIdentity(),
            ],
            includeDatepickerJs: (bool) $def['supports_date_range'],
        );
    }

    /** @param array<string, string> $args */
    public function printView(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        [$actor, $def, $canExport, $caps] = $this->authorizeReport($request, $args, false);
        $q = $request->getQueryParams();
        $options = $this->repository->listFilterOptions($def['filters']);
        $parsed = $this->useCase->parseFilters($def, $q);

        $slug = (string) $def['slug'];
        if ($parsed['errors'] !== []) {
            $first = (string) reset($parsed['errors']);
            $this->ctx->flash('danger', $first);
            return $this->ctx->redirect($response, '/asset/reports/' . $slug);
        }

        $result = $this->useCase->run(
            def: $def,
            filters: $parsed['filters'],
            errors: [],
            options: $options,
            page: 1,
            perPage: AssetReportRepository::PRINT_MAX_ROWS,
            exportLimit: AssetReportRepository::PRINT_MAX_ROWS,
            includeCsv: false,
            caps: $caps,
        );

        $this->logExport($actor, $def, 'print', $parsed['filters'], count($result->rows), $result->truncated);

        $generatedEc = EthiopianCalendar::formatUtcTimestamp(gmdate('Y-m-d H:i:s'), true);
        $title = Translator::text((string) $def['title_key']);

        return $this->ctx->renderView(
            response: $response,
            viewFile: 'reports/print.php',
            actorDisplay: $actor['display_name'],
            activeNav: 'reports',
            pageTitle: $title,
            pageDescription: Translator::text((string) $def['desc_key']),
            breadcrumbs: [],
            vars: [
                'def' => $def,
                'filters' => $parsed['filters'],
                'result' => $result,
                'canExport' => $canExport,
                'generatedEc' => $generatedEc,
                'actorDisplay' => $actor['display_name'],
                'printLimit' => AssetReportRepository::PRINT_MAX_ROWS,
                'queryParams' => self::cleanQueryForLinks($def, $parsed['filters']),
                'orgIdentity' => ($this->settings !== null ? $this->settings->load() : SettingsSnapshot::defaults())->organizationIdentity(),
            ],
            status: 200,
            useShell: false,
            includeDatepickerJs: false,
        );
    }

    /** @param array<string, string> $args */
    public function pdf(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        [$actor, $def, , $caps] = $this->authorizeReport($request, $args, true);
        if ($this->pdfRenderer === null) {
            throw new \RuntimeException('PDF rendering is not configured.');
        }
        $query = $request->getQueryParams();
        $options = $this->repository->listFilterOptions($def['filters']);
        $parsed = $this->useCase->parseFilters($def, $query);
        $slug = (string)$def['slug'];
        if ($parsed['errors'] !== []) {
            $this->ctx->flash('danger', (string)reset($parsed['errors']));
            return $this->ctx->redirect($response, '/asset/reports/' . $slug);
        }
        $result = $this->useCase->run(
            def: $def,
            filters: $parsed['filters'],
            errors: [],
            options: $options,
            page: 1,
            perPage: AssetReportRepository::PRINT_MAX_ROWS,
            exportLimit: AssetReportRepository::PRINT_MAX_ROWS,
            includeCsv: false,
            caps: $caps,
        );
        $this->logExport($actor, $def, 'pdf', $parsed['filters'], count($result->rows), $result->truncated);
        $generatedEc = EthiopianCalendar::formatUtcTimestamp(gmdate('Y-m-d H:i:s'), true);
        $orgIdentity = ($this->settings !== null ? $this->settings->load() : SettingsSnapshot::defaults())->organizationIdentity();
        $printLimit = AssetReportRepository::PRINT_MAX_ROWS;
        $view = dirname(__DIR__, 5) . '/resources/views/reports/pdf.php';
        ob_start();
        try {
            require $view;
            $html = (string)ob_get_clean();
        } catch (Throwable $error) {
            ob_end_clean();
            throw $error;
        }
        $bytes = $this->pdfRenderer->render($html);
        $todayEc = EthiopianCalendar::today();
        $stamp = sprintf('%04d-%02d-%02d-ec', $todayEc->year, $todayEc->month, $todayEc->day);
        $response->getBody()->write($bytes);
        return $response
            ->withHeader('Content-Type', 'application/pdf')
            ->withHeader('Content-Disposition', 'attachment; filename="qidus-' . $slug . '-' . $stamp . '.pdf"')
            ->withHeader('Content-Length', (string)strlen($bytes))
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('Cache-Control', 'no-store, private');
    }

    /** @param array<string, string> $args */
    public function export(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        [$actor, $def, , $caps] = $this->authorizeReport($request, $args, true);
        $q = $request->getQueryParams();
        $options = $this->repository->listFilterOptions($def['filters']);
        $parsed = $this->useCase->parseFilters($def, $q);

        $slug = (string) $def['slug'];
        if ($parsed['errors'] !== []) {
            $first = (string) reset($parsed['errors']);
            $this->ctx->flash('danger', $first);
            return $this->ctx->redirect($response, '/asset/reports/' . $slug);
        }

        $result = $this->useCase->run(
            def: $def,
            filters: $parsed['filters'],
            errors: [],
            options: $options,
            page: 1,
            perPage: AssetReportRepository::EXPORT_MAX_ROWS,
            exportLimit: AssetReportRepository::EXPORT_MAX_ROWS,
            includeCsv: true,
            caps: $caps,
        );

        $headers = [];
        foreach ($result->columns as $col) {
            $headers[] = Translator::text($col['label_key']);
        }
        $csv = CsvExporter::encode($headers, $result->csvRows, true);

        $this->logExport($actor, $def, 'csv', $parsed['filters'], count($result->csvRows), $result->truncated);

        $todayEc = EthiopianCalendar::today();
        $stamp = sprintf('%04d-%02d-%02d-ec', $todayEc->year, $todayEc->month, $todayEc->day);
        $filename = "qidus-{$slug}-{$stamp}.csv";

        $response->getBody()->write($csv);
        $out = $response
            ->withHeader('Content-Type', 'text/csv; charset=utf-8')
            ->withHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('Cache-Control', 'no-store, private');
        if ($result->truncated) {
            $out = $out->withHeader('X-Qidus-Export-Truncated', '1');
        }
        return $out;
    }

    /**
     * @param array<string, string> $args
     * @return array{0:array{id:int, display_name:string}, 1:array<string, mixed>, 2:bool, 3:array{can_view_assets:bool, can_view_inventory:bool}}
     */
    private function authorizeReport(ServerRequestInterface $request, array $args, bool $requireExport): array
    {
        $actor = $this->ctx->requireBusinessUser();
        $allows = fn (string $res, string $act): bool => $this->ctx->allows($actor['id'], $res, $act);
        if (!ReportCatalog::canAccessAny($allows)) {
            throw new AccessDeniedException('You do not have permission to view department reports.');
        }
        $slug = (string) ($args['slug'] ?? '');
        $def = ReportCatalog::get($slug);
        if ($def === null) {
            throw new HttpNotFoundException($request);
        }
        if (!ReportCatalog::canView($slug, $allows)) {
            throw new AccessDeniedException('You do not have permission to view this report.');
        }
        $canExport = ReportCatalog::canExport($slug, $allows);
        if ($requireExport && !$canExport) {
            throw new AccessDeniedException('You do not have permission to export this report.');
        }
        $caps = [
            'can_view_assets' => $allows('assets:register', 'view'),
            'can_view_inventory' => $allows('inventory:items', 'view'),
        ];
        return [$actor, $def, $canExport, $caps];
    }

    /**
     * Logs CSV, PDF, and print-view activity in both append-only audit tables (PRD §14.1).
     *
     * @param array{id:int, display_name:string} $actor
     * @param array<string, mixed> $def
     * @param array<string, mixed> $filters
     */
    private function logExport(array $actor, array $def, string $format, array $filters, int $rowCount, bool $truncated): void
    {
        $activeMeta = [];
        foreach (['q', 'from_ec', 'to_ec', 'category_id', 'inv_category_id', 'location_id', 'supplier_id', 'status', 'priority', 'action_type', 'request_type', 'item_type', 'stock_status', 'movement_type', 'payment_status', 'posting_status'] as $k) {
            $v = $filters[$k] ?? null;
            if ($v !== null && $v !== '' && $v !== 0) {
                $activeMeta[$k] = $v;
            }
        }
        if (!empty($filters['current_only'])) {
            $activeMeta['current_only'] = true;
        }
        if (!empty($filters['active_only'])) {
            $activeMeta['active_only'] = true;
        }

        try {
            $this->businessAudit->record(
                (string) $def['module'],
                $actor['id'],
                $actor['display_name'],
                'report.exported',
                'report',
                null,
                (string) $def['code'],
                sprintf(
                    'Exported report %s (%s) as %s (%d row(s)).',
                    (string) $def['code'],
                    (string) $def['slug'],
                    strtoupper($format),
                    $rowCount,
                ),
                null,
                [
                    'report_slug' => (string) $def['slug'],
                    'report_code' => (string) $def['code'],
                    'format' => $format,
                    'row_count' => $rowCount,
                    'truncated' => $truncated,
                    'filters' => $activeMeta,
                ],
            );
            $requestId = bin2hex(random_bytes(16));
            $ip = is_string($_SERVER['REMOTE_ADDR'] ?? null) ? $_SERVER['REMOTE_ADDR'] : null;
            $this->securityAudit->record(
                $actor['id'],
                'reports.exported',
                'report',
                (string) $def['slug'],
                'success',
                $requestId,
                $ip,
                ['format' => $format, 'report_code' => (string) $def['code'], 'row_count' => $rowCount, 'truncated' => $truncated],
            );
        } catch (Throwable) {
            // Do not block an authorized report export/print on transient audit-log error.
        }
    }

    /**
     * @param array<string, mixed> $def
     * @param array<string, mixed> $f
     * @return array<string, mixed>
     */
    private static function cleanQueryForLinks(array $def, array $f): array
    {
        $out = [];
        foreach (['q', 'from_ec', 'to_ec', 'category_id', 'inv_category_id', 'location_id', 'supplier_id', 'status', 'priority', 'action_type', 'request_type', 'item_type', 'stock_status', 'movement_type', 'payment_status', 'posting_status'] as $k) {
            $v = $f[$k] ?? null;
            if ($v !== null && $v !== '' && $v !== 0) {
                $out[$k] = $v;
            }
        }
        if (in_array('current_only', $def['filters'], true) && !empty($f['current_only'])) {
            $out['current_only'] = '1';
        }
        if (in_array('active_only', $def['filters'], true) && !empty($f['active_only'])) {
            $out['active_only'] = '1';
        }
        return $out;
    }
}
