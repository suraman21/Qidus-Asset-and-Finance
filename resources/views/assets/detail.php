<?php

declare(strict_types=1);

use App\Modules\Assets\Application\DTOs\AssetDashboardSnapshot as Snap;
use App\Modules\Assets\Domain\AssetStatusWorkflow;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\Money\EtbMoney;

/**
 * A-04 Asset Details view.
 *
 * @var array<string, mixed> $asset
 * @var array<string, int> $metrics
 * @var ?string $endDateEc
 * @var list<array<string, mixed>> $events
 * @var list<array<string, mixed>> $requests
 * @var list<array<string, mixed>> $auditRows
 * @var list<array<string, mixed>> $allowedTransitions
 * @var list<string> $disposalMethods
 * @var bool $hasPendingDisposal
 * @var bool $canEdit
 * @var bool $canTransition
 * @var bool $canDispose
 * @var list<array<string, mixed>> $categories
 * @var list<array<string, mixed>> $locations
 * @var string $tab
 * @var string $panel
 * @var array<string, string> $errors
 * @var array<string, mixed> $formInput
 * @var string $qrPayload
 * @var string $createdEc
 * @var ?array{tone:string, message:string} $flash
 * @var string $csrfToken
 * @var string $iconSprite
 * @var callable(mixed): string $e
 */

$assetId = (int) $asset['id'];
$statusMeta = AssetStatusWorkflow::meta((string) $asset['status']);
$depPct = $metrics['depreciated_percent'];
$val = static fn (string $key, mixed $fallback): string => (string) (array_key_exists($key, $formInput) ? $formInput[$key] : ($fallback ?? ''));
?>

<section class="ap-head">
    <div class="ap-head-main">
        <a class="ap-back-btn" href="/asset/register" aria-label="Back to asset register">
            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#arrow-left"></use></svg>
        </a>
        <div>
            <div class="ap-title-row">
                <h1 class="ap-title"><?= $e($asset['name']) ?></h1>
                <span class="ap-code"><?= $e($asset['asset_number']) ?></span>
                <span class="ap-pill ap-pill-<?= $e($statusMeta['tone']) ?>"><?= $e($statusMeta['label']) ?></span>
                <?php if ($asset['is_legacy']): ?>
                    <span class="ap-pill ap-pill-info">Legacy</span>
                <?php endif; ?>
            </div>
            <p class="ap-subtitle">
                <span class="ap-cat-tag">
                    <span class="ap-cat-dot <?= $e(Snap::colorClass((int) $asset['category_color'])) ?>" aria-hidden="true"></span>
                    <?= $e($asset['category_name']) ?>
                </span>
                · Entered <?= $e($createdEc) ?>
                <?php if (!empty($asset['created_by_name'])): ?> by <?= $e($asset['created_by_name']) ?><?php endif; ?>
            </p>
        </div>
    </div>
    <div class="ap-actions">
        <a class="ad-btn ad-btn-secondary" href="/asset/items/<?= $assetId ?>/label">
            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#printer"></use></svg>
            <span>Print label</span>
        </a>
        <?php if ($canEdit): ?>
            <a class="ad-btn ad-btn-secondary" href="/asset/items/<?= $assetId ?>?panel=edit">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#edit"></use></svg>
                <span>Edit details</span>
            </a>
        <?php endif; ?>
        <?php if ($canTransition && $allowedTransitions !== []): ?>
            <a class="ad-btn ad-btn-primary" href="/asset/items/<?= $assetId ?>?panel=status">Change status</a>
        <?php endif; ?>
    </div>
</section>

<?php if ($flash !== null): ?>
    <div class="ap-flash ap-flash-<?= $e($flash['tone']) ?>" role="status">
        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#<?= $flash['tone'] === 'ok' ? 'check-circle' : 'alert' ?>"></use></svg>
        <div><?= $e($flash['message']) ?></div>
    </div>
<?php endif; ?>

