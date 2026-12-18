<?php

declare(strict_types=1);

namespace App\Modules\Assets\Infrastructure\Persistence;

use App\Modules\Assets\Application\DTOs\AssetDashboardSnapshot;
use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOException;

/**
 * Read-only query model for the Asset Dashboard (A-01).
 * Never fabricates data and degrades cleanly if the Asset schema is absent.
 */
final class AssetDashboardReadModel
{
    private const DEFAULT_NEXT_NUMBER = 'AST-000001';

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param array{
     *     include_inventory_adjustments?:bool,
     *     include_inventory_stocktakes?:bool,
     *     include_low_stock?:bool
     * } $options
     */
    public function collect(?string $rawPeriod = null, ?DateTimeImmutable $nowUtc = null, array $options = []): AssetDashboardSnapshot
    {
        $period = AssetDashboardSnapshot::normalizePeriod($rawPeriod);
        $now = ($nowUtc ?? new DateTimeImmutable('now', new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('UTC'));
        $ecNow = AssetDashboardSnapshot::gregorianToEthiopian(
            (int)$now->format('Y'),
            (int)$now->format('n'),
            (int)$now->format('j'),
        );
        $fiscalYearLabel = $ecNow['year'] . ' E.C.';
        $generatedEc = sprintf('%02d/%02d/%04d E.C. · %s', $ecNow['day'], $ecNow['month'], $ecNow['year'], $now->format('H:i'));

        try {
            return $this->querySnapshot($period, $fiscalYearLabel, $generatedEc, $now, $ecNow, $options);
        } catch (PDOException $error) {
            if (self::isMissingTable($error)) {
                return new AssetDashboardSnapshot(
                    schemaReady: false,
                    period: $period,
                    fiscalYearLabel: $fiscalYearLabel,
                    generatedEc: $generatedEc,
                    totalAssets: 0,
                    inServiceCount: 0,
                    underRepairCount: 0,
                    retiredCount: 0,
                    fullyDepreciatedCount: 0,
                    totalCostCents: 0,
                    totalDepreciationCents: 0,
                    totalNbvCents: 0,
                    awaitingCount: 0,
                    urgentAwaitingCount: 0,
                    pendingDisposalCount: 0,
                    pendingPurchaseCount: 0,
                    awaitingSummary: null,
                    registerOpenedLabel: null,
                    lastIssuedLabel: null,
                    nextAssetNumber: self::DEFAULT_NEXT_NUMBER,
                    activeCategoryCount: 0,
                    categories: [],
                    recentEvents: [],
                    awaitingRequests: [],
                    pipelineAdditions: [],
                    attentionItems: [[
                        'tone' => 'warn',
                        'icon' => 'alert',
                        'title' => 'Asset register schema is not initialized yet',
                        'detail' => 'Run the Asset department migration or ask your administrator to complete the 1.2.0 schema upgrade.',
                    ]],
                );
            }
            throw $error;
        }
    }

    /**
     * @param array{year:int,month:int,day:int} $ecNow
     * @param array{
     *     include_inventory_adjustments?:bool,
     *     include_inventory_stocktakes?:bool,
     *     include_low_stock?:bool
     * } $options
     */
    private function querySnapshot(
        string $period,
        string $fiscalYearLabel,
        string $generatedEc,
        DateTimeImmutable $now,
        array $ecNow,
        array $options = [],
    ): AssetDashboardSnapshot {
        // 1. Aggregate totals across non-disposed assets (retired stay until disposal is approved).
        $totals = $this->pdo->query(
            "SELECT
                COUNT(*) AS total_assets,
                COALESCE(SUM(CASE WHEN status = 'in_service' THEN 1 ELSE 0 END), 0) AS in_service_count,
                COALESCE(SUM(CASE WHEN status = 'under_repair' THEN 1 ELSE 0 END), 0) AS under_repair_count,
                COALESCE(SUM(CASE WHEN status = 'retired' THEN 1 ELSE 0 END), 0) AS retired_count,
                COALESCE(SUM(CASE WHEN acquisition_cost_cents > 0 AND accumulated_depreciation_cents >= acquisition_cost_cents THEN 1 ELSE 0 END), 0) AS fully_dep_count,
                COALESCE(SUM(CAST(acquisition_cost_cents AS SIGNED)), 0) AS total_cost,
                COALESCE(SUM(CAST(accumulated_depreciation_cents AS SIGNED)), 0) AS total_dep,
                COALESCE(SUM(GREATEST(0, CAST(acquisition_cost_cents AS SIGNED) - CAST(accumulated_depreciation_cents AS SIGNED))), 0) AS total_nbv
             FROM assets
             WHERE status <> 'disposed'"
        )->fetch(PDO::FETCH_ASSOC) ?: [];

        $totalAssets = max(0, (int)($totals['total_assets'] ?? 0));
        $inServiceCount = max(0, (int)($totals['in_service_count'] ?? 0));
        $underRepairCount = max(0, (int)($totals['under_repair_count'] ?? 0));
        $retiredCount = max(0, (int)($totals['retired_count'] ?? 0));
        $fullyDepCount = max(0, (int)($totals['fully_dep_count'] ?? 0));
        $totalCostCents = max(0, (int)($totals['total_cost'] ?? 0));
        $totalDepCents = max(0, (int)($totals['total_dep'] ?? 0));
        $totalNbvCents = max(0, (int)($totals['total_nbv'] ?? 0));

        // 2. Category breakdown (all active categories or categories with non-disposed assets).
        $catRows = $this->pdo->query(
            "SELECT
                c.id,
                c.code,
                c.name,
                c.color_index,
                COUNT(a.id) AS asset_count,
                COALESCE(SUM(CAST(a.acquisition_cost_cents AS SIGNED)), 0) AS cost_cents,
                COALESCE(SUM(CAST(a.accumulated_depreciation_cents AS SIGNED)), 0) AS dep_cents,
                COALESCE(SUM(GREATEST(0, CAST(a.acquisition_cost_cents AS SIGNED) - CAST(a.accumulated_depreciation_cents AS SIGNED))), 0) AS nbv_cents
             FROM asset_categories c
             LEFT JOIN assets a ON a.category_id = c.id AND a.status <> 'disposed'
             WHERE c.is_active = 1 OR a.id IS NOT NULL
             GROUP BY c.id, c.code, c.name, c.color_index, c.sort_order
             ORDER BY nbv_cents DESC, asset_count DESC, c.sort_order ASC, c.name ASC"
        )->fetchAll(PDO::FETCH_ASSOC);

        $categories = [];
        foreach ($catRows as $row) {
            $nbv = max(0, (int)($row['nbv_cents'] ?? 0));
            $categories[] = [
                'id' => (int)$row['id'],
                'code' => (string)$row['code'],
                'name' => (string)$row['name'],
                'color_index' => (int)($row['color_index'] ?? 0),
                'asset_count' => max(0, (int)($row['asset_count'] ?? 0)),
                'cost_cents' => max(0, (int)($row['cost_cents'] ?? 0)),
                'depreciation_cents' => max(0, (int)($row['dep_cents'] ?? 0)),
                'nbv_cents' => $nbv,
                'share_percent' => AssetDashboardSnapshot::percent($nbv, $totalNbvCents),
            ];
        }

        // 3. Numbering / register metadata.
        $nextAssetNumber = self::DEFAULT_NEXT_NUMBER;
        $lastIssuedLabel = null;
        $seq = $this->pdo->query(
            "SELECT prefix, digits, next_number, last_issued_code, last_issued_at
             FROM asset_sequences
             WHERE series_key = 'AST'
             LIMIT 1"
        )->fetch(PDO::FETCH_ASSOC);
        if (is_array($seq)) {
            $prefix = (string)($seq['prefix'] ?? 'AST');
            $digits = max(1, min(12, (int)($seq['digits'] ?? 6)));
            $nextNum = max(1, (int)($seq['next_number'] ?? 1));
            $nextAssetNumber = $prefix . '-' . str_pad((string)$nextNum, $digits, '0', STR_PAD_LEFT);
            if (is_string($seq['last_issued_code'] ?? null) && $seq['last_issued_code'] !== '') {
                $issuedAt = is_string($seq['last_issued_at'] ?? null) ? AssetDashboardSnapshot::formatEthiopianDateTime($seq['last_issued_at']) : '';
                $lastIssuedLabel = $seq['last_issued_code'] . ($issuedAt !== '' && $issuedAt !== '—' ? ' · ' . $issuedAt : '');
            }
        }

        $firstAsset = $this->pdo->query(
            'SELECT asset_number, acquisition_date_ec, created_at FROM assets ORDER BY id ASC LIMIT 1'
        )->fetch(PDO::FETCH_ASSOC);
        $registerOpenedLabel = null;
        if (is_array($firstAsset) && is_string($firstAsset['asset_number'] ?? null)) {
            $yearSuffix = null;
            if (is_string($firstAsset['acquisition_date_ec'] ?? null) && preg_match('/(\d{4})/', $firstAsset['acquisition_date_ec'], $ym) === 1) {
                $yearSuffix = $ym[1] . ' E.C.';
            } elseif (is_string($firstAsset['created_at'] ?? null)) {
                $yearSuffix = AssetDashboardSnapshot::formatEthiopianYear($firstAsset['created_at']);
            }
            $registerOpenedLabel = $firstAsset['asset_number'] . ($yearSuffix !== null ? ' · ' . $yearSuffix : '');
        }

        // 4. Recent asset activity (filtered by Ethiopian calendar period).
        $cutoff = $this->periodCutoffUtc($period, $now, $ecNow);
        if ($cutoff !== null) {
            $eventStmt = $this->pdo->prepare(
                'SELECT id, event_type, title, asset_number, reference_code, actor_name, amount_cents, occurred_at
                 FROM asset_events
                 WHERE occurred_at >= :cutoff
                 ORDER BY occurred_at DESC, id DESC
                 LIMIT 6'
            );
            $eventStmt->execute(['cutoff' => $cutoff]);
        } else {
            $eventStmt = $this->pdo->query(
                'SELECT id, event_type, title, asset_number, reference_code, actor_name, amount_cents, occurred_at
                 FROM asset_events
                 ORDER BY occurred_at DESC, id DESC
                 LIMIT 6'
            );
        }
        $recentEvents = [];
        foreach ($eventStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $recentEvents[] = [
                'id' => (int)$row['id'],
                'event_type' => (string)$row['event_type'],
                'title' => (string)$row['title'],
                'asset_number' => is_string($row['asset_number'] ?? null) && $row['asset_number'] !== '' ? $row['asset_number'] : null,
                'reference_code' => is_string($row['reference_code'] ?? null) && $row['reference_code'] !== '' ? $row['reference_code'] : null,
                'actor_name' => is_string($row['actor_name'] ?? null) && $row['actor_name'] !== '' ? $row['actor_name'] : null,
                'amount_cents' => $row['amount_cents'] !== null ? (int)$row['amount_cents'] : null,
                'occurred_ec' => AssetDashboardSnapshot::formatEthiopianDateTime(is_string($row['occurred_at'] ?? null) ? $row['occurred_at'] : null),
            ];
        }

        // 5. Pending requests (awaiting decision) & purchase pipeline.
        $pendingCounts = $this->pdo->query(
            "SELECT
                COUNT(*) AS total_pending,
                COALESCE(SUM(CASE WHEN is_urgent = 1 THEN 1 ELSE 0 END), 0) AS urgent_count,
                COALESCE(SUM(CASE WHEN request_type = 'disposal' THEN 1 ELSE 0 END), 0) AS disposal_count,
                COALESCE(SUM(CASE WHEN request_type = 'purchase' THEN 1 ELSE 0 END), 0) AS purchase_count
             FROM asset_requests
             WHERE status = 'pending'"
        )->fetch(PDO::FETCH_ASSOC) ?: [];
        $awaitingCount = max(0, (int)($pendingCounts['total_pending'] ?? 0));
        $urgentCount = max(0, (int)($pendingCounts['urgent_count'] ?? 0));
        $pendingDisposalCount = max(0, (int)($pendingCounts['disposal_count'] ?? 0));
        $pendingPurchaseCount = max(0, (int)($pendingCounts['purchase_count'] ?? 0));

        $reqRows = $this->pdo->query(
            "SELECT id, request_type, reference_code, title, stage_label, amount_cents, is_urgent, submitted_at
             FROM asset_requests
             WHERE status = 'pending'
             ORDER BY is_urgent DESC, submitted_at ASC, id ASC
             LIMIT 4"
        )->fetchAll(PDO::FETCH_ASSOC);
        $awaitingRequests = [];
        foreach ($reqRows as $row) {
            $submitted = is_string($row['submitted_at'] ?? null) ? $row['submitted_at'] : null;
            $awaitingRequests[] = [
                'id' => (int)$row['id'],
                'request_type' => (string)$row['request_type'],
                'reference_code' => (string)$row['reference_code'],
                'title' => (string)$row['title'],
                'stage_label' => is_string($row['stage_label'] ?? null) && $row['stage_label'] !== '' ? $row['stage_label'] : null,
                'amount_cents' => $row['amount_cents'] !== null ? (int)$row['amount_cents'] : null,
                'is_urgent' => (int)($row['is_urgent'] ?? 0) === 1,
                'submitted_ec' => AssetDashboardSnapshot::formatEthiopianDateTime($submitted),
                'age_label' => self::ageLabel($submitted, $now),
            ];
        }

        $awaitingSummary = null;
        if ($awaitingRequests !== []) {
            $parts = [];
            foreach (array_slice($awaitingRequests, 0, 2) as $req) {
                $chunk = $req['reference_code'] . ' ' . $req['request_type'];
                if ($req['amount_cents'] !== null) {
                    $chunk .= ' · ' . AssetDashboardSnapshot::formatMoney($req['amount_cents']) . ' ETB';
                }
                $parts[] = $chunk;
            }
            $awaitingSummary = implode(' · ', $parts);
        }

        $pipeRows = $this->pdo->query(
            "SELECT id, request_type, reference_code, title, summary, status, amount_cents, submitted_at
             FROM asset_requests
             WHERE request_type = 'purchase' AND status IN ('pending', 'approved')
             ORDER BY FIELD(status, 'approved', 'pending'), submitted_at DESC, id DESC
             LIMIT 4"
        )->fetchAll(PDO::FETCH_ASSOC);
        $pipelineAdditions = [];
        foreach ($pipeRows as $row) {
            $pipelineAdditions[] = [
                'id' => (int)$row['id'],
                'request_type' => (string)$row['request_type'],
                'reference_code' => (string)$row['reference_code'],
                'title' => (string)$row['title'],
                'summary' => is_string($row['summary'] ?? null) && $row['summary'] !== '' ? $row['summary'] : null,
                'status' => (string)$row['status'],
                'amount_cents' => $row['amount_cents'] !== null ? (int)$row['amount_cents'] : null,
                'submitted_ec' => AssetDashboardSnapshot::formatEthiopianDateTime(is_string($row['submitted_at'] ?? null) ? $row['submitted_at'] : null),
            ];
        }

        // 6. Needs attention alerts derived strictly from live database counts.
        $attentionItems = [];
        if ($pendingDisposalCount > 0) {
            $dispRef = $this->pdo->query(
                "SELECT reference_code, title, submitted_at FROM asset_requests WHERE status = 'pending' AND request_type = 'disposal' ORDER BY submitted_at ASC LIMIT 1"
            )->fetch(PDO::FETCH_ASSOC);
            $dispLabel = is_array($dispRef) ? ' — ' . $dispRef['reference_code'] : '';
            $attentionItems[] = [
                'tone' => 'warn',
                'icon' => 'alert',
                'title' => $pendingDisposalCount . ($pendingDisposalCount === 1 ? ' disposal request awaiting approval' : ' disposal requests awaiting approval') . $dispLabel,
                'detail' => $retiredCount . ($retiredCount === 1 ? ' retired asset remains' : ' retired assets remain') . ' in the register until disposal is approved.',
            ];
        }
        if ($underRepairCount > 0) {
            $repairAsset = $this->pdo->query(
                "SELECT asset_number, name FROM assets WHERE status = 'under_repair' ORDER BY updated_at DESC LIMIT 1"
            )->fetch(PDO::FETCH_ASSOC);
            $repairSuffix = is_array($repairAsset)
                ? ' — ' . $repairAsset['name'] . ' (' . $repairAsset['asset_number'] . ')'
                : '';
            $attentionItems[] = [
                'tone' => 'info',
                'icon' => 'wrench',
                'title' => $underRepairCount . ($underRepairCount === 1 ? ' asset under repair' : ' assets under repair') . ($underRepairCount === 1 ? $repairSuffix : ''),
                'detail' => $underRepairCount === 1
                    ? 'Marked under repair in the register; review maintenance progress before returning to service.'
                    : 'Most recently updated: ' . (is_array($repairAsset) ? $repairAsset['asset_number'] : 'see asset register') . '.',
            ];
        }
        if ($fullyDepCount > 0) {
            $attentionItems[] = [
                'tone' => 'info',
                'icon' => 'info',
                'title' => $fullyDepCount . ($fullyDepCount === 1 ? ' fully depreciated asset still on the register' : ' fully depreciated assets still on the register'),
                'detail' => $retiredCount > 0
                    ? $retiredCount . ' currently marked retired; retired records stay in the register until disposal is approved.'
                    : 'Review condition and remaining service life during the next asset check.',
            ];
        }

        $pendingInventoryCount = 0;
        if (!empty($options['include_inventory_adjustments']) && $this->tableExists('inventory_adjustments')) {
            $pendingInventoryCount += (int) $this->pdo->query("SELECT COUNT(*) FROM inventory_adjustments WHERE status = 'pending'")->fetchColumn();
        }
        if (!empty($options['include_inventory_stocktakes']) && $this->tableExists('inventory_stocktakes')) {
            $pendingInventoryCount += (int) $this->pdo->query("SELECT COUNT(*) FROM inventory_stocktakes WHERE status = 'submitted'")->fetchColumn();
        }

        $lowStockCount = 0;
        $outOfStockCount = 0;
        if (!empty($options['include_low_stock']) && $this->tableExists('inventory_items')) {
            if ($this->tableExists('inventory_stock_balances')) {
                $stockRow = $this->pdo->query(
                    'SELECT
                        COALESCE(SUM(CASE WHEN COALESCE(b.on_hand, 0) <= 0 THEN 1 ELSE 0 END), 0) AS out_of_stock,
                        COALESCE(SUM(CASE WHEN i.min_stock_qty > 0 AND COALESCE(b.on_hand, 0) > 0 AND COALESCE(b.on_hand, 0) <= i.min_stock_qty THEN 1 ELSE 0 END), 0) AS low_stock
                       FROM inventory_items i
                  LEFT JOIN (
                        SELECT item_id, SUM(on_hand_qty) AS on_hand
                          FROM inventory_stock_balances
                      GROUP BY item_id
                  ) b ON b.item_id = i.id
                      WHERE i.is_active = 1'
                )->fetch(PDO::FETCH_ASSOC) ?: [];
                $outOfStockCount = (int) ($stockRow['out_of_stock'] ?? 0);
                $lowStockCount = (int) ($stockRow['low_stock'] ?? 0);
            }
        }

        if ($outOfStockCount > 0 || $lowStockCount > 0) {
            $parts = [];
            if ($outOfStockCount > 0) {
                $parts[] = $outOfStockCount . ($outOfStockCount === 1 ? ' item out of stock' : ' items out of stock');
            }
            if ($lowStockCount > 0) {
                $parts[] = $lowStockCount . ($lowStockCount === 1 ? ' item below minimum stock' : ' items below minimum stock');
            }
            $attentionItems[] = [
                'tone' => $outOfStockCount > 0 ? 'warn' : 'info',
                'icon' => 'alert',
                'title' => implode(' · ', $parts),
                'detail' => 'Review stock balances in Inventory and initiate a purchase request or replenishment as needed.',
            ];
        }

        return new AssetDashboardSnapshot(
            schemaReady: true,
            period: $period,
            fiscalYearLabel: $fiscalYearLabel,
            generatedEc: $generatedEc,
            totalAssets: $totalAssets,
            inServiceCount: $inServiceCount,
            underRepairCount: $underRepairCount,
            retiredCount: $retiredCount,
            fullyDepreciatedCount: $fullyDepCount,
            totalCostCents: $totalCostCents,
            totalDepreciationCents: $totalDepCents,
            totalNbvCents: $totalNbvCents,
            awaitingCount: $awaitingCount,
            urgentAwaitingCount: $urgentCount,
            pendingDisposalCount: $pendingDisposalCount,
            pendingPurchaseCount: $pendingPurchaseCount,
            awaitingSummary: $awaitingSummary,
            registerOpenedLabel: $registerOpenedLabel,
            lastIssuedLabel: $lastIssuedLabel,
            nextAssetNumber: $nextAssetNumber,
            activeCategoryCount: count($categories),
            categories: $categories,
            recentEvents: $recentEvents,
            awaitingRequests: $awaitingRequests,
            pipelineAdditions: $pipelineAdditions,
            attentionItems: $attentionItems,
            pendingInventoryCount: $pendingInventoryCount,
            lowStockCount: $lowStockCount,
            outOfStockCount: $outOfStockCount,
        );
    }

    private function tableExists(string $table): bool
    {
        $stmt = $this->pdo->prepare(
            'SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t LIMIT 1'
        );
        $stmt->execute([':t' => $table]);
        return $stmt->fetchColumn() !== false;
    }

    /** @param array{year:int,month:int,day:int} $ecNow */
    private function periodCutoffUtc(string $period, DateTimeImmutable $now, array $ecNow): ?string
    {
        if ($period === AssetDashboardSnapshot::PERIOD_ALL) {
            return null;
        }
        $todayStart = $now->setTime(0, 0, 0);
        if ($period === AssetDashboardSnapshot::PERIOD_MONTH) {
            $daysBack = max(0, $ecNow['day'] - 1);
            return $todayStart->sub(new DateInterval('P' . $daysBack . 'D'))->format('Y-m-d H:i:s.u');
        }
        $daysBack = max(0, (($ecNow['month'] - 1) * 30) + ($ecNow['day'] - 1));
        return $todayStart->sub(new DateInterval('P' . $daysBack . 'D'))->format('Y-m-d H:i:s.u');
    }

    private static function ageLabel(?string $utcTimestamp, DateTimeImmutable $now): string
    {
        if ($utcTimestamp === null || trim($utcTimestamp) === '') {
            return '—';
        }
        try {
            $then = new DateTimeImmutable($utcTimestamp, new DateTimeZone('UTC'));
        } catch (\Throwable) {
            return '—';
        }
        $diff = max(0, $now->getTimestamp() - $then->getTimestamp());
        if ($diff < 3600) {
            $mins = max(1, intdiv($diff, 60));
            return $mins . ' min';
        }
        if ($diff < 86400) {
            return intdiv($diff, 3600) . ' h';
        }
        return intdiv($diff, 86400) . ' d';
    }

    private static function isMissingTable(PDOException $error): bool
    {
        return (string)$error->getCode() === '42S02' || (int)($error->errorInfo[1] ?? 0) === 1146;
    }
}
