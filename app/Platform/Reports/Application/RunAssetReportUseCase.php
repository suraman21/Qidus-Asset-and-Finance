<?php

declare(strict_types=1);

namespace App\Platform\Reports\Application;

use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\I18n\Translator;
use App\Platform\Money\EtbMoney;
use App\Platform\Reports\Domain\ReportCatalog;
use App\Platform\Reports\Domain\ReportResult;
use App\Platform\Reports\Infrastructure\AssetReportRepository;
use App\Platform\Units\UnitCatalog;

/**
 * Validates report filters, queries AssetReportRepository, and formats uniform
 * display rows, KPI cards, active filter badges, and raw CSV rows (PRD §14.1–§14.2).
 */
final class RunAssetReportUseCase
{
    public function __construct(private readonly AssetReportRepository $repository)
    {
    }

    /**
     * Normalizes query parameters against a report's declared filter list.
     *
     * @param array<string, mixed> $def
     * @param array<string, mixed> $query
     * @return array{filters:array<string, mixed>, errors:array<string, string>}
     */
    public function parseFilters(array $def, array $query): array
    {
        $allowed = $def['filters'];
        $filters = [
            'q' => '',
            'from_ec' => '',
            'to_ec' => '',
            'from_key' => null,
            'to_key' => null,
            'from_utc' => null,
            'to_utc' => null,
            'category_id' => 0,
            'inv_category_id' => 0,
            'location_id' => 0,
            'supplier_id' => 0,
            'status' => '',
            'priority' => '',
            'action_type' => '',
            'request_type' => '',
            'item_type' => '',
            'stock_status' => '',
            'movement_type' => '',
            'payment_status' => '',
            'posting_status' => '',
            'current_only' => false,
            'active_only' => false,
        ];
        $errors = [];

        if (in_array('q', $allowed, true) && is_string($query['q'] ?? null)) {
            $filters['q'] = mb_substr(trim($query['q']), 0, 120, 'UTF-8');
        }
        if (in_array('category_id', $allowed, true)) {
            $filters['category_id'] = max(0, (int) ($query['category_id'] ?? 0));
        }
        if (in_array('inv_category_id', $allowed, true)) {
            $filters['inv_category_id'] = max(0, (int) ($query['inv_category_id'] ?? 0));
        }
        if (in_array('location_id', $allowed, true)) {
            $filters['location_id'] = max(0, (int) ($query['location_id'] ?? 0));
        }
        if (in_array('supplier_id', $allowed, true)) {
            $filters['supplier_id'] = max(0, (int) ($query['supplier_id'] ?? 0));
        }
        if (in_array('status', $allowed, true) && is_string($query['status'] ?? null)) {
            $v = trim($query['status']);
            if (in_array($v, $def['status_options'] ?? [], true)) {
                $filters['status'] = $v;
            }
        }
        if (in_array('priority', $allowed, true) && is_string($query['priority'] ?? null)) {
            $v = trim($query['priority']);
            if (in_array($v, $def['priority_options'] ?? [], true)) {
                $filters['priority'] = $v;
            }
        }
        $enumChecks = [
            'action_type' => ReportCatalog::ACTION_TYPES,
            'request_type' => ReportCatalog::REQUEST_TYPES,
            'item_type' => ReportCatalog::ITEM_TYPES,
            'stock_status' => ReportCatalog::STOCK_STATUSES,
            'movement_type' => ReportCatalog::MOVEMENT_TYPES,
            'payment_status' => ReportCatalog::PAYMENT_STATUSES,
            'posting_status' => ReportCatalog::POSTING_STATUSES,
        ];
        foreach ($enumChecks as $key => $valid) {
            if (in_array($key, $allowed, true) && is_string($query[$key] ?? null)) {
                $v = trim($query[$key]);
                if (in_array($v, $valid, true)) {
                    $filters[$key] = $v;
                }
            }
        }
        if (in_array('current_only', $allowed, true)) {
            $filters['current_only'] = ($query['current_only'] ?? '') === '1';
        }
        if (in_array('active_only', $allowed, true)) {
            $filters['active_only'] = ($query['active_only'] ?? '') === '1';
        }
        if (in_array('date_range', $allowed, true)) {
            $dr = ReportCatalog::parseEcDateRange(
                is_string($query['from_ec'] ?? null) ? $query['from_ec'] : null,
                is_string($query['to_ec'] ?? null) ? $query['to_ec'] : null,
            );
            $filters['from_ec'] = $dr['from_ec'];
            $filters['to_ec'] = $dr['to_ec'];
            $filters['from_key'] = $dr['from_key'];
            $filters['to_key'] = $dr['to_key'];
            $filters['from_utc'] = $dr['from_utc'];
            $filters['to_utc'] = $dr['to_utc'];
            $errors = $dr['errors'];
        }

        return ['filters' => $filters, 'errors' => $errors];
    }

