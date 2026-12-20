<?php

declare(strict_types=1);

use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\I18n\Translator;

/**
 * Asset & Inventory Department Settings (`/asset/settings`, PRD §5.6, §7.2, §14, AST-03).
 * Strict CSP (`script-src 'none'`, `style-src 'self'`). No inline scripts or styles.
 *
 * @var array<string, string> $formInput
 * @var array<string, string> $errors
 * @var bool $canEdit
 * @var list<string> $conditions
 * @var list<string> $depreciationMethods
 * @var ?string $lastUpdatedAt
 * @var ?string $lastUpdatedBy
 * @var array{categories:int, locations:int, sequences:int, suppliers:int} $counts
 * @var bool $canNumbering
 * @var bool $canCategories
 * @var bool $canLocations
 * @var bool $canSuppliers
 * @var bool $canAudit
 * @var bool $canReports
 * @var ?array{tone:string, message:string} $flash
 * @var string $csrfToken
 * @var string $iconSprite
 * @var callable(mixed): string $e
 */

$t = static fn (string $k, array $p = []): string => Translator::text($k, $p);
$te = static fn (string $k, array $p = []): string => Translator::e($k, $p);
$tm = static fn (string $msg): string => $e(Translator::message($msg));

$val = static fn (string $k): string => (string) ($formInput[$k] ?? '');
$checked = static fn (string $k): bool => $val($k) === '1';
$disAttr = $canEdit ? '' : ' disabled';

$lastUpdatedEc = (is_string($lastUpdatedAt) && trim($lastUpdatedAt) !== '')
    ? EthiopianCalendar::formatUtcTimestamp($lastUpdatedAt, true)
    : '';

$condLabels = [
    'New' => $t('assets.cond_New'),
    'Good' => $t('assets.cond_Good'),
    'Fair' => $t('assets.cond_Fair'),
    'Worn' => $t('assets.cond_Worn'),
    'Damaged' => $t('assets.cond_Damaged'),
];
?>

<section class="ap-head">
    <div class="ap-head-main">
        <div>
            <h1 class="ap-title"><?= $te('assets.set_title') ?></h1>
            <p class="ap-subtitle"><?= $te('assets.set_subtitle') ?></p>
            <?php if ($lastUpdatedEc !== ''): ?>
                <p class="ap-set-meta">
                    <?= $te('assets.set_last_updated', [
                        'date' => $lastUpdatedEc,
                        'actor' => $lastUpdatedBy !== null && $lastUpdatedBy !== '' ? $lastUpdatedBy : $t('assets.set_actor_system'),
                    ]) ?>
                </p>
            <?php else: ?>
                <p class="ap-set-meta"><?= $te('assets.set_using_defaults') ?></p>
            <?php endif; ?>
        </div>
        <div class="ap-actions">
            <?php if ($canAudit): ?>
                <a class="ad-btn ad-btn-secondary" href="/asset/audit?module=assets&amp;entity_type=setting">
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#clock"></use></svg>
                    <span><?= $te('assets.set_btn_audit') ?></span>
                </a>
            <?php endif; ?>
            <?php if ($canReports): ?>
                <a class="ad-btn ad-btn-secondary" href="/asset/reports">
                    <span><?= $te('assets.nav_reports') ?></span>
                </a>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php if ($flash !== null): ?>
    <div class="ap-flash ap-flash-<?= $e($flash['tone']) ?>" role="status">
        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#<?= $flash['tone'] === 'ok' ? 'check-circle' : 'alert' ?>"></use></svg>
        <div><?= $tm($flash['message']) ?></div>
    </div>
<?php endif; ?>

<?php if (!$canEdit): ?>
    <div class="ap-flash ap-flash-info" role="status">
        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#info"></use></svg>
        <div><?= $te('assets.set_readonly_notice') ?></div>
    </div>
<?php endif; ?>