<?php if ($errors !== []): ?>
    <div class="ap-flash ap-flash-danger" role="alert">
        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#alert"></use></svg>
        <div>
            <ul class="ap-flash-list">
                <?php foreach ($errors as $msg): ?>
                    <li><?= $e($msg) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<section class="ap-kpi-band" aria-label="Asset valuation summary">
    <div class="ap-kpi-cell ap-kpi-hero">
        <span class="ap-kpi-label">Net book value</span>
        <div class="ap-kpi-value">
            <?= $e(EtbMoney::ofMinor($metrics['nbv_cents'])->format()) ?><span class="ap-kpi-unit">ETB</span>
        </div>
        <span class="ap-kpi-sub"><?= $depPct ?>% of depreciable cost recorded</span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label">Acquisition cost</span>
        <div class="ap-kpi-value">
            <?= $e(EtbMoney::ofMinor((int) $asset['acquisition_cost_cents'])->format()) ?><span class="ap-kpi-unit">ETB</span>
        </div>
        <span class="ap-kpi-sub">Acquired <?= $e(EthiopianCalendar::formatStoredDate($asset['acquisition_date_ec'])) ?></span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label">Accumulated depreciation</span>
        <div class="ap-kpi-value">
            <?= $e(EtbMoney::ofMinor((int) $asset['accumulated_depreciation_cents'])->format()) ?><span class="ap-kpi-unit">ETB</span>
        </div>
        <span class="ap-kpi-sub">Residual <?= $e(EtbMoney::ofMinor((int) $asset['residual_value_cents'])->format()) ?> ETB</span>
    </div>
    <div class="ap-kpi-cell ap-kpi-actions">
        <div class="ap-kpi-action-row">
            <a class="ap-btn-sm ap-btn-block" href="/asset/items/<?= $assetId ?>/label">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#qr-code"></use></svg>
                <span>QR label</span>
            </a>
            <?php if ($canEdit): ?>
                <a class="ap-btn-sm ap-btn-block" href="/asset/items/<?= $assetId ?>?panel=edit">Edit</a>
            <?php endif; ?>
        </div>
        <?php if ($canDispose): ?>
            <a class="ap-btn-sm ap-btn-danger ap-btn-block" href="/asset/items/<?= $assetId ?>?panel=dispose">Request disposal</a>
        <?php elseif ($hasPendingDisposal): ?>
            <span class="ap-pill ap-pill-warn">Disposal request pending</span>
        <?php endif; ?>
    </div>
</section>

