<?php

declare(strict_types=1);

use App\Modules\Assets\Presentation\Web\AssetWorkspaceContext as Ctx;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\I18n\Translator;
use App\Platform\Money\EtbMoney;

/**
 * Approvals inbox for disposal, maintenance, custody, and purchase requests.
 *
 * @var array<string, int> $summary
 * @var array{items:list<array<string, mixed>>, total:int, page:int, per_page:int, total_pages:int} $result
 * @var string $search
 * @var string $statusFilter
 * @var string $typeFilter
 * @var ?array<string, mixed> $decideRequest
 * @var bool $canDecide
 * @var int $actorId
 * @var array<string, mixed> $formInput
 * @var array<string, string> $errors
 * @var string $todayEc
 * @var ?array{tone:string, message:string} $flash
 * @var string $csrfToken
 * @var string $iconSprite
 * @var callable(mixed): string $e
 */

$t = static fn (string $k, array $p = []): string => Translator::text($k, $p);
$te = static fn (string $k, array $p = []): string => Translator::e($k, $p);
$tm = static fn (string $msg): string => $e(Translator::message($msg));
$currency = $t('common.currency');
$lookup = static function (string $prefix, string $raw, ?string $fallback = null) use ($t): string {
    $key = $prefix . trim($raw);
    $resolved = $t($key);
    return $resolved !== $key ? $resolved : ($fallback ?? $raw);
};
$val = static fn (string $k, mixed $fb = ''): string => (string) (array_key_exists($k, $formInput) ? $formInput[$k] : ($fb ?? ''));
$baseQuery = [
    'q' => $search !== '' ? $search : null,
    'status' => $statusFilter !== 'pending' ? $statusFilter : null,
    'type' => $typeFilter !== '' ? $typeFilter : null,
];
$hasFilters = $search !== '' || $typeFilter !== '' || $statusFilter !== 'pending';
$canViewAssetRequests = (bool) ($canViewAssetRequests ?? true);
$canViewInvAdj = (bool) ($canViewInvAdj ?? false);
$canApproveInvAdj = (bool) ($canApproveInvAdj ?? false);
$canViewInvStk = (bool) ($canViewInvStk ?? false);
$canApproveInvStk = (bool) ($canApproveInvStk ?? false);
$canApproveProcReq = (bool) ($canApproveProcReq ?? false);
$cross = is_array($crossModule ?? null) ? $crossModule : [
    'adjustments_count' => 0,
    'stocktakes_count' => 0,
    'procurement_count' => 0,
    'adjustments' => [],
    'stocktakes' => [],
    'procurement' => [],
];
$invPendingTotal = (int) $cross['adjustments_count'] + (int) $cross['stocktakes_count'];
$crossPendingTotal = $invPendingTotal + (int) $cross['procurement_count'];
$unifiedPendingTotal = ($canViewAssetRequests ? (int) $summary['pending'] : 0) + $crossPendingTotal;
$showCrossQueues = $statusFilter === 'pending' || $statusFilter === 'all' || !$canViewAssetRequests;
?>

<section class="ap-head">
    <div class="ap-head-main">
        <div>
            <h1 class="ap-title"><?= $te('assets.apr_title') ?></h1>
            <p class="ap-subtitle"><?= $te('assets.apr_subtitle') ?></p>
        </div>
    </div>
</section>

<?php if ($flash !== null): ?>
    <div class="ap-flash ap-flash-<?= $e($flash['tone']) ?>" role="status">
        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#<?= $flash['tone'] === 'ok' ? 'check-circle' : 'alert' ?>"></use></svg>
        <div><?= $tm($flash['message']) ?></div>
    </div>
<?php endif; ?>