    /**
     * @param array<string, mixed> $def
     * @param array<string, mixed> $filters
     * @param array<string, string> $errors
     * @param array<string, list<array{id:int, name:string}>> $options
     * @param array{can_view_assets:bool, can_view_inventory:bool} $caps
     */
    public function run(
        array $def,
        array $filters,
        array $errors,
        array $options,
        int $page,
        int $perPage,
        ?int $exportLimit,
        bool $includeCsv,
        array $caps,
    ): ReportResult {
        $slug = (string) $def['slug'];
        $columns = $this->columnsFor($slug);
        $activeFilters = $this->summarizeActiveFilters($def, $filters, $options);

        if ($errors !== []) {
            return new ReportResult(
                columns: $columns,
                rows: [],
                kpis: [],
                csvRows: [],
                activeFilters: $activeFilters,
                errors: $errors,
                total: 0,
                page: 1,
                perPage: $perPage,
                totalPages: 1,
                truncated: false,
            );
        }

        $data = $this->repository->query($slug, $filters, $page, $perPage, $exportLimit, $caps);
        $totals = $data['totals'];
        $kpis = $this->kpisFor($slug, $totals);

        $displayRows = [];
        $csvRows = [];
        foreach ($data['items'] as $raw) {
            [$cells, $csv] = $this->formatRow($slug, $raw, $includeCsv, $caps);
            $displayRows[] = $cells;
            if ($includeCsv) {
                $csvRows[] = $csv;
            }
        }

        return new ReportResult(
            columns: $columns,
            rows: $displayRows,
            kpis: $kpis,
            csvRows: $csvRows,
            activeFilters: $activeFilters,
            errors: [],
            total: (int) $data['total'],
            page: (int) $data['page'],
            perPage: (int) $data['per_page'],
            totalPages: (int) $data['total_pages'],
            truncated: (bool) $data['truncated'],
        );
    }