<!-- Inline action panels (strict CSP, zero JS modals) -->
<?php if ($panel === 'edit' && $canEdit): ?>
    <section class="ap-card ap-panel-card" aria-label="Edit asset details">
        <header class="ap-card-head">
            <div>
                <h2>Edit asset details</h2>
                <p>Acquisition cost and permanent code cannot be overwritten directly; every change is logged.</p>
            </div>
            <a class="ap-btn-sm" href="/asset/items/<?= $assetId ?>">Cancel</a>
        </header>
        <form method="post" action="/asset/items/<?= $assetId ?>" class="ap-card-pad">
            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
            <input type="hidden" name="action" value="update">
            <div class="ap-form-grid">
                <div class="ap-field ap-form-span-2">
                    <label class="ap-label" for="e-name">Asset name <span class="ap-req">*</span></label>
                    <input id="e-name" type="text" name="name" value="<?= $e($val('name', $asset['name'])) ?>" class="ap-input ap-input-full" maxlength="180" required>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="e-cat">Category <span class="ap-req">*</span></label>
                    <select id="e-cat" name="category_id" class="ap-select ap-select-full" required>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= (int) $cat['id'] ?>"<?= (string) $val('category_id', $asset['category_id']) === (string) $cat['id'] ? ' selected' : '' ?>>
                                <?= $e($cat['name']) ?><?= !$cat['is_active'] ? ' (inactive)' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="e-loc">Location</label>
                    <select id="e-loc" name="location_id" class="ap-select ap-select-full">
                        <option value="">Unassigned</option>
                        <?php foreach ($locations as $loc): ?>
                            <option value="<?= (int) $loc['id'] ?>"<?= (string) $val('location_id', $asset['location_id'] ?? '') === (string) $loc['id'] ? ' selected' : '' ?>>
                                <?= $e($loc['name']) ?><?= !$loc['is_active'] ? ' (inactive)' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="e-cust">Custodian name</label>
                    <input id="e-cust" type="text" name="custodian_name" value="<?= $e($val('custodian_name', $asset['custodian_name'])) ?>" class="ap-input ap-input-full" maxlength="160">
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="e-cond">Condition</label>
                    <select id="e-cond" name="condition_label" class="ap-select ap-select-full">
                        <?php foreach (['', 'New', 'Good', 'Fair', 'Worn', 'Damaged'] as $c): ?>
                            <option value="<?= $e($c) ?>"<?= $val('condition_label', $asset['condition_label']) === $c ? ' selected' : '' ?>><?= $e($c !== '' ? $c : '—') ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="e-brand">Brand</label>
                    <input id="e-brand" type="text" name="brand" value="<?= $e($val('brand', $asset['brand'])) ?>" class="ap-input ap-input-full" maxlength="120">
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="e-model">Model</label>
                    <input id="e-model" type="text" name="model" value="<?= $e($val('model', $asset['model'])) ?>" class="ap-input ap-input-full" maxlength="120">
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="e-serial">Serial number</label>
                    <input id="e-serial" type="text" name="serial_number" value="<?= $e($val('serial_number', $asset['serial_number'])) ?>" class="ap-input ap-input-full" maxlength="120">
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="e-supplier">Supplier / donor</label>
                    <input id="e-supplier" type="text" name="supplier_name" value="<?= $e($val('supplier_name', $asset['supplier_name'])) ?>" class="ap-input ap-input-full" maxlength="160">
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="e-warranty">Warranty expiry (E.C.)</label>
                    <input id="e-warranty" type="text" name="warranty_expiry_ec" value="<?= $e($val('warranty_expiry_ec', $asset['warranty_expiry_ec'])) ?>" placeholder="DD/MM/YYYY" class="ap-input ap-input-full">
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="e-life">Useful life (months)</label>
                    <input id="e-life" type="number" name="useful_life_months" value="<?= $e($val('useful_life_months', $asset['useful_life_months'])) ?>" min="1" max="1200" class="ap-input ap-input-full">
                </div>
                <div class="ap-field ap-form-span-2">
                    <label class="ap-label" for="e-notes">Notes</label>
                    <textarea id="e-notes" name="notes" class="ap-textarea ap-textarea-full" maxlength="2000"><?= $e($val('notes', $asset['notes'])) ?></textarea>
                </div>
            </div>
            <div class="ap-actions ap-mt-16">
                <button type="submit" class="ad-btn ad-btn-primary">Save changes</button>
                <a class="ad-btn ad-btn-secondary" href="/asset/items/<?= $assetId ?>">Cancel</a>
            </div>
        </form>
    </section>
<?php elseif ($panel === 'status' && $canTransition && $allowedTransitions !== []): ?>
    <section class="ap-card ap-panel-card" aria-label="Change asset status">
        <header class="ap-card-head">
            <div>
                <h2>Change asset status</h2>
                <p>Controlled lifecycle transition from <strong><?= $e($statusMeta['label']) ?></strong> (enforced by state machine).</p>
            </div>
            <a class="ap-btn-sm" href="/asset/items/<?= $assetId ?>">Cancel</a>
        </header>
        <form method="post" action="/asset/items/<?= $assetId ?>" class="ap-card-pad">
            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
            <input type="hidden" name="action" value="transition">
            <div class="ap-form-grid">
                <div class="ap-field">
                    <label class="ap-label" for="s-tr">Transition <span class="ap-req">*</span></label>
                    <select id="s-tr" name="transition" class="ap-select ap-select-full" required>
                        <?php foreach ($allowedTransitions as $tr): ?>
                            <option value="<?= $e($tr['name']) ?>"<?= $val('transition', '') === $tr['name'] ? ' selected' : '' ?>>
                                <?= $e($tr['label']) ?><?= $tr['requires_note'] ? ' (reason required)' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field ap-form-span-2">
                    <label class="ap-label" for="s-note">Reason / note</label>
                    <textarea id="s-note" name="note" class="ap-textarea ap-textarea-full" maxlength="500" placeholder="Explain why the asset status is changing…"><?= $e($val('note', '')) ?></textarea>
                </div>
            </div>
            <div class="ap-actions ap-mt-16">
                <button type="submit" class="ad-btn ad-btn-primary">Confirm status change</button>
                <a class="ad-btn ad-btn-secondary" href="/asset/items/<?= $assetId ?>">Cancel</a>
            </div>
        </form>
    </section>