<?php if ($errors !== []): ?>
    <div class="ap-flash ap-flash-danger" role="alert">
        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#alert"></use></svg>
        <div>
            <ul class="ap-flash-list">
                <?php foreach ($errors as $msg): ?><li><?= $tm((string) $msg) ?></li><?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<?php if ($decideRequest !== null): ?>
    <?php
    $isPending = $decideRequest['status'] === 'pending';
    $isSelf = $decideRequest['requested_by_user_id'] !== null && (int) $decideRequest['requested_by_user_id'] === $actorId;
    $stTone = match ($decideRequest['status']) {
        'pending' => 'warn',
        'approved' => 'ok',
        'rejected' => 'danger',
        default => 'muted',
    };
    ?>
    <section class="ap-card ap-panel-card" aria-label="<?= $e($decideRequest['reference_code']) ?>">
        <header class="ap-card-head">
            <div>
                <h2>
                    <span class="ap-code"><?= $e($decideRequest['reference_code']) ?></span>
                    <?= $e($decideRequest['title']) ?>
                </h2>
                <p>
                    <span class="ap-pill ap-pill-info"><?= $e($lookup('assets.req_type_', (string) $decideRequest['request_type'])) ?></span>
                    · <span class="ap-pill ap-pill-<?= $stTone ?>"><?= $e($lookup('assets.req_status_', (string) $decideRequest['status'])) ?></span>
                    <?php if (!empty($decideRequest['asset_id'])): ?>
                        · <a href="/asset/items/<?= (int) $decideRequest['asset_id'] ?>"><?= $e($decideRequest['asset_number'] . ' · ' . $decideRequest['asset_name']) ?></a>
                    <?php elseif ((string) $decideRequest['request_type'] === 'purchase' && is_string($decideRequest['payload_json'] ?? null)): ?>
                        <?php $decPayload = json_decode((string) $decideRequest['payload_json'], true); ?>
                        <?php if (is_array($decPayload) && !empty($decPayload['purchase_request_id'])): ?>
                            · <a href="/asset/procurement/requests/<?= (int) $decPayload['purchase_request_id'] ?>"><?= $te('assets.apr_view_purchase_request') ?></a>
                        <?php endif; ?>
                    <?php endif; ?>
                </p>
            </div>
            <a class="ap-btn-sm" href="/asset/approvals<?= $e(Ctx::queryString($baseQuery)) ?>"><?= $te('common.close') ?></a>
        </header>
        <div class="ap-card-pad">
            <dl class="ap-dl">
                <div><dt><?= $te('assets.apr_field_requester') ?></dt><dd><?= $e($decideRequest['requested_by_name'] ?? '—') ?></dd></div>
                <div><dt><?= $te('assets.apr_field_submitted') ?></dt><dd><?= $e(EthiopianCalendar::formatUtcTimestamp((string) $decideRequest['submitted_at'], true)) ?></dd></div>
                <?php if (!empty($decideRequest['disposal_method'])): ?>
                    <div><dt><?= $te('assets.field_disposal_method') ?></dt><dd><?= $e($lookup('assets.disp_', (string) $decideRequest['disposal_method'])) ?></dd></div>
                <?php endif; ?>
                <?php if ($decideRequest['amount_cents'] !== null): ?>
                    <div><dt><?= $te('assets.apr_field_amount') ?></dt><dd><?= $e(EtbMoney::ofMinor((int) $decideRequest['amount_cents'])->format()) ?> <?= $e($currency) ?></dd></div>
                <?php endif; ?>
                <?php if ((string) $decideRequest['request_type'] === 'custody' && is_string($decideRequest['payload_json'] ?? null)): ?>
                    <?php $trPayload = json_decode((string) $decideRequest['payload_json'], true); ?>
                    <?php if (is_array($trPayload) && ($trPayload['kind'] ?? null) === 'transfer_approval'): ?>
                        <div>
                            <dt><?= $te('assets.apr_tr_custodian') ?></dt>
                            <dd><?= $e(($trPayload['from_custodian_name'] ?? '—') . ' → ' . ($trPayload['to_custodian_name'] ?? '—')) ?></dd>
                        </div>
                        <div>
                            <dt><?= $te('assets.apr_tr_location') ?></dt>
                            <dd><?= $e(($trPayload['from_location_name'] ?? '—') . ' → ' . ($trPayload['to_location_name'] ?? '—')) ?></dd>
                        </div>
                        <?php if (!empty($trPayload['to_department'])): ?>
                            <div><dt><?= $te('assets.apr_tr_department') ?></dt><dd><?= $e((string) $trPayload['to_department']) ?></dd></div>
                        <?php endif; ?>
                        <?php if (!empty($trPayload['handover_date_ec'])): ?>
                            <div><dt><?= $te('assets.apr_tr_handover') ?></dt><dd><?= $e(EthiopianCalendar::formatStoredDate((string) $trPayload['handover_date_ec'])) ?></dd></div>
                        <?php endif; ?>
                        <?php if (!empty($trPayload['condition_label'])): ?>
                            <div><dt><?= $te('assets.apr_tr_condition') ?></dt><dd><?= $e($lookup('assets.cond_', (string) $trPayload['condition_label'])) ?></dd></div>
                        <?php endif; ?>
                    <?php endif; ?>
                <?php endif; ?>
                <?php if (!empty($decideRequest['reason'])): ?>
                    <div class="ap-dl-span"><dt><?= $te('assets.field_justification') ?></dt><dd><?= nl2br($e($decideRequest['reason']), false) ?></dd></div>
                <?php endif; ?>
                <?php if (!$isPending): ?>
                    <div><dt><?= $te('assets.apr_field_decided_by') ?></dt><dd><?= $e($decideRequest['decided_by_name'] ?? '—') ?></dd></div>
                    <div><dt><?= $te('assets.apr_field_decided_at') ?></dt><dd><?= !empty($decideRequest['decided_at']) ? $e(EthiopianCalendar::formatUtcTimestamp((string) $decideRequest['decided_at'], true)) : '—' ?></dd></div>
                    <?php if (!empty($decideRequest['final_date_ec'])): ?>
                        <div><dt><?= $te('assets.apr_field_final_date') ?></dt><dd><?= $e(EthiopianCalendar::formatStoredDate((string) $decideRequest['final_date_ec'])) ?></dd></div>
                    <?php endif; ?>
                    <?php if (!empty($decideRequest['decision_note'])): ?>
                        <div class="ap-dl-span"><dt><?= $te('assets.apr_field_decision_note') ?></dt><dd><?= nl2br($e($decideRequest['decision_note']), false) ?></dd></div>
                    <?php endif; ?>
                <?php endif; ?>
            </dl>

            <?php if ($isPending && $canDecide): ?>
                <?php if ($isSelf): ?>
                    <div class="ap-flash ap-flash-warn ap-mt-12" role="note">
                        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#info"></use></svg>
                        <div><?= $te('assets.apr_self_notice') ?></div>
                    </div>
                <?php endif; ?>
                <?php if ($decideRequest['request_type'] === 'disposal'): ?>
                    <p class="ap-help ap-mt-12"><?= $te('assets.apr_disposal_retain_note') ?></p>
                <?php endif; ?>

                <form method="post" action="/asset/approvals" class="ap-mt-16 ap-divider-top">
                    <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                    <input type="hidden" name="request_id" value="<?= (int) $decideRequest['id'] ?>">
                    <?php
                    $showApproveBtn = (bool) ($canApprove ?? $canDecide);
                    $showRejectBtn = (bool) ($canReject ?? $canDecide);
                    $showCancelBtn = (bool) ($canCancelSelected ?? $canDecide);
                    ?>
                    <div class="ap-form-grid">
                        <?php if ($decideRequest['request_type'] === 'disposal' && $showApproveBtn): ?>
                            <div class="ap-field">
                                <label class="ap-label" for="a-final-date"><?= $te('assets.apr_field_final_date') ?></label>
                                <?php
                                $dpId = 'a-final-date';
                                $dpName = 'final_date_ec';
                                $dpValue = $val('final_date_ec', $todayEc);
                                $dpRequired = false;
                                $dpPlaceholder = $t('calendar.placeholder');
                                $dpDescribedBy = null;
                                $dpInputClass = 'ap-input ap-input-full';
                                require dirname(__DIR__) . '/components/ethiopian-datepicker.php';
                                ?>
                            </div>
                        <?php endif; ?>
                        <div class="ap-field ap-form-span-2">
                            <label class="ap-label" for="a-note"><?= $te('assets.apr_field_decision_note') ?></label>
                            <textarea id="a-note" name="decision_note" class="ap-textarea ap-textarea-full" maxlength="2000" rows="2" placeholder="<?= $te('assets.apr_ph_decision_note') ?>"><?= $e($val('decision_note', '')) ?></textarea>
                        </div>
                    </div>
                    <div class="ap-actions ap-mt-16">
                        <?php if ($showApproveBtn): ?>
                            <button type="submit" name="decision" value="approve" class="ad-btn ad-btn-primary"><?= $te('assets.apr_btn_approve') ?></button>
                        <?php endif; ?>
                        <?php if ($showRejectBtn): ?>
                            <button type="submit" name="decision" value="reject" class="ad-btn ad-btn-secondary"><?= $te('assets.apr_btn_reject') ?></button>
                        <?php endif; ?>
                        <?php if ($showCancelBtn): ?>
                            <button type="submit" name="decision" value="cancel" class="ap-btn-sm"><?= $te('assets.apr_btn_cancel') ?></button>
                        <?php endif; ?>
                    </div>
                </form>
            <?php endif; ?>
            <?php if ((string) ($decideRequest['request_type'] ?? '') === 'disposal' && !empty($canViewDocuments)): ?>
                <?php
                $docEntityType = 'disposal';
                $docEntityId = (int) $decideRequest['id'];
                $docReturnTo = '/asset/approvals?panel=decide&id=' . (int) $decideRequest['id'];
                $docItems = $disposalDocuments ?? [];
                $docCanUpload = !empty($canUploadDocuments);
                $docCanDelete = !empty($canDeleteDocuments);
                $docLocked = !empty($documentsLocked);
                $docEmbedded = true;
                $docHeadingKey = 'documents.panel_disposal_title';
                require dirname(__DIR__) . '/components/documents-panel.php';
                ?>
            <?php endif; ?>
        </div>
    </section>