    /** @return list<array{key:string, label_key:string, align:string}> */
    private function columnsFor(string $slug): array
    {
        $c = static fn (string $k, string $lk, string $a = 'left'): array => ['key' => $k, 'label_key' => $lk, 'align' => $a];
        return match ($slug) {
            'asset-register' => [
                $c('code', 'reports.col_asset_no'),
                $c('name', 'reports.col_name'),
                $c('category', 'reports.col_category'),
                $c('location', 'reports.col_location'),
                $c('custodian', 'reports.col_custodian'),
                $c('serial', 'reports.col_serial'),
                $c('status', 'reports.col_status'),
                $c('condition', 'reports.col_condition'),
                $c('acq_date', 'reports.col_acq_date'),
                $c('cost', 'reports.col_cost', 'right'),
                $c('dep', 'reports.col_accum_dep', 'right'),
                $c('nbv', 'reports.col_nbv', 'right'),
            ],
            'asset-depreciation' => [
                $c('code', 'reports.col_code'),
                $c('name', 'reports.col_category'),
                $c('count', 'reports.col_count', 'right'),
                $c('in_service', 'reports.st_asset_in_service', 'right'),
                $c('under_repair', 'reports.st_asset_under_repair', 'right'),
                $c('closed', 'reports.col_retired_disposed', 'right'),
                $c('cost', 'reports.col_cost', 'right'),
                $c('residual', 'reports.col_residual', 'right'),
                $c('dep', 'reports.col_accum_dep', 'right'),
                $c('nbv', 'reports.col_nbv', 'right'),
                $c('pct', 'reports.col_pct_dep', 'right'),
            ],
            'asset-custody' => [
                $c('ref', 'reports.col_ref'),
                $c('date', 'reports.col_date'),
                $c('action', 'reports.col_action'),
                $c('asset', 'reports.col_asset_no'),
                $c('from_c', 'reports.col_from_custodian'),
                $c('to_c', 'reports.col_to_custodian'),
                $c('dept', 'reports.col_department'),
                $c('from_l', 'reports.col_from_location'),
                $c('to_l', 'reports.col_to_location'),
                $c('cond', 'reports.col_condition'),
                $c('ack', 'reports.col_acknowledged'),
                $c('curr', 'reports.col_current'),
            ],
            'asset-maintenance' => [
                $c('ref', 'reports.col_ref'),
                $c('date', 'reports.col_reported_date'),
                $c('asset', 'reports.col_asset_no'),
                $c('title', 'reports.col_title'),
                $c('priority', 'reports.col_priority'),
                $c('status', 'reports.col_status'),
                $c('provider', 'reports.col_provider'),
                $c('est', 'reports.col_est_cost', 'right'),
                $c('act', 'reports.col_actual_cost', 'right'),
                $c('done', 'reports.col_completed_date'),
            ],
            'asset-approvals' => [
                $c('ref', 'reports.col_ref'),
                $c('submitted', 'reports.col_submitted'),
                $c('type', 'reports.col_type'),
                $c('asset', 'reports.col_asset_no'),
                $c('title', 'reports.col_title'),
                $c('status', 'reports.col_status'),
                $c('urgent', 'reports.col_urgent'),
                $c('requester', 'reports.col_requester'),
                $c('amount', 'reports.col_amount', 'right'),
                $c('decider', 'reports.col_decided_by'),
                $c('decided', 'reports.col_decided_at'),
            ],
            'locations-summary' => [
                $c('code', 'reports.col_code'),
                $c('name', 'reports.col_location'),
                $c('type', 'reports.col_type'),
                $c('parent', 'reports.col_parent_location'),
                $c('lead', 'reports.col_lead'),
                $c('active', 'reports.col_status'),
                $c('assets', 'reports.col_asset_count', 'right'),
                $c('cost', 'reports.col_cost', 'right'),
                $c('nbv', 'reports.col_nbv', 'right'),
                $c('inv', 'reports.col_stocked_items', 'right'),
            ],
            'inventory-stock' => [
                $c('code', 'reports.col_item_code'),
                $c('name', 'reports.col_name'),
                $c('sku', 'reports.col_sku'),
                $c('category', 'reports.col_category'),
                $c('type', 'reports.col_type'),
                $c('location', 'reports.col_location'),
                $c('unit', 'reports.col_unit'),
                $c('on_hand', 'reports.col_on_hand', 'right'),
                $c('issued', 'reports.col_issued_qty', 'right'),
                $c('min', 'reports.col_min_level', 'right'),
                $c('status', 'reports.col_stock_status'),
            ],
            'inventory-movements' => [
                $c('ref', 'reports.col_ref'),
                $c('date', 'reports.col_date'),
                $c('type', 'reports.col_movement_type'),
                $c('item', 'reports.col_item_code'),
                $c('name', 'reports.col_name'),
                $c('location', 'reports.col_location'),
                $c('entered', 'reports.col_entered_qty', 'right'),
                $c('delta', 'reports.col_base_delta', 'right'),
                $c('bal', 'reports.col_balance_after', 'right'),
                $c('cost', 'reports.col_total_cost', 'right'),
                $c('party', 'reports.col_counterparty'),
                $c('pref', 'reports.col_purchase_ref'),
            ],
            'procurement-requests' => [
                $c('code', 'reports.col_pr_no'),
                $c('date', 'reports.col_date'),
                $c('title', 'reports.col_title'),
                $c('dept', 'reports.col_department'),
                $c('priority', 'reports.col_priority'),
                $c('status', 'reports.col_status'),
                $c('supplier', 'reports.col_supplier'),
                $c('location', 'reports.col_location'),
                $c('est', 'reports.col_est_total', 'right'),
                $c('requester', 'reports.col_requester'),
                $c('needed', 'reports.col_needed_by'),
                $c('self_app', 'reports.col_self_approved'),
            ],
            'procurement-orders' => [
                $c('code', 'reports.col_po_no'),
                $c('date', 'reports.col_date'),
                $c('pr', 'reports.col_pr_no'),
                $c('supplier', 'reports.col_supplier'),
                $c('location', 'reports.col_location'),
                $c('status', 'reports.col_status'),
                $c('pay', 'reports.col_payment_status'),
                $c('sub', 'reports.col_subtotal', 'right'),
                $c('tax', 'reports.col_tax', 'right'),
                $c('total', 'reports.col_total', 'right'),
                $c('exp', 'reports.col_expected_date'),
                $c('issuer', 'reports.col_issued_by'),
            ],
            'procurement-receipts' => [
                $c('code', 'reports.col_grn_no'),
                $c('date', 'reports.col_date'),
                $c('po', 'reports.col_po_no'),
                $c('supplier', 'reports.col_supplier'),
                $c('location', 'reports.col_location'),
                $c('acc', 'reports.col_accepted_qty', 'right'),
                $c('dmg', 'reports.col_damaged_qty', 'right'),
                $c('mis', 'reports.col_missing_qty', 'right'),
                $c('post', 'reports.col_posting_status'),
                $c('dn', 'reports.col_delivery_note'),
                $c('rec', 'reports.col_received_by'),
            ],
            default => [],
        };
    }