<?php elseif ($panel === 'dispose' && $canDispose): ?>
    <section class="ap-card ap-panel-card" aria-label="Request asset disposal">
        <header class="ap-card-head">
            <div>
                <h2>Request asset disposal</h2>
                <p>Creates a pending disposal request with a permanent <code>DSP-</code> code. The asset record stays archived even after disposal.</p>
            </div>
            <a class="ap-btn-sm" href="/asset/items/<?= $assetId ?>">Cancel</a>
        </header>
        <form method="post" action="/asset/items/<?= $assetId ?>" class="ap-card-pad">
            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
            <input type="hidden" name="action" value="request_disposal">
            <div class="ap-form-grid">
                <div class="ap-field">
                    <label class="ap-label" for="d-method">Disposal method <span class="ap-req">*</span></label>
                    <select id="d-method" name="disposal_method" class="ap-select ap-select-full" required>
                        <option value="">Select method…</option>
                        <?php foreach ($disposalMethods as $m): ?>
                            <option value="<?= $e($m) ?>"<?= $val('disposal_method', '') === $m ? ' selected' : '' ?>><?= $e($m) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field ap-form-span-2">
                    <label class="ap-label" for="d-reason">Justification <span class="ap-req">*</span></label>
                    <textarea id="d-reason" name="reason" class="ap-textarea ap-textarea-full" maxlength="2000" required placeholder="Describe why this asset should be disposed (minimum 10 characters)…"><?= $e($val('reason', '')) ?></textarea>
                </div>
            </div>
            <div class="ap-actions ap-mt-16">
                <button type="submit" class="ad-btn ad-btn-primary">Submit disposal request</button>
                <a class="ad-btn ad-btn-secondary" href="/asset/items/<?= $assetId ?>">Cancel</a>
            </div>
        </form>
    </section>
<?php endif; ?>

<nav class="ap-tabs" aria-label="Asset detail sections">
    <a class="ap-tab<?= $tab === 'overview' ? ' is-active' : '' ?>" href="/asset/items/<?= $assetId ?>">Overview</a>
    <a class="ap-tab<?= $tab === 'history' ? ' is-active' : '' ?>" href="/asset/items/<?= $assetId ?>?tab=history">
        History <span class="ap-tab-count"><?= count($events) ?></span>
    </a>
    <a class="ap-tab<?= $tab === 'audit' ? ' is-active' : '' ?>" href="/asset/items/<?= $assetId ?>?tab=audit">
        Audit trail <span class="ap-tab-count"><?= count($auditRows) ?></span>
    </a>
    <a class="ap-tab<?= $tab === 'label' ? ' is-active' : '' ?>" href="/asset/items/<?= $assetId ?>?tab=label">QR &amp; label</a>
</nav>

<?php if ($tab === 'history'): ?>
    <section class="ap-card">
        <header class="ap-card-head">
            <div>
                <h2>Asset history timeline</h2>
                <p>User-facing lifecycle events for <?= $e($asset['asset_number']) ?>.</p>
            </div>
        </header>
        <div class="ap-card-pad">
            <?php if ($events === []): ?>
                <p class="ap-note-muted">No lifecycle events recorded yet.</p>
            <?php else: ?>
                <ul class="ap-timeline">
                    <?php foreach ($events as $ev): ?>
                        <li>
                            <span class="ap-tl-dot" aria-hidden="true"></span>
                            <div>
                                <div class="ap-tl-title"><?= $e($ev['title']) ?></div>
                                <div class="ap-tl-meta">
                                    <?= $e(EthiopianCalendar::formatUtcTimestamp((string) $ev['occurred_at'], true)) ?>
                                    <?php if (!empty($ev['actor_name'])): ?> · <?= $e($ev['actor_name']) ?><?php endif; ?>
                                    <?php if (!empty($ev['reference_code'])): ?> · Ref: <code><?= $e($ev['reference_code']) ?></code><?php endif; ?>
                                </div>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </section>