<?php if ($errors !== []): ?>
    <div class="ap-flash ap-flash-danger" role="alert">
        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#alert"></use></svg>
        <div>
            <strong><?= $te('assets.set_fix_errors') ?></strong>
            <ul class="ap-error-list">
                <?php foreach ($errors as $msg): ?>
                    <li><?= $tm($msg) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<form method="post" action="/asset/settings" class="ap-set-stack">
    <?php if ($canEdit): ?>
        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
    <?php endif; ?>

    <div class="ap-flash ap-flash-info" role="note">
        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#info"></use></svg>
        <div><?= $te('assets.set_identity_admin_note') ?></div>
    </div>

    <section class="ap-card" aria-labelledby="set-apr-hdr">
        <header class="ap-card-head">
            <div>
                <h2 id="set-apr-hdr"><?= $te('assets.set_sec_approvals') ?></h2>
                <p><?= $te('assets.set_sec_approvals_desc') ?></p>
            </div>
        </header>
        <div class="ap-card-pad ap-set-checks">
            <label class="ap-check-row">
                <input type="checkbox" name="require_transfer_approval" value="1"<?= $checked('require_transfer_approval') ? ' checked' : '' ?><?= $disAttr ?>>
                <span>
                    <strong><?= $te('assets.set_field_transfer_approval') ?></strong>
                    <span class="ap-pill ap-pill-muted">AST-03</span><br>
                    <span class="ap-muted"><?= $te('assets.set_field_transfer_approval_desc') ?></span>
                </span>
            </label>

            <label class="ap-check-row">
                <input type="checkbox" name="default_maintenance_approval" value="1"<?= $checked('default_maintenance_approval') ? ' checked' : '' ?><?= $disAttr ?>>
                <span>
                    <strong><?= $te('assets.set_field_mnt_default_approval') ?></strong><br>
                    <span class="ap-muted"><?= $te('assets.set_field_mnt_default_approval_desc') ?></span>
                </span>
            </label>

            <label class="ap-check-row">
                <input type="checkbox" name="enforce_maintenance_approval" value="1"<?= $checked('enforce_maintenance_approval') ? ' checked' : '' ?><?= $disAttr ?>>
                <span>
                    <strong><?= $te('assets.set_field_mnt_enforce_approval') ?></strong><br>
                    <span class="ap-muted"><?= $te('assets.set_field_mnt_enforce_approval_desc') ?></span>
                </span>
            </label>
        </div>
    </section>

    <section class="ap-card" aria-labelledby="set-def-hdr">
        <header class="ap-card-head">
            <div>
                <h2 id="set-def-hdr"><?= $te('assets.set_sec_defaults') ?></h2>
                <p><?= $te('assets.set_sec_defaults_desc') ?></p>
            </div>
        </header>
        <div class="ap-card-pad">
            <div class="ap-form-grid ap-set-grid-3">
                <div class="ap-field">
                    <label class="ap-label" for="s-def-cond"><?= $te('assets.set_field_default_condition') ?></label>
                    <select id="s-def-cond" name="default_condition" class="ap-select ap-select-full"<?= $disAttr ?>>
                        <?php foreach ($conditions as $cond): ?>
                            <option value="<?= $e($cond) ?>"<?= $val('default_condition') === $cond ? ' selected' : '' ?>>
                                <?= $e($condLabels[$cond] ?? $cond) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['default_condition'])): ?>
                        <p class="ap-field-err"><?= $tm($errors['default_condition']) ?></p>
                    <?php endif; ?>
                </div>

                <div class="ap-field">
                    <label class="ap-label" for="s-def-life"><?= $te('assets.set_field_useful_life') ?></label>
                    <input id="s-def-life" type="number" name="default_useful_life_months" value="<?= $e($val('default_useful_life_months')) ?>" class="ap-input ap-input-full" min="1" max="1200" step="1" required<?= $disAttr ?>>
                    <p class="ap-help"><?= $te('assets.set_field_useful_life_hint') ?></p>
                    <?php if (isset($errors['default_useful_life_months'])): ?>
                        <p class="ap-field-err"><?= $tm($errors['default_useful_life_months']) ?></p>
                    <?php endif; ?>
                </div>

                <div class="ap-field">
                    <label class="ap-label" for="s-def-dep"><?= $te('assets.set_field_dep_method') ?></label>
                    <select id="s-def-dep" name="default_depreciation_method" class="ap-select ap-select-full"<?= $disAttr ?>>
                        <?php foreach ($depreciationMethods as $method): ?>
                            <option value="<?= $e($method) ?>"<?= $val('default_depreciation_method') === $method ? ' selected' : '' ?>>
                                <?= $te($method === 'none' ? 'assets.dep_none' : 'assets.dep_straight_line') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['default_depreciation_method'])): ?>
                        <p class="ap-field-err"><?= $tm($errors['default_depreciation_method']) ?></p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="ap-mt-16">
                <label class="ap-check-row">
                    <input type="checkbox" name="low_stock_alert_enabled" value="1"<?= $checked('low_stock_alert_enabled') ? ' checked' : '' ?><?= $disAttr ?>>
                    <span>
                        <strong><?= $te('assets.set_field_low_stock_alert') ?></strong><br>
                        <span class="ap-muted"><?= $te('assets.set_field_low_stock_alert_desc') ?></span>
                    </span>
                </label>
            </div>
        </div>
    </section>

    <?php if ($canEdit): ?>
        <div class="ap-actions">
            <button type="submit" class="ad-btn ad-btn-primary"><?= $te('assets.set_btn_save') ?></button>
            <a class="ad-btn ad-btn-secondary" href="/asset/settings"><?= $te('assets.set_btn_reset') ?></a>
        </div>
    <?php endif; ?>
