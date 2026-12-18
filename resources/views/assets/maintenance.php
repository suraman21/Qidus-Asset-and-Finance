<?php

declare(strict_types=1);

use App\Modules\Assets\Domain\MaintenanceWorkflow;
use App\Modules\Assets\Presentation\Web\AssetWorkspaceContext as Ctx;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\I18n\Translator;
use App\Platform\Money\EtbMoney;

/**
 * Maintenance & repair work orders (PRD AST-04).
 *
 * @var array<string, int> $summary
 * @var array{items:list<array<string, mixed>>, total:int, page:int, per_page:int, total_pages:int} $result
 * @var string $search
 * @var string $statusFilter
 * @var string $priorityFilter
 * @var bool $showCreate
 * @var ?array<string, mixed> $manageRecord
 * @var list<array<string, mixed>> $allowedTransitions
 * @var bool $canComplete
 * @var bool $canCreate
 * @var bool $canUpdate
 * @var list<array<string, mixed>> $selectableAssets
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
    'status' => $statusFilter !== '' ? $statusFilter : null,
    'priority' => $priorityFilter !== '' ? $priorityFilter : null,
];
$hasFilters = $search !== '' || $statusFilter !== '' || $priorityFilter !== '';
?>

<section class="ap-head">
    <div class="ap-head-main">
        <div>
            <h1 class="ap-title"><?= $te('assets.mnt_title') ?></h1>
            <p class="ap-subtitle"><?= $te('assets.mnt_subtitle') ?></p>
        </div>
    </div>
    <?php if ($canCreate): ?>
        <div class="ap-actions">
            <a class="ad-btn ad-btn-primary" href="/asset/maintenance?panel=create">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#plus"></use></svg>
                <span><?= $te('assets.mnt_btn_new') ?></span>
            </a>
        </div>
    <?php endif; ?>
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

<?php if ($showCreate): ?>
    <section class="ap-card ap-panel-card" aria-label="<?= $te('assets.mnt_btn_new') ?>">
        <header class="ap-card-head">
            <div>
                <h2><?= $te('assets.mnt_btn_new') ?></h2>
                <p><?= $te('assets.mnt_create_sub') ?></p>
            </div>
            <a class="ap-btn-sm" href="/asset/maintenance"><?= $te('common.cancel') ?></a>
        </header>
        <form method="post" action="/asset/maintenance" class="ap-card-pad">
            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
            <input type="hidden" name="action" value="create">
            <?php if ($val('return_to') !== ''): ?>
                <input type="hidden" name="return_to" value="<?= $e($val('return_to')) ?>">
            <?php endif; ?>
            <div class="ap-form-grid">
                <div class="ap-field">
                    <label class="ap-label" for="m-asset"><?= $te('assets.field_asset') ?> <span class="ap-req">*</span></label>
                    <select id="m-asset" name="asset_id" class="ap-select ap-select-full" required>
                        <option value=""><?= $te('assets.select_asset') ?></option>
                        <?php $selAsset = $val('asset_id'); ?>
                        <?php foreach ($selectableAssets as $a): ?>
                            <option value="<?= (int) $a['id'] ?>"<?= (string) $a['id'] === $selAsset ? ' selected' : '' ?>>
                                <?= $e($a['asset_number'] . ' — ' . $a['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="m-priority"><?= $te('assets.mnt_field_priority') ?> <span class="ap-req">*</span></label>
                    <select id="m-priority" name="priority" class="ap-select ap-select-full" required>
                        <?php $selPri = $val('priority', 'medium'); ?>
                        <?php foreach (MaintenanceWorkflow::PRIORITIES as $pri): ?>
                            <option value="<?= $e($pri) ?>"<?= $selPri === $pri ? ' selected' : '' ?>><?= $e($lookup('assets.mnt_pri_', $pri)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field ap-form-span-2">
                    <label class="ap-label" for="m-title"><?= $te('assets.mnt_field_title') ?> <span class="ap-req">*</span></label>
                    <input id="m-title" type="text" name="title" value="<?= $e($val('title')) ?>" class="ap-input ap-input-full" maxlength="180" placeholder="<?= $te('assets.mnt_ph_title') ?>" required>
                </div>
                <div class="ap-field ap-form-span-2">
                    <label class="ap-label" for="m-desc"><?= $te('assets.mnt_field_problem') ?> <span class="ap-req">*</span></label>
                    <textarea id="m-desc" name="problem_description" class="ap-textarea ap-textarea-full" maxlength="2000" rows="3" placeholder="<?= $te('assets.mnt_ph_problem') ?>" required><?= $e($val('problem_description')) ?></textarea>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="m-provider"><?= $te('assets.mnt_field_provider') ?></label>
                    <input id="m-provider" type="text" name="provider_name" value="<?= $e($val('provider_name')) ?>" class="ap-input ap-input-full" maxlength="160">
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="m-est"><?= $te('assets.mnt_field_est_cost') ?> (<?= $e($currency) ?>)</label>
                    <input id="m-est" type="text" name="estimated_cost" value="<?= $e($val('estimated_cost')) ?>" class="ap-input ap-input-full" inputmode="decimal" placeholder="0.00">
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="m-date"><?= $te('assets.mnt_field_reported_date') ?> <span class="ap-req">*</span></label>
                    <?php
                    $dpId = 'm-date';
                    $dpName = 'reported_date_ec';
                    $dpValue = $val('reported_date_ec', $todayEc);
                    $dpRequired = true;
                    $dpPlaceholder = $t('calendar.placeholder');
                    $dpDescribedBy = null;
                    $dpInputClass = 'ap-input ap-input-full';
                    require dirname(__DIR__) . '/components/ethiopian-datepicker.php';
                    ?>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="m-fin"><?= $te('assets.mnt_field_finance_ref') ?></label>
                    <input id="m-fin" type="text" name="finance_reference" value="<?= $e($val('finance_reference')) ?>" class="ap-input ap-input-full" maxlength="40" placeholder="EXP-000001">
                </div>
                <div class="ap-field ap-form-span-2">
                    <?php $isApprovalLocked = !empty($enforceMaintenanceApproval); ?>
                    <label class="ap-check-row<?= $isApprovalLocked ? ' ap-check-locked' : '' ?>">
                        <?php if ($isApprovalLocked): ?>
                            <input type="hidden" name="request_approval" value="1">
                            <input type="checkbox" value="1" checked disabled>
                        <?php else: ?>
                            <input type="checkbox" name="request_approval" value="1"<?= !empty($formInput['request_approval']) ? ' checked' : '' ?>>
                        <?php endif; ?>
                        <span>
                            <strong><?= $te('assets.mnt_check_approval_title') ?></strong>
                            <?php if ($isApprovalLocked): ?>
                                <span class="ap-pill ap-pill-warn"><?= $te('assets.mnt_check_approval_enforced') ?></span>
                            <?php endif; ?>
                            — <?= $te($isApprovalLocked ? 'assets.mnt_check_approval_enforced_desc' : 'assets.mnt_check_approval_desc') ?>
                        </span>
                    </label>
                </div>
            </div>
            <div class="ap-actions ap-mt-16">
                <button type="submit" class="ad-btn ad-btn-primary"><?= $te('assets.mnt_btn_submit') ?></button>
                <a class="ad-btn ad-btn-secondary" href="/asset/maintenance"><?= $te('common.cancel') ?></a>
            </div>
        </form>
    </section>
<?php elseif ($manageRecord !== null): ?>
    <?php
    $stMeta = MaintenanceWorkflow::statusMeta((string) $manageRecord['status']);
    $priMeta = MaintenanceWorkflow::priorityMeta((string) $manageRecord['priority']);
    $estFmt = $manageRecord['estimated_cost_cents'] !== null ? EtbMoney::ofMinor((int) $manageRecord['estimated_cost_cents'])->formatInput() : '';
    $actFmt = $manageRecord['actual_cost_cents'] !== null ? EtbMoney::ofMinor((int) $manageRecord['actual_cost_cents'])->formatInput() : '';
    ?>
    <section class="ap-card ap-panel-card" aria-label="<?= $e($manageRecord['reference_code']) ?>">
        <header class="ap-card-head">
            <div>
                <h2>
                    <span class="ap-code"><?= $e($manageRecord['reference_code']) ?></span>
                    <?= $e($manageRecord['title']) ?>
                </h2>
                <p>
                    <a href="/asset/items/<?= (int) $manageRecord['asset_id'] ?>?tab=maintenance"><?= $e($manageRecord['asset_number'] . ' · ' . $manageRecord['asset_name']) ?></a>
                    · <span class="ap-pill ap-pill-<?= $e($stMeta['tone']) ?>"><?= $e($lookup('assets.mnt_status_', (string) $manageRecord['status'])) ?></span>
                    · <span class="ap-pill ap-pill-<?= $e($priMeta['tone']) ?>"><?= $e($lookup('assets.mnt_pri_', (string) $manageRecord['priority'])) ?></span>
                </p>
            </div>
            <a class="ap-btn-sm" href="/asset/maintenance"><?= $te('common.close') ?></a>
        </header>
        <div class="ap-card-pad">
            <dl class="ap-dl">
                <div class="ap-dl-span"><dt><?= $te('assets.mnt_field_problem') ?></dt><dd><?= nl2br($e($manageRecord['problem_description']), false) ?></dd></div>
                <div><dt><?= $te('assets.mnt_field_reported_date') ?></dt><dd><?= $e(EthiopianCalendar::formatStoredDate((string) $manageRecord['reported_date_ec'])) ?></dd></div>
                <div><dt><?= $te('assets.mnt_field_reporter') ?></dt><dd><?= $e($manageRecord['reported_by_name']) ?></dd></div>
                <div><dt><?= $te('assets.mnt_field_provider') ?></dt><dd><?= $e($manageRecord['provider_name'] ?? '—') ?></dd></div>
                <div><dt><?= $te('assets.mnt_field_finance_ref') ?></dt><dd><?= $e($manageRecord['finance_reference'] ?? '—') ?></dd></div>
                <?php if (!empty($manageRecord['completed_date_ec'])): ?>
                    <div><dt><?= $te('assets.mnt_field_completed_date') ?></dt><dd><?= $e(EthiopianCalendar::formatStoredDate((string) $manageRecord['completed_date_ec'])) ?></dd></div>
                <?php endif; ?>
                <?php if (!empty($manageRecord['resolution_notes'])): ?>
                    <div class="ap-dl-span"><dt><?= $te('assets.mnt_field_notes') ?></dt><dd><?= nl2br($e($manageRecord['resolution_notes']), false) ?></dd></div>
                <?php endif; ?>
            </dl>

            <?php if ($canUpdate && $allowedTransitions !== []): ?>
                <form method="post" action="/asset/maintenance" class="ap-mt-16 ap-divider-top">
                    <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                    <input type="hidden" name="action" value="transition">
                    <input type="hidden" name="record_id" value="<?= (int) $manageRecord['id'] ?>">
                    <div class="ap-form-grid">
                        <div class="ap-field">
                            <label class="ap-label" for="mu-tr"><?= $te('assets.mnt_field_transition') ?> <span class="ap-req">*</span></label>
                            <select id="mu-tr" name="transition" class="ap-select ap-select-full" required>
                                <?php $selTr = $val('transition', $allowedTransitions[0]['name']); ?>
                                <?php foreach ($allowedTransitions as $tr): ?>
                                    <option value="<?= $e($tr['name']) ?>"<?= $selTr === $tr['name'] ? ' selected' : '' ?>><?= $e($lookup('assets.mnt_tr_', (string) $tr['name'])) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="ap-field">
                            <label class="ap-label" for="mu-provider"><?= $te('assets.mnt_field_provider') ?></label>
                            <input id="mu-provider" type="text" name="provider_name" value="<?= $e($val('provider_name', $manageRecord['provider_name'] ?? '')) ?>" class="ap-input ap-input-full" maxlength="160">
                        </div>
                        <div class="ap-field">
                            <label class="ap-label" for="mu-est"><?= $te('assets.mnt_field_est_cost') ?> (<?= $e($currency) ?>)</label>
                            <input id="mu-est" type="text" name="estimated_cost" value="<?= $e($val('estimated_cost', $estFmt)) ?>" class="ap-input ap-input-full" inputmode="decimal">
                        </div>
                        <div class="ap-field">
                            <label class="ap-label" for="mu-act"><?= $te('assets.mnt_field_act_cost') ?> (<?= $e($currency) ?>)</label>
                            <input id="mu-act" type="text" name="actual_cost" value="<?= $e($val('actual_cost', $actFmt)) ?>" class="ap-input ap-input-full" inputmode="decimal">
                        </div>
                        <div class="ap-field">
                            <label class="ap-label" for="mu-fin"><?= $te('assets.mnt_field_finance_ref') ?></label>
                            <input id="mu-fin" type="text" name="finance_reference" value="<?= $e($val('finance_reference', $manageRecord['finance_reference'] ?? '')) ?>" class="ap-input ap-input-full" maxlength="40">
                        </div>
                        <?php if ($canComplete): ?>
                            <div class="ap-field">
                                <label class="ap-label" for="mu-comp-date"><?= $te('assets.mnt_field_completed_date') ?></label>
                                <?php
                                $dpId = 'mu-comp-date';
                                $dpName = 'completed_date_ec';
                                $dpValue = $val('completed_date_ec', $manageRecord['completed_date_ec'] ?? $todayEc);
                                $dpRequired = false;
                                $dpPlaceholder = $t('calendar.placeholder');
                                $dpDescribedBy = null;
                                $dpInputClass = 'ap-input ap-input-full';
                                require dirname(__DIR__) . '/components/ethiopian-datepicker.php';
                                ?>
                            </div>
                        <?php endif; ?>
                        <div class="ap-field ap-form-span-2">
                            <label class="ap-label" for="mu-note"><?= $te('assets.mnt_field_update_note') ?></label>
                            <textarea id="mu-note" name="resolution_notes" class="ap-textarea ap-textarea-full" maxlength="2000" rows="2" placeholder="<?= $te('assets.mnt_ph_update_note') ?>"><?= $e($val('resolution_notes', '')) ?></textarea>
                        </div>
                        <div class="ap-field ap-form-span-2">
                            <input type="hidden" name="sync_asset_status" value="0">
                            <label class="ap-check-row">
                                <input type="checkbox" name="sync_asset_status" value="1" checked>
                                <span><?= $te('assets.mnt_check_sync_status') ?></span>
                            </label>
                        </div>
                    </div>
                    <div class="ap-actions ap-mt-16">
                        <button type="submit" class="ad-btn ad-btn-primary"><?= $te('assets.mnt_btn_apply_tr') ?></button>
                        <a class="ad-btn ad-btn-secondary" href="/asset/maintenance"><?= $te('common.cancel') ?></a>
                    </div>
                </form>
            <?php endif; ?>
            <?php if (!empty($canViewDocuments)): ?>
                <?php
                $docEntityType = 'maintenance';
                $docEntityId = (int) $manageRecord['id'];
                $docReturnTo = '/asset/maintenance?panel=manage&id=' . (int) $manageRecord['id'];
                $docItems = $manageDocuments ?? [];
                $docCanUpload = !empty($canUploadDocuments);
                $docCanDelete = !empty($canDeleteDocuments);
                $docEmbedded = true;
                require dirname(__DIR__) . '/components/documents-panel.php';
                ?>
            <?php endif; ?>
        </div>
    </section>
<?php endif; ?>

<section class="ap-kpi-band" aria-label="<?= $te('assets.mnt_kpi_aria') ?>">
    <div class="ap-kpi-cell ap-kpi-hero">
        <span class="ap-kpi-label"><?= $te('assets.mnt_kpi_open') ?></span>
        <div class="ap-kpi-value"><?= number_format($summary['open']) ?></div>
        <span class="ap-kpi-sub"><?= $te('assets.mnt_kpi_critical_sub', ['count' => number_format($summary['critical_open'])]) ?></span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('assets.mnt_status_in_progress') ?></span>
        <div class="ap-kpi-value"><?= number_format($summary['in_progress']) ?></div>
        <span class="ap-kpi-sub"><?= $te('assets.mnt_kpi_parts_sub', ['count' => number_format($summary['waiting_for_parts'])]) ?></span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('assets.mnt_status_completed') ?></span>
        <div class="ap-kpi-value"><?= number_format($summary['completed']) ?></div>
        <span class="ap-kpi-sub"><?= $te('assets.mnt_kpi_total_sub', ['count' => number_format($summary['total'])]) ?></span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('assets.mnt_kpi_spend') ?></span>
        <div class="ap-kpi-value"><?= $e(EtbMoney::ofMinor($summary['total_actual_cost_cents'])->format()) ?><span class="ap-kpi-unit"><?= $e($currency) ?></span></div>
        <span class="ap-kpi-sub"><?= $te('assets.mnt_kpi_est_sub', ['amount' => EtbMoney::ofMinor($summary['total_estimated_open_cents'])->format() . ' ' . $currency]) ?></span>
    </div>
</section>

<section class="ap-card" aria-label="<?= $te('assets.mnt_list_aria') ?>">
    <div class="ap-toolbar">
        <form method="get" action="/asset/maintenance" class="ap-filters">
            <input type="search" name="q" value="<?= $e($search) ?>" placeholder="<?= $te('assets.mnt_search_ph') ?>" class="ap-input ap-search-input" aria-label="<?= $te('assets.mnt_search_ph') ?>">
            <select name="status" class="ap-select" aria-label="<?= $te('assets.filter_status_aria') ?>">
                <option value=""><?= $te('assets.all_statuses') ?></option>
                <option value="open"<?= $statusFilter === 'open' ? ' selected' : '' ?>><?= $te('assets.mnt_filter_open') ?></option>
                <?php foreach (MaintenanceWorkflow::STATUSES as $st): ?>
                    <option value="<?= $e($st) ?>"<?= $statusFilter === $st ? ' selected' : '' ?>><?= $e($lookup('assets.mnt_status_', $st)) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="priority" class="ap-select" aria-label="<?= $te('assets.mnt_filter_priority') ?>">
                <option value=""><?= $te('assets.mnt_all_priorities') ?></option>
                <?php foreach (MaintenanceWorkflow::PRIORITIES as $pri): ?>
                    <option value="<?= $e($pri) ?>"<?= $priorityFilter === $pri ? ' selected' : '' ?>><?= $e($lookup('assets.mnt_pri_', $pri)) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="ad-btn ad-btn-secondary"><?= $te('common.apply') ?></button>
            <?php if ($hasFilters): ?>
                <a class="ap-btn-sm" href="/asset/maintenance"><?= $te('common.clear') ?></a>
            <?php endif; ?>
        </form>
    </div>

    <?php if ($result['items'] === []): ?>
        <div class="ap-empty">
            <span class="ap-empty-icon" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#wrench"></use></svg></span>
            <h3><?= $te($hasFilters ? 'assets.mnt_empty_filtered_title' : 'assets.mnt_empty_title') ?></h3>
            <p><?= $te($hasFilters ? 'assets.mnt_empty_filtered_body' : 'assets.mnt_empty_body') ?></p>
        </div>
    <?php else: ?>
        <div class="ap-table-wrap">
            <table class="ap-table">
                <thead>
                    <tr>
                        <th><?= $te('assets.col_ref') ?></th>
                        <th><?= $te('assets.col_asset') ?></th>
                        <th><?= $te('assets.mnt_col_work') ?></th>
                        <th><?= $te('assets.mnt_field_priority') ?></th>
                        <th><?= $te('common.status') ?></th>
                        <th class="ap-num"><?= $te('assets.mnt_col_cost') ?></th>
                        <th><?= $te('common.actions') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($result['items'] as $row): ?>
                        <?php
                        $stMeta = MaintenanceWorkflow::statusMeta((string) $row['status']);
                        $priMeta = MaintenanceWorkflow::priorityMeta((string) $row['priority']);
                        $costCents = $row['actual_cost_cents'] ?? $row['estimated_cost_cents'];
                        ?>
                        <tr>
                            <td>
                                <span class="ap-code"><?= $e($row['reference_code']) ?></span>
                                <div class="ap-item-sub"><?= $e(EthiopianCalendar::formatStoredDate((string) $row['reported_date_ec'])) ?></div>
                            </td>
                            <td>
                                <a class="ap-code-link" href="/asset/items/<?= (int) $row['asset_id'] ?>?tab=maintenance">
                                    <strong><?= $e($row['asset_name']) ?></strong>
                                </a>
                                <div class="ap-item-sub"><?= $e($row['asset_number']) ?></div>
                            </td>
                            <td>
                                <strong><?= $e($row['title']) ?></strong>
                                <?php if (!empty($row['provider_name'])): ?>
                                    <div class="ap-item-sub"><?= $e($row['provider_name']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><span class="ap-pill ap-pill-<?= $e($priMeta['tone']) ?>"><?= $e($lookup('assets.mnt_pri_', (string) $row['priority'])) ?></span></td>
                            <td><span class="ap-pill ap-pill-<?= $e($stMeta['tone']) ?>"><?= $e($lookup('assets.mnt_status_', (string) $row['status'])) ?></span></td>
                            <td class="ap-num">
                                <?php if ($costCents !== null): ?>
                                    <?= $e(EtbMoney::ofMinor((int) $costCents)->format()) ?> <?= $e($currency) ?>
                                    <div class="ap-item-sub"><?= $te($row['actual_cost_cents'] !== null ? 'assets.mnt_cost_actual' : 'assets.mnt_cost_est') ?></div>
                                <?php else: ?>
                                    —
                                <?php endif; ?>
                            </td>
                            <td>
                                <a class="ap-btn-sm" href="/asset/maintenance?panel=manage&amp;id=<?= (int) $row['id'] ?>">
                                    <?= $te(in_array($row['status'], MaintenanceWorkflow::OPEN_STATUSES, true) && $canUpdate ? 'assets.mnt_btn_manage' : 'common.view') ?>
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
                        <a class="ap-btn-sm" href="/asset/maintenance<?= $e(Ctx::queryString([...$baseQuery, 'page' => $result['page'] - 1])) ?>"><?= $te('common.previous') ?></a>
                    <?php endif; ?>
                    <?php if ($result['page'] < $result['total_pages']): ?>
                        <a class="ap-btn-sm" href="/asset/maintenance<?= $e(Ctx::queryString([...$baseQuery, 'page' => $result['page'] + 1])) ?>"><?= $te('common.next') ?></a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</section>