<?php elseif ($tab === 'audit'): ?>
    <section class="ap-card">
        <header class="ap-card-head">
            <div>
                <h2>Append-only audit trail</h2>
                <p>Immutable business audit events recorded for <?= $e($asset['asset_number']) ?>.</p>
            </div>
        </header>
        <?php if ($auditRows === []): ?>
            <div class="ap-card-pad"><p class="ap-note-muted">No business audit entries recorded yet.</p></div>
        <?php else: ?>
            <div class="ap-table-wrap">
                <table class="ap-table">
                    <thead>
                        <tr>
                            <th>Timestamp (E.C.)</th>
                            <th>Actor</th>
                            <th>Operation</th>
                            <th>Summary</th>
                            <th>Outcome</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($auditRows as $ar): ?>
                            <tr>
                                <td><?= $e(EthiopianCalendar::formatUtcTimestamp((string) $ar['occurred_at'], true)) ?></td>
                                <td><?= $e($ar['actor_name']) ?></td>
                                <td><span class="ap-code"><?= $e($ar['operation']) ?></span></td>
                                <td><?= $e($ar['summary']) ?></td>
                                <td><span class="ap-pill ap-pill-<?= $ar['outcome'] === 'success' ? 'ok' : 'danger' ?>"><?= $e($ar['outcome']) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php elseif ($tab === 'label'): ?>
    <section class="ap-card ap-card-pad">
        <div class="ap-qr-preview">
            <img class="ap-qr-img" src="/asset/items/<?= $assetId ?>/qr.svg" alt="QR code for <?= $e($asset['asset_number']) ?>" width="148" height="148">
            <span class="ap-code"><?= $e($qrPayload) ?></span>
            <p class="ap-note-muted">Opaque non-confidential payload. Encodes no values, custodian names, or secrets.</p>
            <div class="ap-actions">
                <a class="ad-btn ad-btn-primary" href="/asset/items/<?= $assetId ?>/label">Open printable label</a>
                <a class="ad-btn ad-btn-secondary" href="/asset/items/<?= $assetId ?>/qr.svg" download="<?= $e($asset['asset_number']) ?>-qr.svg">Download SVG</a>
            </div>
        </div>
    </section>