    /**
     * @param array<string, int|float|string> $t
     * @return list<array{label_key:string, value:string, sub_key:?string, hero:bool}>
     */
    private function kpisFor(string $slug, array $t): array
    {
        $k = static fn (string $lk, string $val, ?string $sk = null, bool $hero = false): array => [
            'label_key' => $lk,
            'value' => $val,
            'sub_key' => $sk,
            'hero' => $hero,
        ];
        $n = static fn (string $key): string => number_format((int) ($t[$key] ?? 0));
        $m = static fn (string $key): string => EtbMoney::ofMinor((int) ($t[$key] ?? 0))->format(true, true);

        return match ($slug) {
            'asset-register' => [
                $k('reports.kpi_total_rows', $n('cnt'), 'reports.kpi_matching_records', true),
                $k('reports.kpi_total_cost', $m('cost_cents')),
                $k('reports.kpi_total_dep', $m('dep_cents')),
                $k('reports.kpi_total_nbv', $m('nbv_cents')),
            ],
            'asset-depreciation' => [
                $k('reports.kpi_categories', $n('cat_count'), 'reports.kpi_with_assets', true),
                $k('reports.kpi_total_assets', $n('asset_count')),
                $k('reports.kpi_total_cost', $m('cost_cents')),
                $k('reports.kpi_total_nbv', $m('nbv_cents')),
            ],
            'asset-custody' => [
                $k('reports.kpi_total_rows', $n('cnt'), null, true),
                $k('reports.kpi_current_custody', $n('current_cnt')),
                $k('reports.kpi_unacknowledged', $n('unack_cnt')),
                $k('reports.kpi_distinct_assets', $n('asset_cnt')),
            ],
            'asset-maintenance' => [
                $k('reports.kpi_total_rows', $n('cnt'), null, true),
                $k('reports.kpi_open_orders', $n('open_cnt')),
                $k('reports.kpi_est_cost', $m('est_cents')),
                $k('reports.kpi_actual_cost', $m('act_cents')),
            ],
            'asset-approvals' => [
                $k('reports.kpi_total_rows', $n('cnt'), null, true),
                $k('reports.kpi_pending', $n('pending_cnt')),
                $k('reports.kpi_approved', $n('approved_cnt')),
                $k('reports.kpi_total_amount', $m('amount_cents')),
            ],
            'locations-summary' => [
                $k('reports.kpi_total_locations', $n('cnt'), null, true),
                $k('reports.kpi_active_locations', $n('active_cnt')),
                $k('reports.kpi_total_assets', !empty($t['show_ast']) ? $n('asset_count') : '—'),
                $k('reports.kpi_total_nbv', !empty($t['show_ast']) ? $m('nbv_cents') : '—'),
            ],
            'inventory-stock' => [
                $k('reports.kpi_stock_rows', $n('cnt'), null, true),
                $k('reports.kpi_distinct_items', $n('item_cnt')),
                $k('reports.kpi_low_stock', $n('low_cnt')),
                $k('reports.kpi_out_of_stock', $n('out_cnt')),
            ],
            'inventory-movements' => [
                $k('reports.kpi_total_rows', $n('cnt'), null, true),
                $k('reports.kpi_receipts', $n('recv_cnt')),
                $k('reports.kpi_issues', $n('issue_cnt')),
                $k('reports.kpi_received_cost', $m('recv_cost_cents')),
            ],
            'procurement-requests' => [
                $k('reports.kpi_total_rows', $n('cnt'), null, true),
                $k('reports.kpi_open_prs', $n('open_cnt')),
                $k('reports.kpi_approved_ordered', $n('approved_cnt')),
                $k('reports.kpi_est_total', $m('est_cents')),
            ],
            'procurement-orders' => [
                $k('reports.kpi_total_rows', $n('cnt'), null, true),
                $k('reports.kpi_active_pos', $n('active_cnt')),
                $k('reports.kpi_total_tax', $m('tax_cents')),
                $k('reports.kpi_total_po_value', $m('total_cents'), 'reports.kpi_excl_cancelled'),
            ],
            'procurement-receipts' => [
                $k('reports.kpi_total_rows', $n('cnt'), null, true),
                $k('reports.kpi_pending_grns', $n('pending_grn')),
                $k('reports.kpi_discrepancy_grns', $n('disc_grn')),
                $k('reports.kpi_total_lines', $n('total_lines')),
            ],
            default => [],
        };
    }