</form>

<div class="ap-set-bottom-grid ap-mt-16">
    <section class="ap-card" aria-labelledby="set-gov-hdr">
        <header class="ap-card-head">
            <div>
                <h2 id="set-gov-hdr"><?= $te('assets.set_sec_governance') ?></h2>
                <p><?= $te('assets.set_sec_governance_desc') ?></p>
            </div>
            <span class="ap-pill ap-pill-muted"><?= $te('assets.set_locked_badge') ?></span>
        </header>
        <div class="ap-card-pad">
            <dl class="ap-set-gov-list">
                <div>
                    <dt><?= $te('assets.set_gov_self_approval') ?></dt>
                    <dd><?= $te('assets.set_gov_self_approval_val') ?></dd>
                </div>
                <div>
                    <dt><?= $te('assets.set_gov_receiving') ?></dt>
                    <dd><?= $te('assets.set_gov_receiving_val') ?></dd>
                </div>
                <div>
                    <dt><?= $te('assets.set_gov_calendar') ?></dt>
                    <dd><?= $te('assets.set_gov_calendar_val') ?></dd>
                </div>
                <div>
                    <dt><?= $te('assets.set_gov_currency') ?></dt>
                    <dd><?= $te('assets.set_gov_currency_val') ?></dd>
                </div>
                <div>
                    <dt><?= $te('assets.set_gov_retention') ?></dt>
                    <dd><?= $te('assets.set_gov_retention_val') ?></dd>
                </div>
            </dl>
        </div>
    </section>

    <section class="ap-card" aria-labelledby="set-rel-hdr">
        <header class="ap-card-head">
            <div>
                <h2 id="set-rel-hdr"><?= $te('assets.set_sec_related') ?></h2>
                <p><?= $te('assets.set_sec_related_desc') ?></p>
            </div>
        </header>
        <div class="ap-card-pad">
            <ul class="ap-set-links">
                <?php if ($canNumbering): ?>
                    <li>
                        <a href="/asset/numbering">
                            <span>
                                <strong><?= $te('assets.nav_numbering') ?></strong>
                                <small class="ap-muted"><?= $te('assets.set_rel_numbering_desc') ?></small>
                            </span>
                            <span class="ap-pill ap-pill-muted"><?= number_format($counts['sequences']) ?></span>
                        </a>
                    </li>
                <?php endif; ?>
                <?php if ($canCategories): ?>
                    <li>
                        <a href="/asset/categories">
                            <span>
                                <strong><?= $te('assets.nav_categories') ?></strong>
                                <small class="ap-muted"><?= $te('assets.set_rel_categories_desc') ?></small>
                            </span>
                            <span class="ap-pill ap-pill-muted"><?= number_format($counts['categories']) ?></span>
                        </a>
                    </li>
                <?php endif; ?>
                <?php if ($canLocations): ?>
                    <li>
                        <a href="/asset/locations">
                            <span>
                                <strong><?= $te('assets.nav_locations') ?></strong>
                                <small class="ap-muted"><?= $te('assets.set_rel_locations_desc') ?></small>
                            </span>
                            <span class="ap-pill ap-pill-muted"><?= number_format($counts['locations']) ?></span>
                        </a>
                    </li>
                <?php endif; ?>
                <?php if ($canSuppliers): ?>
                    <li>
                        <a href="/asset/procurement/suppliers">
                            <span>
                                <strong><?= $te('assets.set_rel_suppliers') ?></strong>
                                <small class="ap-muted"><?= $te('assets.set_rel_suppliers_desc') ?></small>
                            </span>
                            <span class="ap-pill ap-pill-muted"><?= number_format($counts['suppliers']) ?></span>
                        </a>
                    </li>
                <?php endif; ?>
                <li>
                    <a href="/asset/settings/stock-profiles">
                        <span>
                            <strong><?= $te('assets.stock_profiles_title') ?></strong>
                            <small class="ap-muted"><?= $te('assets.stock_profiles_desc') ?></small>
                        </span>
                    </a>
                </li>
                <li>
                    <a href="/asset/settings/label-templates">
                        <span>
                            <strong><?= $te('assets.label_templates_title') ?></strong>
                            <small class="ap-muted"><?= $te('assets.label_templates_desc') ?></small>
                        </span>
                    </a>
                </li>
                <?php if ($canAudit): ?>
                    <li>
                        <a href="/asset/audit">
                            <span>
                                <strong><?= $te('assets.nav_activity_audit') ?></strong>
                                <small class="ap-muted"><?= $te('assets.set_rel_audit_desc') ?></small>
                            </span>
                        </a>
                    </li>
                <?php endif; ?>
            </ul>
        </div>
    </section>
</div>