<?php else: ?>
    <div class="ap-detail-grid">
        <div>
            <section class="ap-card">
                <header class="ap-card-head">
                    <h2>Asset identity &amp; classification</h2>
                </header>
                <div class="ap-card-pad">
                    <dl class="ap-dl">
                        <div><dt>Asset code</dt><dd><span class="ap-code"><?= $e($asset['asset_number']) ?></span></dd></div>
                        <div><dt>Category</dt><dd><?= $e($asset['category_name']) ?> (<?= $e($asset['category_code']) ?>)</dd></div>
                        <div><dt>Brand</dt><dd><?= $e($asset['brand'] ?? '—') ?></dd></div>
                        <div><dt>Model</dt><dd><?= $e($asset['model'] ?? '—') ?></dd></div>
                        <div><dt>Serial number</dt><dd><?= $e($asset['serial_number'] ?? '—') ?></dd></div>
                        <div><dt>Condition</dt><dd><?= $e($asset['condition_label'] ?? '—') ?></dd></div>
                        <div><dt>Supplier / donor</dt><dd><?= $e($asset['supplier_name'] ?? '—') ?></dd></div>
                        <div><dt>Source reference</dt><dd><?= $e($asset['source_reference'] ?? ucfirst((string) ($asset['source_type'] ?? 'manual'))) ?></dd></div>
                        <div><dt>Acquisition date (E.C.)</dt><dd><?= $e(EthiopianCalendar::formatStoredDate($asset['acquisition_date_ec'])) ?></dd></div>
                        <div><dt>Warranty expiry (E.C.)</dt><dd><?= $e(EthiopianCalendar::formatStoredDate($asset['warranty_expiry_ec'])) ?></dd></div>
                        <?php if (!empty($asset['notes'])): ?>
                            <div class="ap-dl-span"><dt>Notes</dt><dd><?= nl2br($e($asset['notes']), false) ?></dd></div>
                        <?php endif; ?>
                    </dl>
                </div>
            </section>

            <section class="ap-card">
                <header class="ap-card-head">
                    <div>
                        <h2>Depreciation schedule</h2>
                        <p>Informational straight-line schedule (automated monthly posting is off until period-close is built).</p>
                    </div>
                    <span class="ap-pill ap-pill-muted">
                        <?= $asset['depreciation_method'] === 'straight_line' ? 'Straight-line' : 'No depreciation' ?>
                    </span>
                </header>
                <div class="ap-card-pad">
                    <div class="ap-rank-top">
                        <span>Recorded depreciation progress</span>
                        <strong><?= $depPct ?>%</strong>
                    </div>
                    <div class="ap-bar-track" role="progressbar" aria-valuenow="<?= $depPct ?>" aria-valuemin="0" aria-valuemax="100">
                        <div class="ap-bar-fill <?= $e(Snap::widthClass($depPct, 100)) ?>"></div>
                    </div>
                    <div class="ap-dep-grid">
                        <div class="ap-dep-box">
                            <small>Useful life</small>
                            <strong><?= !empty($asset['useful_life_months']) ? number_format((int) $asset['useful_life_months']) . ' months' : 'Not set' ?></strong>
                        </div>
                        <div class="ap-dep-box">
                            <small>Monthly charge</small>
                            <strong><?= $e(EtbMoney::ofMinor($metrics['monthly_cents'])->format()) ?> ETB</strong>
                        </div>
                        <div class="ap-dep-box">
                            <small>Annual charge</small>
                            <strong><?= $e(EtbMoney::ofMinor($metrics['annual_cents'])->format()) ?> ETB</strong>
                        </div>
                        <div class="ap-dep-box">
                            <small>Depreciable base</small>
                            <strong><?= $e(EtbMoney::ofMinor($metrics['depreciable_cents'])->format()) ?> ETB</strong>
                        </div>
                        <div class="ap-dep-box">
                            <small>Remaining depreciable</small>
                            <strong><?= $e(EtbMoney::ofMinor($metrics['remaining_cents'])->format()) ?> ETB</strong>
                        </div>
                        <div class="ap-dep-box">
                            <small>Est. end of life (E.C.)</small>
                            <strong><?= $e($endDateEc ?? '—') ?></strong>
                        </div>
                    </div>
                </div>
            </section>
        </div>

        <div>
            <section class="ap-card">
                <header class="ap-card-head"><h2>Custody &amp; location</h2></header>
                <div class="ap-card-pad">
                    <dl class="ap-dl">
                        <div class="ap-dl-span">
                            <dt>Location</dt>
                            <dd>
                                <?php if (!empty($asset['location_id'])): ?>
                                    <a href="/asset/register?location=<?= (int) $asset['location_id'] ?>"><?= $e($asset['location_name']) ?></a>
                                    <span class="ap-note-muted">(<?= $e($asset['location_code']) ?>)</span>
                                <?php else: ?>
                                    Unassigned
                                <?php endif; ?>
                            </dd>
                        </div>
                        <div class="ap-dl-span">
                            <dt>Current custodian</dt>
                            <dd><?= $e($asset['custodian_name'] ?? 'Unassigned') ?></dd>
                        </div>
                    </dl>
                    <p class="ap-help ap-mt-12">Formal custody handover certificates (<code>CST-</code>) and transfer workflows will be added in the Custody slice.</p>
                </div>
            </section>

            <section class="ap-card">
                <header class="ap-card-head"><h2>QR asset tag</h2></header>
                <div class="ap-card-pad">
                    <div class="ap-qr-preview">
                        <img class="ap-qr-img" src="/asset/items/<?= $assetId ?>/qr.svg" alt="QR code for <?= $e($asset['asset_number']) ?>" width="148" height="148">
                        <span class="ap-code"><?= $e($qrPayload) ?></span>
                        <a class="ap-btn-sm" href="/asset/items/<?= $assetId ?>/label">Open printable label</a>
                    </div>
                </div>
            </section>

            <?php if ($requests !== []): ?>
                <section class="ap-card">
                    <header class="ap-card-head"><h2>Linked requests</h2></header>
                    <div class="ap-card-pad">
                        <ul class="ap-timeline">
                            <?php foreach ($requests as $req): ?>
                                <li>
                                    <span class="ap-tl-dot" aria-hidden="true"></span>
                                    <div>
                                        <div class="ap-tl-title">
                                            <span class="ap-code"><?= $e($req['reference_code']) ?></span>
                                            <span class="ap-pill ap-pill-<?= $req['status'] === 'pending' ? 'warn' : ($req['status'] === 'approved' ? 'ok' : 'muted') ?>"><?= $e(ucfirst((string) $req['status'])) ?></span>
                                        </div>
                                        <div class="ap-tl-meta"><?= $e($req['summary'] ?? $req['title']) ?></div>
                                        <div class="ap-tl-meta"><?= $e(EthiopianCalendar::formatUtcTimestamp((string) $req['submitted_at'], true)) ?></div>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </section>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>