    /**
     * @param array<string, mixed> $r
     * @param array{can_view_assets:bool, can_view_inventory:bool} $caps
     * @return array{0:array<string, array{text:string, kind:string, href:?string, tone:?string}>, 1:list<string|int|float|bool|null>}
     */
    private function formatRow(string $slug, array $r, bool $includeCsv, array $caps): array
    {
        $txt = static fn (?string $v): array => ['text' => ($v !== null && $v !== '') ? $v : '—', 'kind' => 'text', 'href' => null, 'tone' => null];
        $code = static fn (?string $v, ?string $href = null): array => ['text' => ($v !== null && $v !== '') ? $v : '—', 'kind' => $href !== null && $v !== null && $v !== '' ? 'link' : 'code', 'href' => $href, 'tone' => null];
        $pill = static function (string $prefix, string $val): array {
            $label = self::trLookup($prefix, $val);
            return ['text' => $label, 'kind' => 'pill', 'href' => null, 'tone' => ReportCatalog::pillTone($val)];
        };
        $num = static fn (int|string $v): array => ['text' => number_format((int) $v), 'kind' => 'num', 'href' => null, 'tone' => null];
        $money = static fn (mixed $v): array => $v === null
            ? ['text' => '—', 'kind' => 'muted', 'href' => null, 'tone' => null]
            : ['text' => EtbMoney::ofMinor((int) $v)->format(true, false), 'kind' => 'num', 'href' => null, 'tone' => null];
        $moneyCsv = static fn (mixed $v): string => $v === null ? '' : EtbMoney::ofMinor((int) $v)->formatInput();
        $qty = static fn (mixed $v): string => UnitCatalog::format($v !== null ? (string) $v : '0');
        $qtyCsv = static fn (mixed $v): string => UnitCatalog::formatInput($v !== null ? (string) $v : '0');
        $ec = static fn (?string $v): string => ($v !== null && $v !== '') ? EthiopianCalendar::formatStoredDate($v) : '—';
        $ts = static fn (?string $v): string => ($v !== null && $v !== '') ? EthiopianCalendar::formatUtcTimestamp($v, true) : '—';
        $yn = static fn (bool $b): string => Translator::text($b ? 'common.yes' : 'common.no');
        $s = static fn (string $k): ?string => isset($r[$k]) && $r[$k] !== '' ? (string) $r[$k] : null;
        $canAst = !empty($caps['can_view_assets']);

        return match ($slug) {
            'asset-register' => [
                [
                    'code' => $code($s('asset_number'), '/asset/items/' . (int) $r['id']),
                    'name' => $txt($s('name')),
                    'category' => $txt($s('category_name')),
                    'location' => $txt($s('location_name')),
                    'custodian' => $txt($s('custodian_name')),
                    'serial' => $code($s('serial_number')),
                    'status' => $pill('reports.st_asset_', (string) $r['status']),
                    'condition' => $txt($s('condition_label')),
                    'acq_date' => $txt($ec($s('acquisition_date_ec'))),
                    'cost' => $money($r['acquisition_cost_cents']),
                    'dep' => $money($r['accumulated_depreciation_cents']),
                    'nbv' => $money($r['nbv_cents']),
                ],
                $includeCsv ? [
                    (string) $r['asset_number'], (string) $r['name'], (string) $r['category_name'], (string) ($r['location_name'] ?? ''),
                    (string) ($r['custodian_name'] ?? ''), (string) ($r['serial_number'] ?? ''), self::trLookup('reports.st_asset_', (string) $r['status']),
                    (string) ($r['condition_label'] ?? ''), $ec($s('acquisition_date_ec')),
                    $moneyCsv($r['acquisition_cost_cents']), $moneyCsv($r['accumulated_depreciation_cents']), $moneyCsv($r['nbv_cents']),
                ] : [],
            ],
            'asset-depreciation' => (static function () use ($r, $includeCsv, $code, $txt, $num, $money, $moneyCsv): array {
                $cost = (int) $r['cost_cents'];
                $dep = (int) $r['dep_cents'];
                $pct = $cost > 0 ? number_format(min(100.0, ($dep / $cost) * 100.0), 1) . '%' : '0.0%';
                return [
                    [
                        'code' => $code((string) $r['code']),
                        'name' => $txt((string) $r['name']),
                        'count' => $num($r['asset_count']),
                        'in_service' => $num($r['in_service_count']),
                        'under_repair' => $num($r['under_repair_count']),
                        'closed' => $num($r['closed_count']),
                        'cost' => $money($cost),
                        'residual' => $money($r['residual_cents']),
                        'dep' => $money($dep),
                        'nbv' => $money($r['nbv_cents']),
                        'pct' => ['text' => $pct, 'kind' => 'num', 'href' => null, 'tone' => null],
                    ],
                    $includeCsv ? [
                        (string) $r['code'], (string) $r['name'], (int) $r['asset_count'], (int) $r['in_service_count'],
                        (int) $r['under_repair_count'], (int) $r['closed_count'], $moneyCsv($cost),
                        $moneyCsv($r['residual_cents']), $moneyCsv($dep), $moneyCsv($r['nbv_cents']), $pct,
                    ] : [],
                ];
            })(),
            'asset-custody' => [
                [
                    'ref' => $code($s('reference_code')),
                    'date' => $txt($ec($s('handover_date_ec'))),
                    'action' => $pill('reports.act_', (string) $r['action_type']),
                    'asset' => $code($s('asset_number'), '/asset/items/' . (int) $r['asset_id']),
                    'from_c' => $txt($s('from_custodian_name')),
                    'to_c' => $txt($s('to_custodian_name')),
                    'dept' => $txt($s('to_department')),
                    'from_l' => $txt($s('from_location')),
                    'to_l' => $txt($s('to_location')),
                    'cond' => $txt($s('condition_label')),
                    'ack' => $txt($yn($r['acknowledged_at'] !== null)),
                    'curr' => $txt($yn((int) $r['is_current'] === 1)),
                ],
                $includeCsv ? [
                    (string) $r['reference_code'], $ec($s('handover_date_ec')), self::trLookup('reports.act_', (string) $r['action_type']),
                    (string) $r['asset_number'], (string) ($r['from_custodian_name'] ?? ''), (string) ($r['to_custodian_name'] ?? ''),
                    (string) ($r['to_department'] ?? ''), (string) ($r['from_location'] ?? ''), (string) ($r['to_location'] ?? ''),
                    (string) ($r['condition_label'] ?? ''), $yn($r['acknowledged_at'] !== null), $yn((int) $r['is_current'] === 1),
                ] : [],
            ],
            'asset-maintenance' => [
                [
                    'ref' => $code($s('reference_code')),
                    'date' => $txt($ec($s('reported_date_ec'))),
                    'asset' => $code($s('asset_number'), '/asset/items/' . (int) $r['asset_id']),
                    'title' => $txt($s('title')),
                    'priority' => $pill('reports.prio_', (string) $r['priority']),
                    'status' => $pill('reports.st_maint_', (string) $r['status']),
                    'provider' => $txt($s('provider_name')),
                    'est' => $money($r['estimated_cost_cents']),
                    'act' => $money($r['actual_cost_cents']),
                    'done' => $txt($ec($s('completed_date_ec'))),
                ],
                $includeCsv ? [
                    (string) $r['reference_code'], $ec($s('reported_date_ec')), (string) $r['asset_number'], (string) $r['title'],
                    self::trLookup('reports.prio_', (string) $r['priority']), self::trLookup('reports.st_maint_', (string) $r['status']),
                    (string) ($r['provider_name'] ?? ''), $moneyCsv($r['estimated_cost_cents']), $moneyCsv($r['actual_cost_cents']),
                    $s('completed_date_ec') !== null ? $ec($s('completed_date_ec')) : '',
                ] : [],
            ],
            'asset-approvals' => [
                [
                    'ref' => $code($s('reference_code'), '/asset/approvals?id=' . (int) $r['id']),
                    'submitted' => $txt($ts($s('submitted_at'))),
                    'type' => $pill('reports.rtype_', (string) $r['request_type']),
                    'asset' => $code($s('asset_number'), ($canAst && $r['asset_id'] !== null) ? '/asset/items/' . (int) $r['asset_id'] : null),
                    'title' => $txt($s('title')),
                    'status' => $pill('reports.st_req_', (string) $r['status']),
                    'urgent' => $txt($yn((int) $r['is_urgent'] === 1)),
                    'requester' => $txt($s('requested_by_name')),
                    'amount' => $money($r['amount_cents']),
                    'decider' => $txt($s('decided_by_name')),
                    'decided' => $txt($ts($s('decided_at'))),
                ],
                $includeCsv ? [
                    (string) $r['reference_code'], $ts($s('submitted_at')), self::trLookup('reports.rtype_', (string) $r['request_type']),
                    (string) ($r['asset_number'] ?? ''), (string) $r['title'], self::trLookup('reports.st_req_', (string) $r['status']),
                    $yn((int) $r['is_urgent'] === 1), (string) ($r['requested_by_name'] ?? ''), $moneyCsv($r['amount_cents']),
                    (string) ($r['decided_by_name'] ?? ''), $s('decided_at') !== null ? $ts($s('decided_at')) : '',
                ] : [],
            ],
            'locations-summary' => [
                [
                    'code' => $code($s('code'), '/asset/locations/' . (int) $r['id']),
                    'name' => $txt($s('name')),
                    'type' => $txt($s('location_type')),
                    'parent' => $txt($s('parent_name')),
                    'lead' => $txt($s('lead_name')),
                    'active' => ['text' => Translator::text((int) $r['is_active'] === 1 ? 'common.active' : 'common.inactive'), 'kind' => 'pill', 'href' => null, 'tone' => (int) $r['is_active'] === 1 ? 'ok' : 'muted'],
                    'assets' => $r['asset_count'] === null ? ['text' => '—', 'kind' => 'muted', 'href' => null, 'tone' => null] : $num($r['asset_count']),
                    'cost' => $money($r['cost_cents']),
                    'nbv' => $money($r['nbv_cents']),
                    'inv' => $r['stocked_items'] === null ? ['text' => '—', 'kind' => 'muted', 'href' => null, 'tone' => null] : $num($r['stocked_items']),
                ],
                $includeCsv ? [
                    (string) $r['code'], (string) $r['name'], (string) ($r['location_type'] ?? ''), (string) ($r['parent_name'] ?? ''),
                    (string) ($r['lead_name'] ?? ''), Translator::text((int) $r['is_active'] === 1 ? 'common.active' : 'common.inactive'),
                    $r['asset_count'] === null ? '' : (int) $r['asset_count'], $moneyCsv($r['cost_cents']), $moneyCsv($r['nbv_cents']),
                    $r['stocked_items'] === null ? '' : (int) $r['stocked_items'],
                ] : [],
            ],
            'inventory-stock' => [
                [
                    'code' => $code($s('item_code'), '/asset/inventory/items/' . (int) $r['item_id']),
                    'name' => $txt($s('name')),
                    'sku' => $code($s('sku')),
                    'category' => $txt($s('category_name')),
                    'type' => $pill('reports.itype_', (string) $r['item_type']),
                    'location' => $txt($s('location_name')),
                    'unit' => $txt($s('base_unit')),
                    'on_hand' => ['text' => $qty($r['on_hand_qty']), 'kind' => 'num', 'href' => null, 'tone' => null],
                    'issued' => ['text' => $qty($r['issued_qty']), 'kind' => 'num', 'href' => null, 'tone' => null],
                    'min' => ['text' => $qty($r['min_stock_qty']), 'kind' => 'num', 'href' => null, 'tone' => null],
                    'status' => $pill('reports.st_stock_', (string) $r['stock_status']),
                ],
                $includeCsv ? [
                    (string) $r['item_code'], (string) $r['name'], (string) ($r['sku'] ?? ''), (string) ($r['category_name'] ?? ''),
                    self::trLookup('reports.itype_', (string) $r['item_type']), (string) ($r['location_name'] ?? ''), (string) $r['base_unit'],
                    $qtyCsv($r['on_hand_qty']), $qtyCsv($r['issued_qty']), $qtyCsv($r['min_stock_qty']),
                    self::trLookup('reports.st_stock_', (string) $r['stock_status']),
                ] : [],
            ],
            'inventory-movements' => (static function () use ($r, $includeCsv, $code, $txt, $pill, $ec, $qty, $qtyCsv, $money, $moneyCsv, $s): array {
                $party = $s('supplier_name') ?? $s('recipient_name');
                $enteredDisp = $qty($r['entered_qty']) . ' ' . (string) $r['entered_unit'];
                $deltaDisp = $qty($r['base_qty_delta']) . ' ' . (string) $r['base_unit'];
                $balDisp = $qty($r['balance_after']) . ' ' . (string) $r['base_unit'];
                return [
                    [
                        'ref' => $code($s('reference_code')),
                        'date' => $txt($ec($s('movement_date_ec'))),
                        'type' => $pill('reports.mtype_', (string) $r['movement_type']),
                        'item' => $code($s('item_code'), '/asset/inventory/items/' . (int) $r['item_id']),
                        'name' => $txt($s('item_name')),
                        'location' => $txt($s('location_name')),
                        'entered' => ['text' => $enteredDisp, 'kind' => 'num', 'href' => null, 'tone' => null],
                        'delta' => ['text' => $deltaDisp, 'kind' => 'num', 'href' => null, 'tone' => null],
                        'bal' => ['text' => $balDisp, 'kind' => 'num', 'href' => null, 'tone' => null],
                        'cost' => $money($r['total_cost_cents']),
                        'party' => $txt($party),
                        'pref' => $code($s('purchase_reference')),
                    ],
                    $includeCsv ? [
                        (string) $r['reference_code'], $ec($s('movement_date_ec')), self::trLookup('reports.mtype_', (string) $r['movement_type']),
                        (string) $r['item_code'], (string) $r['item_name'], (string) $r['location_name'],
                        $qtyCsv($r['entered_qty']) . ' ' . (string) $r['entered_unit'],
                        $qtyCsv($r['base_qty_delta']), $qtyCsv($r['balance_after']),
                        $moneyCsv($r['total_cost_cents']), (string) ($party ?? ''), (string) ($r['purchase_reference'] ?? ''),
                    ] : [],
                ];
            })(),
            'procurement-requests' => [
                [
                    'code' => $code($s('request_number'), '/asset/procurement/requests/' . (int) $r['id']),
                    'date' => $txt($ec($s('request_date_ec'))),
                    'title' => $txt($s('title')),
                    'dept' => $txt($s('requesting_department')),
                    'priority' => $pill('reports.prio_', (string) $r['priority']),
                    'status' => $pill('reports.st_pr_', (string) $r['status']),
                    'supplier' => $txt($s('preferred_supplier_name')),
                    'location' => $txt($s('location_name')),
                    'est' => $money($r['estimated_total_cents']),
                    'requester' => $txt($s('requested_by_name')),
                    'needed' => $txt($ec($s('needed_by_date_ec'))),
                    'self_app' => $txt($yn((int) $r['self_approved'] === 1)),
                ],
                $includeCsv ? [
                    (string) $r['request_number'], $ec($s('request_date_ec')), (string) $r['title'], (string) $r['requesting_department'],
                    self::trLookup('reports.prio_', (string) $r['priority']), self::trLookup('reports.st_pr_', (string) $r['status']),
                    (string) ($r['preferred_supplier_name'] ?? ''), (string) ($r['location_name'] ?? ''),
                    $moneyCsv($r['estimated_total_cents']), (string) $r['requested_by_name'],
                    $s('needed_by_date_ec') !== null ? $ec($s('needed_by_date_ec')) : '', $yn((int) $r['self_approved'] === 1),
                ] : [],
            ],
            'procurement-orders' => [
                [
                    'code' => $code($s('po_number'), '/asset/procurement/orders/' . (int) $r['id']),
                    'date' => $txt($ec($s('order_date_ec'))),
                    'pr' => $code($s('request_number')),
                    'supplier' => $txt($s('supplier_name')),
                    'location' => $txt($s('location_name')),
                    'status' => $pill('reports.st_po_', (string) $r['status']),
                    'pay' => $pill('reports.st_pay_', (string) $r['payment_status']),
                    'sub' => $money($r['subtotal_cents']),
                    'tax' => $money($r['tax_cents']),
                    'total' => $money($r['total_cents']),
                    'exp' => $txt($ec($s('expected_delivery_ec'))),
                    'issuer' => $txt($s('issued_by_name')),
                ],
                $includeCsv ? [
                    (string) $r['po_number'], $ec($s('order_date_ec')), (string) $r['request_number'], (string) $r['supplier_name'],
                    (string) $r['location_name'], self::trLookup('reports.st_po_', (string) $r['status']),
                    self::trLookup('reports.st_pay_', (string) $r['payment_status']),
                    $moneyCsv($r['subtotal_cents']), $moneyCsv($r['tax_cents']), $moneyCsv($r['total_cents']),
                    $s('expected_delivery_ec') !== null ? $ec($s('expected_delivery_ec')) : '', (string) $r['issued_by_name'],
                ] : [],
            ],
            'procurement-receipts' => [
                [
                    'code' => $code($s('grn_number'), '/asset/procurement/receipts/' . (int) $r['id']),
                    'date' => $txt($ec($s('received_date_ec'))),
                    'po' => $code($s('po_number')),
                    'supplier' => $txt($s('supplier_name')),
                    'location' => $txt($s('location_name')),
                    'acc' => ['text' => $qty($r['accepted_qty']), 'kind' => 'num', 'href' => null, 'tone' => null],
                    'dmg' => ['text' => $qty($r['damaged_qty']), 'kind' => 'num', 'href' => null, 'tone' => null],
                    'mis' => ['text' => $qty($r['missing_qty']), 'kind' => 'num', 'href' => null, 'tone' => null],
                    'post' => $pill('reports.st_post_', (string) $r['posting_status']),
                    'dn' => $code($s('delivery_note_ref')),
                    'rec' => $txt($s('received_by_name')),
                ],
                $includeCsv ? [
                    (string) $r['grn_number'], $ec($s('received_date_ec')), (string) $r['po_number'], (string) $r['supplier_name'],
                    (string) $r['location_name'], $qtyCsv($r['accepted_qty']), $qtyCsv($r['damaged_qty']), $qtyCsv($r['missing_qty']),
                    self::trLookup('reports.st_post_', (string) $r['posting_status']),
                    (string) ($r['delivery_note_ref'] ?? ''), (string) $r['received_by_name'],
                ] : [],
            ],
            default => [[], []],
        };
    }