<?php endif; ?>

<section class="ap-kpi-band" aria-label="<?= $te('assets.apr_kpi_aria') ?>">
    <div class="ap-kpi-cell ap-kpi-hero">
        <span class="ap-kpi-label"><?= $te('assets.req_status_pending') ?></span>
        <div class="ap-kpi-value"><?= number_format($unifiedPendingTotal) ?></div>
        <span class="ap-kpi-sub">
            <?php if ($canViewAssetRequests): ?>
                <?= $te('assets.urgent_count', ['count' => number_format($summary['urgent_pending'])]) ?>
                <?php if ($invPendingTotal > 0): ?>
                    · <?= $te('assets.apr_kpi_inv_inline', ['count' => number_format($invPendingTotal)]) ?>
                <?php endif; ?>
            <?php else: ?>
                <?= $te('assets.apr_kpi_queue_sub') ?>
            <?php endif; ?>
        </span>
    </div>
    <?php if ($canViewAssetRequests): ?>
        <div class="ap-kpi-cell">
            <span class="ap-kpi-label"><?= $te('assets.apr_kpi_disposal') ?></span>
            <div class="ap-kpi-value"><?= number_format($summary['pending_disposal']) ?></div>
            <span class="ap-kpi-sub"><?= $te('assets.apr_kpi_asset_mix', [
                'mnt' => number_format($summary['pending_maintenance']),
                'tr' => number_format($summary['pending_custody'] ?? 0),
                'pr' => number_format($summary['pending_purchase'] ?? 0),
            ]) ?></span>
        </div>
        <div class="ap-kpi-cell">
            <span class="ap-kpi-label"><?= $te('assets.apr_kpi_inventory') ?></span>
            <div class="ap-kpi-value"><?= number_format($invPendingTotal) ?></div>
            <span class="ap-kpi-sub"><?= $te('assets.apr_kpi_inv_mix', [
                'adj' => number_format((int) $cross['adjustments_count']),
                'stk' => number_format((int) $cross['stocktakes_count']),
            ]) ?></span>
        </div>
        <div class="ap-kpi-cell">
            <span class="ap-kpi-label"><?= $te('assets.req_status_approved') ?></span>
            <div class="ap-kpi-value"><?= number_format($summary['approved']) ?></div>
            <span class="ap-kpi-sub"><?= $te('assets.apr_kpi_decided_sub', [
                'rej' => number_format($summary['rejected']),
                'can' => number_format($summary['cancelled']),
            ]) ?></span>
        </div>
    <?php else: ?>
        <?php if ($canViewInvAdj): ?>
            <div class="ap-kpi-cell">
                <span class="ap-kpi-label"><?= $te('assets.apr_q_adj_title') ?></span>
                <div class="ap-kpi-value"><?= number_format((int) $cross['adjustments_count']) ?></div>
                <span class="ap-kpi-sub"><?= $te('assets.req_status_pending') ?></span>
            </div>
        <?php endif; ?>
        <?php if ($canViewInvStk): ?>
            <div class="ap-kpi-cell">
                <span class="ap-kpi-label"><?= $te('assets.apr_q_stk_title') ?></span>
                <div class="ap-kpi-value"><?= number_format((int) $cross['stocktakes_count']) ?></div>
                <span class="ap-kpi-sub"><?= $te('assets.apr_q_stk_submitted') ?></span>
            </div>
        <?php endif; ?>
        <?php if ($canApproveProcReq): ?>
            <div class="ap-kpi-cell">
                <span class="ap-kpi-label"><?= $te('assets.apr_q_pr_title') ?></span>
                <div class="ap-kpi-value"><?= number_format((int) $cross['procurement_count']) ?></div>
                <span class="ap-kpi-sub"><?= $te('assets.apr_q_pr_submitted') ?></span>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</section>

