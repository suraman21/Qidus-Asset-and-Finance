<?php

declare(strict_types=1);

use App\Platform\I18n\Translator;
use App\Platform\Money\EtbMoney;

/**
 * A-03 Register New Asset view.
 *
 * @var array<string, mixed> $draft
 * @var array<string, string> $errors
 * @var list<array<string, mixed>> $categories
 * @var list<array<string, mixed>> $locations
 * @var int $totalQty
 * @var int $totalCostCents
 * @var list<string> $previewCodes
 * @var ?array<string, int> $depPreview
 * @var int $maxLines
 * @var int $maxQtyPerLine
 * @var int $maxTotalAssets
 * @var string $csrfToken
 * @var string $iconSprite
 * @var callable(mixed): string $e
 */

$t = static fn (string $k, array $p = []): string => Translator::text($k, $p);
$te = static fn (string $k, array $p = []): string => Translator::e($k, $p);
$tm = static fn (string $msg): string => $e(Translator::message($msg));
$currency = $t('common.currency');
$condLabel = static function (string $cond) use ($t): string {
    $key = 'assets.cond_' . $cond;
    $resolved = $t($key);
    return $resolved !== $key ? $resolved : $cond;
};
?>

<section class="ap-head">
    <div class="ap-head-main">
        <a class="ap-back-btn" href="/asset/register" aria-label="<?= $te('assets.back_to_register') ?>">
            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#arrow-left"></use></svg>
        </a>
        <div>
            <h1 class="ap-title"><?= $te('assets.new_title') ?></h1>
            <p class="ap-subtitle"><?= $te('assets.new_subtitle') ?></p>
        </div>
    </div>
</section>

<?php if ($categories === []): ?>
    <div class="ap-flash ap-flash-warn" role="status">
        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#alert"></use></svg>
        <div>
            <?= $te('assets.no_cats_warn_before') ?> <a href="/asset/categories?panel=create"><strong><?= $te('assets.no_cats_warn_link') ?></strong></a> <?= $te('assets.no_cats_warn_after') ?>
        </div>
    </div>
<?php endif; ?>