    /**
     * @param array<string, mixed> $def
     * @param array<string, mixed> $f
     * @param array<string, list<array{id:int, name:string}>> $options
     * @return list<array{label_key:string, value:string}>
     */
    private function summarizeActiveFilters(array $def, array $f, array $options): array
    {
        $badges = [];
        $findName = static function (array $list, int $id): string {
            foreach ($list as $item) {
                if ((int) $item['id'] === $id) {
                    return (string) $item['name'];
                }
            }
            return '#' . $id;
        };

        if ($f['q'] !== '') {
            $badges[] = ['label_key' => 'reports.filter_search', 'value' => (string) $f['q']];
        }
        if ($f['category_id'] > 0) {
            $badges[] = ['label_key' => 'reports.col_category', 'value' => $findName($options['categories'], (int) $f['category_id'])];
        }
        if ($f['inv_category_id'] > 0) {
            $badges[] = ['label_key' => 'reports.col_category', 'value' => $findName($options['inv_categories'], (int) $f['inv_category_id'])];
        }
        if ($f['location_id'] > 0) {
            $badges[] = ['label_key' => 'reports.col_location', 'value' => $findName($options['locations'], (int) $f['location_id'])];
        }
        if ($f['supplier_id'] > 0) {
            $badges[] = ['label_key' => 'reports.col_supplier', 'value' => $findName($options['suppliers'], (int) $f['supplier_id'])];
        }
        if ($f['status'] !== '') {
            $badges[] = ['label_key' => 'reports.col_status', 'value' => self::trLookup((string) ($def['status_prefix'] ?? 'reports.st_'), (string) $f['status'])];
        }
        if ($f['priority'] !== '') {
            $badges[] = ['label_key' => 'reports.col_priority', 'value' => self::trLookup('reports.prio_', (string) $f['priority'])];
        }
        if ($f['action_type'] !== '') {
            $badges[] = ['label_key' => 'reports.col_action', 'value' => self::trLookup('reports.act_', (string) $f['action_type'])];
        }
        if ($f['request_type'] !== '') {
            $badges[] = ['label_key' => 'reports.col_type', 'value' => self::trLookup('reports.rtype_', (string) $f['request_type'])];
        }
        if ($f['item_type'] !== '') {
            $badges[] = ['label_key' => 'reports.col_type', 'value' => self::trLookup('reports.itype_', (string) $f['item_type'])];
        }
        if ($f['stock_status'] !== '') {
            $badges[] = ['label_key' => 'reports.col_stock_status', 'value' => self::trLookup('reports.st_stock_', (string) $f['stock_status'])];
        }
        if ($f['movement_type'] !== '') {
            $badges[] = ['label_key' => 'reports.col_movement_type', 'value' => self::trLookup('reports.mtype_', (string) $f['movement_type'])];
        }
        if ($f['payment_status'] !== '') {
            $badges[] = ['label_key' => 'reports.col_payment_status', 'value' => self::trLookup('reports.st_pay_', (string) $f['payment_status'])];
        }
        if ($f['posting_status'] !== '') {
            $badges[] = ['label_key' => 'reports.col_posting_status', 'value' => self::trLookup('reports.st_post_', (string) $f['posting_status'])];
        }
        if (!empty($f['current_only'])) {
            $badges[] = ['label_key' => 'reports.filter_current_only', 'value' => Translator::text('common.yes')];
        }
        if (!empty($f['active_only'])) {
            $badges[] = ['label_key' => 'reports.filter_active_only', 'value' => Translator::text('common.yes')];
        }
        return $badges;
    }

    public static function trLookup(string $prefix, string $val): string
    {
        $key = $prefix . $val;
        $tr = Translator::text($key);
        return $tr !== $key ? $tr : ucwords(str_replace('_', ' ', $val));
    }
}