<?php if (!$canViewAssetRequests): ?>
    <section class="ap-card ap-mb-16" aria-label="<?= $te('assets.apr_list_aria') ?>">
        <div class="ap-toolbar">
            <form method="get" action="/asset/approvals" class="ap-filters">
                <input type="search" name="q" value="<?= $e($search) ?>" placeholder="<?= $te('assets.apr_search_ph') ?>" class="ap-input ap-search-input" aria-label="<?= $te('assets.apr_search_ph') ?>">
                <button type="submit" class="ad-btn ad-btn-secondary"><?= $te('common.apply') ?></button>
                <?php if ($search !== ''): ?>
                    <a class="ap-btn-sm" href="/asset/approvals"><?= $te('assets.apr_btn_clear') ?></a>
                <?php endif; ?>
            </form>
        </div>
    </section>
<?php endif; ?>

<?php if ($canViewAssetRequests): ?>
<section class="ap-card" aria-label="<?= $te('assets.apr_list_aria') ?>">
    <div class="ap-toolbar">
        <form method="get" action="/asset/approvals" class="ap-filters">
            <input type="search" name="q" value="<?= $e($search) ?>" placeholder="<?= $te('assets.apr_search_ph') ?>" class="ap-input ap-search-input" aria-label="<?= $te('assets.apr_search_ph') ?>">
            <select name="status" class="ap-select" aria-label="<?= $te('assets.filter_status_aria') ?>">
                <option value="pending"<?= $statusFilter === 'pending' ? ' selected' : '' ?>><?= $te('assets.req_status_pending') ?></option>
                <option value="approved"<?= $statusFilter === 'approved' ? ' selected' : '' ?>><?= $te('assets.req_status_approved') ?></option>
                <option value="rejected"<?= $statusFilter === 'rejected' ? ' selected' : '' ?>><?= $te('assets.req_status_rejected') ?></option>
                <option value="cancelled"<?= $statusFilter === 'cancelled' ? ' selected' : '' ?>><?= $te('assets.req_status_cancelled') ?></option>
                <option value="all"<?= $statusFilter === 'all' ? ' selected' : '' ?>><?= $te('assets.all_statuses') ?></option>
            </select>
            <select name="type" class="ap-select" aria-label="<?= $te('assets.apr_filter_type') ?>">
                <option value=""><?= $te('assets.apr_all_types') ?></option>
                <option value="disposal"<?= $typeFilter === 'disposal' ? ' selected' : '' ?>><?= $te('assets.req_type_disposal') ?></option>
                <option value="maintenance"<?= $typeFilter === 'maintenance' ? ' selected' : '' ?>><?= $te('assets.req_type_maintenance') ?></option>
                <option value="custody"<?= $typeFilter === 'custody' ? ' selected' : '' ?>><?= $te('assets.req_type_custody') ?></option>
                <option value="purchase"<?= $typeFilter === 'purchase' ? ' selected' : '' ?>><?= $te('assets.req_type_purchase') ?></option>
            </select>
            <button type="submit" class="ad-btn ad-btn-secondary"><?= $te('common.apply') ?></button>
            <?php if ($hasFilters): ?>
                <a class="ap-btn-sm" href="/asset/approvals"><?= $te('common.clear') ?></a>
            <?php endif; ?>
        </form>
    </div>

    <?php if ($result['items'] === []): ?>
        <div class="ap-empty">
            <span class="ap-empty-icon" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#check-square"></use></svg></span>
            <h3><?= $te($statusFilter === 'pending' && !$hasFilters ? 'assets.awaiting_empty_title' : 'assets.apr_empty_filtered_title') ?></h3>
            <p><?= $te($statusFilter === 'pending' && !$hasFilters ? 'assets.awaiting_empty_body' : 'assets.apr_empty_filtered_body') ?></p>
        </div>
    <?php else: ?>
        <div class="ap-table-wrap">
            <table class="ap-table">
                <thead>
                    <tr>
                        <th><?= $te('assets.col_ref') ?></th>
                        <th><?= $te('common.type') ?></th>
                        <th><?= $te('assets.apr_col_request') ?></th>
                        <th><?= $te('assets.apr_field_requester') ?></th>
                        <th class="ap-num"><?= $te('assets.apr_field_amount') ?></th>
                        <th><?= $te('common.status') ?></th>
                        <th><?= $te('common.actions') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($result['items'] as $row): ?>
                        <?php
                        $stTone = match ($row['status']) {
                            'pending' => 'warn',
                            'approved' => 'ok',
                            'rejected' => 'danger',
                            default => 'muted',
                        };
                        ?>
                        <tr>
                            <td>
                                <span class="ap-code"><?= $e($row['reference_code']) ?></span>
                                <div class="ap-item-sub"><?= $e(EthiopianCalendar::formatUtcTimestamp((string) $row['submitted_at'], true)) ?></div>
                            </td>
                            <td>
                                <span class="ap-pill ap-pill-info"><?= $e($lookup('assets.req_type_', (string) $row['request_type'])) ?></span>
                                <?php if ($row['is_urgent'] && $row['status'] === 'pending'): ?>
                                    <div class="ap-item-sub"><span class="ap-pill ap-pill-danger"><?= $te('assets.apr_urgent_badge') ?></span></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <strong><?= $e($row['title']) ?></strong>
                                <?php if (!empty($row['summary'])): ?>
                                    <div class="ap-item-sub"><?= $e($row['summary']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= $e($row['requested_by_name'] ?? '—') ?></td>
                            <td class="ap-num">
                                <?= $row['amount_cents'] !== null ? $e(EtbMoney::ofMinor((int) $row['amount_cents'])->format()) . ' ' . $e($currency) : '—' ?>
                            </td>
                            <td><span class="ap-pill ap-pill-<?= $stTone ?>"><?= $e($lookup('assets.req_status_', (string) $row['status'])) ?></span></td>
                            <td>
                                <a class="ap-btn-sm" href="/asset/approvals<?= $e(Ctx::queryString([...$baseQuery, 'panel' => 'decide', 'id' => (int) $row['id']])) ?>">
                                    <?= $te($row['status'] === 'pending' && $canDecide ? 'assets.apr_btn_review' : 'common.view') ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($result['total_pages'] > 1): ?>
            <div class="ap-pager">
                <span><?= $te('common.page_of', ['page' => $result['page'], 'total' => $result['total_pages']]) ?></span>
                <div class="ap-pager-links">
                    <?php if ($result['page'] > 1): ?>
                        <a class="ap-btn-sm" href="/asset/approvals<?= $e(Ctx::queryString([...$baseQuery, 'page' => $result['page'] - 1])) ?>"><?= $te('common.previous') ?></a>
                    <?php endif; ?>
                    <?php if ($result['page'] < $result['total_pages']): ?>
                        <a class="ap-btn-sm" href="/asset/approvals<?= $e(Ctx::queryString([...$baseQuery, 'page' => $result['page'] + 1])) ?>"><?= $te('common.next') ?></a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($showCrossQueues && $canViewInvAdj && ($cross['adjustments'] !== [] || !$canViewAssetRequests)): ?>
    <section class="ap-card ap-mt-16" aria-labelledby="apr-adj-hdr">
        <header class="ap-card-head">
            <div>
                <h2 id="apr-adj-hdr"><?= $te('assets.apr_q_adj_title') ?></h2>
                <p><?= $te('assets.apr_q_adj_sub') ?></p>
            </div>
            <span class="ap-pill <?= (int) $cross['adjustments_count'] > 0 ? 'ap-pill-warn' : 'ap-pill-muted' ?>"><?= number_format((int) $cross['adjustments_count']) ?></span>
        </header>
        <?php if ($cross['adjustments'] === []): ?>
            <div class="ap-empty">
                <p><?= $te('assets.apr_q_adj_empty') ?></p>
            </div>
        <?php else: ?>
            <div class="ap-table-wrap">
                <table class="ap-table">
                    <thead>
                        <tr>
                            <th><?= $te('assets.apr_col_ref') ?></th>
                            <th><?= $te('assets.apr_col_item') ?></th>
                            <th><?= $te('assets.apr_col_qty') ?></th>
                            <th><?= $te('assets.apr_col_location') ?></th>
                            <th><?= $te('assets.apr_field_requester') ?></th>
                            <th><?= $te('assets.apr_field_submitted') ?></th>
                            <th><?= $te('common.actions') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($cross['adjustments'] as $adj): ?>
                            <?php $isSelfAdj = $canApproveInvAdj && (int) ($adj['requested_by_user_id'] ?? 0) === $actorId; ?>
                            <tr>
                                <td><span class="ap-code"><?= $e($adj['reference_code']) ?></span></td>
                                <td>
                                    <strong><?= $e($adj['item_code']) ?></strong> · <?= $e($adj['item_name']) ?>
                                    <?php if ($isSelfAdj): ?>
                                        <span class="ap-pill ap-pill-warn"><?= $te('assets.apr_self_badge') ?></span>
                                    <?php endif; ?>
                                </td>
                                <td><?= $e(((string) $adj['direction'] === 'decrease' ? '−' : '+') . rtrim(rtrim((string) $adj['entered_qty'], '0'), '.') . ' ' . (string) $adj['entered_unit']) ?></td>
                                <td><?= $e($adj['location_name'] ?? '—') ?></td>
                                <td><?= $e($adj['requested_by_name'] ?? '—') ?></td>
                                <td><?= $e(!empty($adj['submitted_at']) ? EthiopianCalendar::formatUtcTimestamp((string) $adj['submitted_at'], false) : EthiopianCalendar::formatStoredDate((string) ($adj['adjustment_date_ec'] ?? ''))) ?></td>
                                <td>
                                    <a class="ap-btn-sm" href="/asset/inventory/adjustments?decide=<?= (int) $adj['id'] ?>">
                                        <?= $te($canApproveInvAdj ? 'assets.apr_btn_review' : 'assets.apr_btn_view') ?>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php if ($showCrossQueues && $canViewInvStk && ($cross['stocktakes'] !== [] || !$canViewAssetRequests)): ?>
    <section class="ap-card ap-mt-16" aria-labelledby="apr-stk-hdr">
        <header class="ap-card-head">
            <div>
                <h2 id="apr-stk-hdr"><?= $te('assets.apr_q_stk_title') ?></h2>
                <p><?= $te('assets.apr_q_stk_sub') ?></p>
            </div>
            <span class="ap-pill <?= (int) $cross['stocktakes_count'] > 0 ? 'ap-pill-warn' : 'ap-pill-muted' ?>"><?= number_format((int) $cross['stocktakes_count']) ?></span>
        </header>
        <?php if ($cross['stocktakes'] === []): ?>
            <div class="ap-empty">
                <p><?= $te('assets.apr_q_stk_empty') ?></p>
            </div>
        <?php else: ?>
            <div class="ap-table-wrap">
                <table class="ap-table">
                    <thead>
                        <tr>
                            <th><?= $te('assets.apr_col_ref') ?></th>
                            <th><?= $te('assets.apr_col_title') ?></th>
                            <th><?= $te('assets.apr_col_location') ?></th>
                            <th><?= $te('assets.apr_col_count_date') ?></th>
                            <th><?= $te('assets.apr_field_requester') ?></th>
                            <th><?= $te('common.actions') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($cross['stocktakes'] as $stk): ?>
                            <?php $isSelfStk = $canApproveInvStk && (int) ($stk['created_by_user_id'] ?? 0) === $actorId; ?>
                            <tr>
                                <td><span class="ap-code"><?= $e($stk['reference_code']) ?></span></td>
                                <td>
                                    <?= $e($stk['title']) ?>
                                    <?php if ($isSelfStk): ?>
                                        <span class="ap-pill ap-pill-warn"><?= $te('assets.apr_self_badge') ?></span>
                                    <?php endif; ?>
                                </td>
                                <td><?= $e($stk['location_name'] ?? '—') ?></td>
                                <td><?= $e(EthiopianCalendar::formatStoredDate((string) ($stk['count_date_ec'] ?? ''))) ?></td>
                                <td><?= $e($stk['created_by_name'] ?? '—') ?></td>
                                <td>
                                    <a class="ap-btn-sm" href="/asset/inventory/stocktakes?id=<?= (int) $stk['id'] ?>">
                                        <?= $te($canApproveInvStk ? 'assets.apr_btn_review' : 'assets.apr_btn_view') ?>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php if ($showCrossQueues && $canApproveProcReq && ($cross['procurement'] !== [] || !$canViewAssetRequests)): ?>
    <section class="ap-card ap-mt-16" aria-labelledby="apr-pr-hdr">
        <header class="ap-card-head">
            <div>
                <h2 id="apr-pr-hdr"><?= $te('assets.apr_q_pr_title') ?></h2>
                <p><?= $te('assets.apr_q_pr_sub') ?></p>
            </div>
            <span class="ap-pill <?= (int) $cross['procurement_count'] > 0 ? 'ap-pill-warn' : 'ap-pill-muted' ?>"><?= number_format((int) $cross['procurement_count']) ?></span>
        </header>
        <?php if ($cross['procurement'] === []): ?>
            <div class="ap-empty">
                <p><?= $te('assets.apr_q_pr_empty') ?></p>
            </div>
        <?php else: ?>
            <div class="ap-table-wrap">
                <table class="ap-table">
                    <thead>
                        <tr>
                            <th><?= $te('assets.apr_col_ref') ?></th>
                            <th><?= $te('assets.apr_col_title') ?></th>
                            <th><?= $te('assets.apr_tr_department') ?></th>
                            <th><?= $te('assets.apr_field_amount') ?></th>
                            <th><?= $te('assets.apr_field_requester') ?></th>
                            <th><?= $te('common.actions') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($cross['procurement'] as $pr): ?>
                            <?php $isSelfPr = (int) ($pr['requested_by_user_id'] ?? 0) === $actorId; ?>
                            <tr>
                                <td><span class="ap-code"><?= $e($pr['request_number']) ?></span></td>
                                <td>
                                    <?= $e($pr['title']) ?>
                                    <?php if ($isSelfPr): ?>
                                        <span class="ap-pill ap-pill-warn"><?= $te('assets.apr_self_badge') ?></span>
                                    <?php endif; ?>
                                </td>
                                <td><?= $e($pr['requesting_department'] ?? '—') ?></td>
                                <td><?= $e(EtbMoney::ofMinor((int) ($pr['estimated_total_cents'] ?? 0))->format()) ?> <?= $e($currency) ?></td>
                                <td><?= $e($pr['requested_by_name'] ?? '—') ?></td>
                                <td>
                                    <a class="ap-btn-sm" href="/asset/procurement/requests/<?= (int) $pr['id'] ?>">
                                        <?= $te('assets.apr_btn_review') ?>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>