<?php if ($errors !== []): ?>
    <div class="ap-flash ap-flash-danger" role="alert">
        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#alert"></use></svg>
        <div>
            <?= $te('assets.fix_errors_intro') ?>
            <ul class="ap-flash-list">
                <?php foreach ($errors as $msg): ?>
                    <li><?= $tm((string) $msg) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<form method="post" action="/asset/register/new">
    <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">

    <div class="ap-split-form">
        <div>
            <!-- Step A: Source & Acquisition -->
            <section class="ap-step-card">
                <header class="ap-step-head">
                    <span class="ap-step-letter">A</span>
                    <div>
                        <h2><?= $te('assets.step_a_title') ?></h2>
                        <p><?= $te('assets.step_a_sub') ?></p>
                    </div>
                </header>
                <div class="ap-step-body">
                    <div class="ap-source-grid" role="radiogroup" aria-label="<?= $te('assets.source_group_aria') ?>">
                        <label class="ap-source-opt">
                            <input type="radio" name="source_type" value="manual"<?= $draft['source_type'] === 'manual' ? ' checked' : '' ?>>
                            <strong><?= $te('assets.src_manual') ?></strong>
                            <small><?= $te('assets.src_manual_sub') ?></small>
                        </label>
                        <label class="ap-source-opt">
                            <input type="radio" name="source_type" value="expense"<?= $draft['source_type'] === 'expense' ? ' checked' : '' ?>>
                            <strong><?= $te('assets.src_expense') ?></strong>
                            <small><?= $te('assets.src_expense_sub') ?></small>
                        </label>
                        <label class="ap-source-opt">
                            <input type="radio" name="source_type" value="purchase"<?= $draft['source_type'] === 'purchase' ? ' checked' : '' ?>>
                            <strong><?= $te('assets.src_purchase') ?></strong>
                            <small><?= $te('assets.src_purchase_sub') ?></small>
                        </label>
                    </div>

                    <div class="ap-form-grid">
                        <div class="ap-field">
                            <label class="ap-label" for="f-acq-date"><?= $te('assets.field_acq_date') ?> <span class="ap-req">*</span></label>
                            <?php
                            $dpId = 'f-acq-date';
                            $dpName = 'acquisition_date_ec';
                            $dpValue = (string) $draft['acquisition_date_ec'];
                            $dpRequired = true;
                            $dpPlaceholder = $t('calendar.placeholder');
                            $dpDescribedBy = 'f-acq-date-help';
                            $dpInputClass = 'ap-input ap-input-full';
                            require dirname(__DIR__) . '/components/ethiopian-datepicker.php';
                            ?>
                            <span id="f-acq-date-help" class="ap-help"><?= $te('assets.help_acq_date') ?></span>
                            <?php if (isset($errors['acquisition_date_ec'])): ?><span class="ap-err"><?= $tm($errors['acquisition_date_ec']) ?></span><?php endif; ?>
                        </div>
                        <div class="ap-field">
                            <label class="ap-label" for="f-source-ref"><?= $te('assets.field_source_ref') ?></label>
                            <input id="f-source-ref" type="text" name="source_reference" value="<?= $e($draft['source_reference']) ?>" placeholder="<?= $te('assets.ph_source_ref') ?>" class="ap-input ap-input-full" maxlength="40">
                        </div>
                        <div class="ap-field">
                            <label class="ap-label" for="f-supplier"><?= $te('assets.field_supplier') ?></label>
                            <input id="f-supplier" type="text" name="supplier_name" value="<?= $e($draft['supplier_name']) ?>" class="ap-input ap-input-full" maxlength="160">
                        </div>
                        <div class="ap-field">
                            <label class="ap-label" for="f-condition"><?= $te('assets.field_initial_condition') ?></label>
                            <select id="f-condition" name="condition_label" class="ap-select ap-select-full">
                                <?php foreach (['New', 'Good', 'Fair', 'Worn'] as $cond): ?>
                                    <option value="<?= $e($cond) ?>"<?= $draft['condition_label'] === $cond ? ' selected' : '' ?>><?= $e($condLabel($cond)) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Step B: Category & Asset Lines -->
            <section class="ap-step-card">
                <header class="ap-step-head">
                    <span class="ap-step-letter">B</span>
                    <div>
                        <h2><?= $te('assets.step_b_title') ?></h2>
                        <p><?= $te('assets.step_b_sub', ['max' => (int) $maxTotalAssets]) ?></p>
                    </div>
                </header>
                <div class="ap-step-body">
                    <div class="ap-form-grid ap-mb-12">
                        <div class="ap-field">
                            <label class="ap-label" for="f-category"><?= $te('assets.field_asset_category') ?> <span class="ap-req">*</span></label>
                            <select id="f-category" name="category_id" class="ap-select ap-select-full" required>
                                <option value=""><?= $te('assets.select_category') ?></option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= (int) $cat['id'] ?>"<?= (string) $draft['category_id'] === (string) $cat['id'] ? ' selected' : '' ?>>
                                        <?= $e($cat['name']) ?> (<?= $e($cat['code']) ?>)<?= $cat['default_useful_life_months'] ? ' · ' . $te('common.months_short', ['count' => (int) $cat['default_useful_life_months']]) : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (isset($errors['category_id'])): ?><span class="ap-err"><?= $tm($errors['category_id']) ?></span><?php endif; ?>
                        </div>
                        <div class="ap-field">
                            <label class="ap-label" for="f-default-loc"><?= $te('assets.field_default_location') ?></label>
                            <select id="f-default-loc" name="default_location_id" class="ap-select ap-select-full">
                                <option value=""><?= $te('assets.opt_unassigned_or_line') ?></option>
                                <?php foreach ($locations as $loc): ?>
                                    <option value="<?= (int) $loc['id'] ?>"<?= (string) $draft['default_location_id'] === (string) $loc['id'] ? ' selected' : '' ?>>
                                        <?= $e($loc['path'] ?? $loc['name']) ?> (<?= $e($loc['code']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <?php foreach ($draft['lines'] as $idx => $line): ?>
                        <div class="ap-line-box">
                            <div class="ap-line-head">
                                <span class="ap-line-title"><?= $te('assets.line_heading', ['num' => $idx + 1]) ?></span>
                                <?php if (count($draft['lines']) > 1): ?>
                                    <button type="submit" name="intent" value="remove_line_<?= $idx ?>" class="ap-btn-sm ap-btn-danger" formnovalidate><?= $te('common.remove') ?></button>
                                <?php endif; ?>
                            </div>
                            <div class="ap-form-grid">
                                <div class="ap-field ap-form-span-2">
                                    <label class="ap-label" for="f-l<?= $idx ?>-name"><?= $te('assets.field_asset_name') ?> <span class="ap-req">*</span></label>
                                    <input id="f-l<?= $idx ?>-name" type="text" name="lines[<?= $idx ?>][name]" value="<?= $e($line['name']) ?>" placeholder="<?= $te('assets.ph_asset_name') ?>" class="ap-input ap-input-full" maxlength="180" required>
                                    <?php if (isset($errors["line_{$idx}_name"])): ?><span class="ap-err"><?= $tm($errors["line_{$idx}_name"]) ?></span><?php endif; ?>
                                </div>
                                <div class="ap-field ap-form-span-2">
                                    <label class="ap-label" for="f-l<?= $idx ?>-description"><?= $te('assets.field_asset_description') ?></label>
                                    <textarea id="f-l<?= $idx ?>-description" name="lines[<?= $idx ?>][description]" class="ap-textarea ap-textarea-full" maxlength="500" placeholder="<?= $te('assets.ph_asset_description') ?>"><?= $e($line['description']) ?></textarea>
                                </div>
                                <div class="ap-field">
                                    <label class="ap-label" for="f-l<?= $idx ?>-cost"><?= $te('assets.field_unit_cost') ?> <span class="ap-req">*</span></label>
                                    <input id="f-l<?= $idx ?>-cost" type="text" name="lines[<?= $idx ?>][unit_cost]" value="<?= $e($line['unit_cost']) ?>" placeholder="0.00" class="ap-input ap-input-full" inputmode="decimal" required>
                                    <?php if (isset($errors["line_{$idx}_unit_cost"])): ?><span class="ap-err"><?= $tm($errors["line_{$idx}_unit_cost"]) ?></span><?php endif; ?>
                                </div>
                                <div class="ap-field">
                                    <label class="ap-label" for="f-l<?= $idx ?>-qty"><?= $te('assets.field_qty', ['max' => (int) $maxQtyPerLine]) ?> <span class="ap-req">*</span></label>
                                    <input id="f-l<?= $idx ?>-qty" type="number" name="lines[<?= $idx ?>][qty]" value="<?= $e($line['qty']) ?>" min="1" max="<?= (int) $maxQtyPerLine ?>" class="ap-input ap-input-full" required>
                                    <span class="ap-help"><?= $te('assets.help_qty') ?></span>
                                    <?php if (isset($errors["line_{$idx}_qty"])): ?><span class="ap-err"><?= $tm($errors["line_{$idx}_qty"]) ?></span><?php endif; ?>
                                </div>
                                <div class="ap-field">
                                    <label class="ap-label" for="f-l<?= $idx ?>-loc"><?= $te('assets.field_loc_override') ?></label>
                                    <select id="f-l<?= $idx ?>-loc" name="lines[<?= $idx ?>][location_id]" class="ap-select ap-select-full">
                                        <option value=""><?= $te('assets.opt_use_default_loc') ?></option>
                                        <?php foreach ($locations as $loc): ?>
                                            <option value="<?= (int) $loc['id'] ?>"<?= (string) $line['location_id'] === (string) $loc['id'] ? ' selected' : '' ?>>
                                                <?= $e($loc['path'] ?? $loc['name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="ap-field">
                                    <label class="ap-label" for="f-l<?= $idx ?>-cust"><?= $te('assets.field_custodian_name') ?></label>
                                    <input id="f-l<?= $idx ?>-cust" type="text" name="lines[<?= $idx ?>][custodian_name]" value="<?= $e($line['custodian_name']) ?>" placeholder="<?= $te('assets.ph_custodian') ?>" class="ap-input ap-input-full" maxlength="160">
                                </div>
                            </div>
                            <div class="ap-form-grid-3 ap-mt-12">
                                <div class="ap-field">
                                    <label class="ap-label" for="f-l<?= $idx ?>-brand"><?= $te('assets.field_brand') ?></label>
                                    <input id="f-l<?= $idx ?>-brand" type="text" name="lines[<?= $idx ?>][brand]" value="<?= $e($line['brand']) ?>" class="ap-input ap-input-full" maxlength="120">
                                </div>
                                <div class="ap-field">
                                    <label class="ap-label" for="f-l<?= $idx ?>-model"><?= $te('assets.field_model') ?></label>
                                    <input id="f-l<?= $idx ?>-model" type="text" name="lines[<?= $idx ?>][model]" value="<?= $e($line['model']) ?>" class="ap-input ap-input-full" maxlength="120">
                                </div>
                                <div class="ap-field">
                                    <label class="ap-label" for="f-l<?= $idx ?>-serial"><?= $te('assets.field_serial') ?></label>
                                    <input id="f-l<?= $idx ?>-serial" type="text" name="lines[<?= $idx ?>][serial_number]" value="<?= $e($line['serial_number']) ?>" placeholder="<?= $te('assets.ph_serial') ?>" class="ap-input ap-input-full" maxlength="120">
                                    <?php if (isset($errors["line_{$idx}_serial"])): ?><span class="ap-err"><?= $tm($errors["line_{$idx}_serial"]) ?></span><?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>

                    <?php if (count($draft['lines']) < $maxLines): ?>
                        <button type="submit" name="intent" value="add_line" class="ap-btn-sm" formnovalidate>
                            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#plus"></use></svg>
                            <span><?= $te('assets.btn_add_line') ?></span>
                        </button>
                    <?php endif; ?>
                </div>
            </section>

            <!-- Step C: Depreciation & Legacy Opening -->
            <section class="ap-step-card">
                <header class="ap-step-head">
                    <span class="ap-step-letter">C</span>
                    <div>
                        <h2><?= $te('assets.step_c_title') ?></h2>
                        <p><?= $te('assets.step_c_sub') ?></p>
                    </div>
                </header>
                <div class="ap-step-body">
                    <div class="ap-form-grid">
                        <div class="ap-field">
                            <label class="ap-label" for="f-dep-method"><?= $te('assets.field_dep_method') ?></label>
                            <select id="f-dep-method" name="depreciation_method" class="ap-select ap-select-full">
                                <option value="straight_line"<?= $draft['depreciation_method'] === 'straight_line' ? ' selected' : '' ?>><?= $te('assets.dep_straight_line_sched') ?></option>
                                <option value="none"<?= $draft['depreciation_method'] === 'none' ? ' selected' : '' ?>><?= $te('assets.dep_none') ?></option>
                            </select>
                        </div>
                        <div class="ap-field">
                            <label class="ap-label" for="f-life"><?= $te('assets.field_useful_life') ?></label>
                            <input id="f-life" type="number" name="useful_life_months" value="<?= $e($draft['useful_life_months']) ?>" min="1" max="1200" placeholder="<?= $te('assets.ph_useful_life') ?>" class="ap-input ap-input-full">
                            <span class="ap-help"><?= $te('assets.help_useful_life') ?></span>
                            <?php if (isset($errors['useful_life_months'])): ?><span class="ap-err"><?= $tm($errors['useful_life_months']) ?></span><?php endif; ?>
                        </div>
                        <div class="ap-field">
                            <label class="ap-label" for="f-residual"><?= $te('assets.field_residual_unit') ?></label>
                            <input id="f-residual" type="text" name="residual_value" value="<?= $e($draft['residual_value']) ?>" class="ap-input ap-input-full" inputmode="decimal">
                            <?php if (isset($errors['residual_value'])): ?><span class="ap-err"><?= $tm($errors['residual_value']) ?></span><?php endif; ?>
                        </div>
                        <div class="ap-field">
                            <label class="ap-label" for="f-opening-acc"><?= $te('assets.field_opening_acc') ?></label>
                            <input id="f-opening-acc" type="text" name="opening_accumulated_depreciation" value="<?= $e($draft['opening_accumulated_depreciation']) ?>" class="ap-input ap-input-full" inputmode="decimal">
                            <span class="ap-help"><?= $te('assets.help_opening_acc') ?></span>
                            <?php if (isset($errors['opening_accumulated_depreciation'])): ?><span class="ap-err"><?= $tm($errors['opening_accumulated_depreciation']) ?></span><?php endif; ?>
                        </div>
                        <div class="ap-field ap-form-span-2">
                            <label class="ap-check-row">
                                <input type="checkbox" name="is_legacy" value="1"<?= !empty($draft['is_legacy']) ? ' checked' : '' ?>>
                                <span><strong><?= $te('assets.legacy_check_title') ?></strong> — <?= $te('assets.legacy_check_desc') ?></span>
                            </label>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Step D: Warranty & Notes -->
            <section class="ap-step-card">
                <header class="ap-step-head">
                    <span class="ap-step-letter">D</span>
                    <div>
                        <h2><?= $te('assets.step_d_title') ?></h2>
                        <p><?= $te('assets.step_d_sub') ?></p>
                    </div>
                </header>
                <div class="ap-step-body">
                    <div class="ap-form-grid">
                        <div class="ap-field">
                            <label class="ap-label" for="f-warranty"><?= $te('assets.field_warranty') ?></label>
                            <?php
                            $dpId = 'f-warranty';
                            $dpName = 'warranty_expiry_ec';
                            $dpValue = (string) $draft['warranty_expiry_ec'];
                            $dpRequired = false;
                            $dpPlaceholder = $t('calendar.placeholder');
                            $dpDescribedBy = null;
                            $dpInputClass = 'ap-input ap-input-full';
                            require dirname(__DIR__) . '/components/ethiopian-datepicker.php';
                            ?>
                            <?php if (isset($errors['warranty_expiry_ec'])): ?><span class="ap-err"><?= $tm($errors['warranty_expiry_ec']) ?></span><?php endif; ?>
                        </div>
                        <div class="ap-field ap-form-span-2">
                            <label class="ap-label" for="f-notes"><?= $te('common.notes') ?></label>
                            <textarea id="f-notes" name="notes" class="ap-textarea ap-textarea-full" maxlength="2000" placeholder="<?= $te('assets.ph_notes') ?>"><?= $e($draft['notes']) ?></textarea>
                        </div>
                    </div>
                </div>
            </section>
        </div>

        <!-- Sticky right preview rail -->
        <aside class="ap-sticky-rail" aria-label="<?= $te('assets.summary_rail_aria') ?>">
            <div class="ap-card">
                <div class="ap-preview-hero">
                    <small><?= $te('assets.est_total_cost') ?></small>
                    <strong><?= $e(EtbMoney::ofMinor($totalCostCents)->format()) ?> <?= $e($currency) ?></strong>
                    <div class="ap-kpi-sub ap-mt-8"><?= $e(Translator::choice('assets.will_create_one', 'assets.will_create_many', $totalQty)) ?></div>
                </div>
                <div class="ap-card-pad">
                    <div class="ap-label"><?= $te('assets.next_codes_label') ?></div>
                    <p class="ap-help ap-mt-8"><?= $te('assets.next_codes_help') ?></p>
                    <div class="ap-preview-codes">
                        <?php foreach ($previewCodes as $code): ?>
                            <span class="ap-code"><?= $e($code) ?></span>
                        <?php endforeach; ?>
                        <?php if ($totalQty > count($previewCodes)): ?>
                            <span class="ap-pill ap-pill-muted"><?= $te('assets.more_codes', ['count' => number_format($totalQty - count($previewCodes))]) ?></span>
                        <?php endif; ?>
                    </div>

                    <?php if ($depPreview !== null && $depPreview['depreciable_cents'] > 0): ?>
                        <div class="ap-mt-16">
                            <div class="ap-label"><?= $te('assets.sl_preview_label') ?></div>
                            <dl class="ap-dl ap-mt-8">
                                <div>
                                    <dt><?= $te('assets.monthly') ?></dt>
                                    <dd><?= $e(EtbMoney::ofMinor($depPreview['monthly_cents'])->format()) ?> <?= $e($currency) ?></dd>
                                </div>
                                <div>
                                    <dt><?= $te('assets.annual') ?></dt>
                                    <dd><?= $e(EtbMoney::ofMinor($depPreview['annual_cents'])->format()) ?> <?= $e($currency) ?></dd>
                                </div>
                            </dl>
                        </div>
                    <?php endif; ?>

                    <div class="ap-mt-16">
                        <button type="submit" name="intent" value="preview" class="ap-btn-sm ap-btn-block" formnovalidate>
                            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#refresh"></use></svg>
                            <span><?= $te('assets.btn_refresh_preview') ?></span>
                        </button>
                    </div>
                </div>
            </div>

            <div class="ap-card ap-card-pad">
                <div class="ap-label"><?= $te('assets.before_submit_label') ?></div>
                <ul class="ap-flash-list ap-note-muted ap-mt-8">
                    <li><?= $te('assets.before_submit_1') ?></li>
                    <li><?= $te('assets.before_submit_2') ?></li>
                    <li><?= $te('assets.before_submit_3_before') ?> <code>QIDUS:ASSET:AST-XXXXXX</code> <?= $te('assets.before_submit_3_after') ?></li>
                </ul>
            </div>
        </aside>
    </div>

    <div class="ap-form-footer">
        <a class="ad-btn ad-btn-secondary" href="/asset/register"><?= $te('common.cancel') ?></a>
        <div class="ap-actions">
            <button type="submit" name="intent" value="preview" class="ad-btn ad-btn-secondary" formnovalidate><?= $te('assets.btn_recalculate') ?></button>
            <button type="submit" name="intent" value="submit" class="ad-btn ad-btn-primary"<?= $categories === [] ? ' disabled' : '' ?>>
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#check"></use></svg>
                <span><?= $e(Translator::choice('assets.btn_submit_one', 'assets.btn_submit_many', $totalQty)) ?></span>
            </button>
        </div>
    </div>
</form>
