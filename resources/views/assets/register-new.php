<?php

declare(strict_types=1);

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
?>

<section class="ap-head">
    <div class="ap-head-main">
        <a class="ap-back-btn" href="/asset/register" aria-label="Back to asset register">
            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#arrow-left"></use></svg>
        </a>
        <div>
            <h1 class="ap-title">Register New Asset</h1>
            <p class="ap-subtitle">Assign permanent sequential AST numbers on save. Quantities above 1 expand into individual serialized records.</p>
        </div>
    </div>
</section>

<?php if ($categories === []): ?>
    <div class="ap-flash ap-flash-warn" role="status">
        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#alert"></use></svg>
        <div>
            No active asset categories exist yet. <a href="/asset/categories?panel=create"><strong>Create a category first</strong></a> before registering fixed assets.
        </div>
    </div>
<?php endif; ?>

<?php if ($errors !== []): ?>
    <div class="ap-flash ap-flash-danger" role="alert">
        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#alert"></use></svg>
        <div>
            Please correct the following before registering:
            <ul class="ap-flash-list">
                <?php foreach ($errors as $msg): ?>
                    <li><?= $e($msg) ?></li>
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
                        <h2>Source &amp; acquisition record</h2>
                        <p>Record how the asset was acquired. Direct links to Finance expenses and Purchase Requests unlock when those modules arrive.</p>
                    </div>
                </header>
                <div class="ap-step-body">
                    <div class="ap-source-grid" role="radiogroup" aria-label="Acquisition source type">
                        <label class="ap-source-opt">
                            <input type="radio" name="source_type" value="manual"<?= $draft['source_type'] === 'manual' ? ' checked' : '' ?>>
                            <strong>Manual / Opening</strong>
                            <small>Direct entry, donation, or legacy register</small>
                        </label>
                        <label class="ap-source-opt">
                            <input type="radio" name="source_type" value="expense"<?= $draft['source_type'] === 'expense' ? ' checked' : '' ?>>
                            <strong>Paid expense ref</strong>
                            <small>Enter manual EXP reference code</small>
                        </label>
                        <label class="ap-source-opt">
                            <input type="radio" name="source_type" value="purchase"<?= $draft['source_type'] === 'purchase' ? ' checked' : '' ?>>
                            <strong>Purchase request ref</strong>
                            <small>Enter manual PR / GRN reference code</small>
                        </label>
                    </div>

                    <div class="ap-form-grid">
                        <div class="ap-field">
                            <label class="ap-label" for="f-acq-date">Acquisition date (E.C.) <span class="ap-req">*</span></label>
                            <input id="f-acq-date" type="text" name="acquisition_date_ec" value="<?= $e($draft['acquisition_date_ec']) ?>" placeholder="DD/MM/YYYY" class="ap-input ap-input-full" required>
                            <span class="ap-help">Ethiopian calendar only (e.g. 08/04/2019). Pagume 13/01–05 (or 06 in leap years) supported.</span>
                            <?php if (isset($errors['acquisition_date_ec'])): ?><span class="ap-err"><?= $e($errors['acquisition_date_ec']) ?></span><?php endif; ?>
                        </div>
                        <div class="ap-field">
                            <label class="ap-label" for="f-source-ref">Source / voucher reference</label>
                            <input id="f-source-ref" type="text" name="source_reference" value="<?= $e($draft['source_reference']) ?>" placeholder="e.g. EXP-000012 or INV-204" class="ap-input ap-input-full" maxlength="40">
                        </div>
                        <div class="ap-field">
                            <label class="ap-label" for="f-supplier">Supplier / donor name</label>
                            <input id="f-supplier" type="text" name="supplier_name" value="<?= $e($draft['supplier_name']) ?>" class="ap-input ap-input-full" maxlength="160">
                        </div>
                        <div class="ap-field">
                            <label class="ap-label" for="f-condition">Initial condition</label>
                            <select id="f-condition" name="condition_label" class="ap-select ap-select-full">
                                <?php foreach (['New', 'Good', 'Fair', 'Worn'] as $cond): ?>
                                    <option value="<?= $e($cond) ?>"<?= $draft['condition_label'] === $cond ? ' selected' : '' ?>><?= $e($cond) ?></option>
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
                        <h2>Classification &amp; asset lines</h2>
                        <p>Choose the shared category and default location, then list each item (up to <?= (int) $maxTotalAssets ?> total assets per submission).</p>
                    </div>
                </header>
                <div class="ap-step-body">
                    <div class="ap-form-grid ap-mb-12">
                        <div class="ap-field">
                            <label class="ap-label" for="f-category">Asset category <span class="ap-req">*</span></label>
                            <select id="f-category" name="category_id" class="ap-select ap-select-full" required>
                                <option value="">Select category…</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= (int) $cat['id'] ?>"<?= (string) $draft['category_id'] === (string) $cat['id'] ? ' selected' : '' ?>>
                                        <?= $e($cat['name']) ?> (<?= $e($cat['code']) ?>)<?= $cat['default_useful_life_months'] ? ' · ' . (int) $cat['default_useful_life_months'] . ' mo' : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if (isset($errors['category_id'])): ?><span class="ap-err"><?= $e($errors['category_id']) ?></span><?php endif; ?>
                        </div>
                        <div class="ap-field">
                            <label class="ap-label" for="f-default-loc">Default location</label>
                            <select id="f-default-loc" name="default_location_id" class="ap-select ap-select-full">
                                <option value="">Unassigned (or pick per line)</option>
                                <?php foreach ($locations as $loc): ?>
                                    <option value="<?= (int) $loc['id'] ?>"<?= (string) $draft['default_location_id'] === (string) $loc['id'] ? ' selected' : '' ?>>
                                        <?= $e($loc['name']) ?> (<?= $e($loc['code']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <?php foreach ($draft['lines'] as $idx => $line): ?>
                        <div class="ap-line-box">
                            <div class="ap-line-head">
                                <span class="ap-line-title">Line <?= $idx + 1 ?></span>
                                <?php if (count($draft['lines']) > 1): ?>
                                    <button type="submit" name="intent" value="remove_line_<?= $idx ?>" class="ap-btn-sm ap-btn-danger" formnovalidate>Remove</button>
                                <?php endif; ?>
                            </div>
                            <div class="ap-form-grid">
                                <div class="ap-field ap-form-span-2">
                                    <label class="ap-label" for="f-l<?= $idx ?>-name">Asset name / description <span class="ap-req">*</span></label>
                                    <input id="f-l<?= $idx ?>-name" type="text" name="lines[<?= $idx ?>][name]" value="<?= $e($line['name']) ?>" placeholder="e.g. HP ProBook 450 G10 Laptop" class="ap-input ap-input-full" maxlength="180" required>
                                    <?php if (isset($errors["line_{$idx}_name"])): ?><span class="ap-err"><?= $e($errors["line_{$idx}_name"]) ?></span><?php endif; ?>
                                </div>
                                <div class="ap-field">
                                    <label class="ap-label" for="f-l<?= $idx ?>-cost">Unit cost (ETB) <span class="ap-req">*</span></label>
                                    <input id="f-l<?= $idx ?>-cost" type="text" name="lines[<?= $idx ?>][unit_cost]" value="<?= $e($line['unit_cost']) ?>" placeholder="0.00" class="ap-input ap-input-full" inputmode="decimal" required>
                                    <?php if (isset($errors["line_{$idx}_unit_cost"])): ?><span class="ap-err"><?= $e($errors["line_{$idx}_unit_cost"]) ?></span><?php endif; ?>
                                </div>
                                <div class="ap-field">
                                    <label class="ap-label" for="f-l<?= $idx ?>-qty">Quantity (1–<?= (int) $maxQtyPerLine ?>) <span class="ap-req">*</span></label>
                                    <input id="f-l<?= $idx ?>-qty" type="number" name="lines[<?= $idx ?>][qty]" value="<?= $e($line['qty']) ?>" min="1" max="<?= (int) $maxQtyPerLine ?>" class="ap-input ap-input-full" required>
                                    <span class="ap-help">Each unit receives its own AST number.</span>
                                    <?php if (isset($errors["line_{$idx}_qty"])): ?><span class="ap-err"><?= $e($errors["line_{$idx}_qty"]) ?></span><?php endif; ?>
                                </div>
                                <div class="ap-field">
                                    <label class="ap-label" for="f-l<?= $idx ?>-loc">Location override</label>
                                    <select id="f-l<?= $idx ?>-loc" name="lines[<?= $idx ?>][location_id]" class="ap-select ap-select-full">
                                        <option value="">Use default location</option>
                                        <?php foreach ($locations as $loc): ?>
                                            <option value="<?= (int) $loc['id'] ?>"<?= (string) $line['location_id'] === (string) $loc['id'] ? ' selected' : '' ?>>
                                                <?= $e($loc['name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="ap-field">
                                    <label class="ap-label" for="f-l<?= $idx ?>-cust">Custodian name</label>
                                    <input id="f-l<?= $idx ?>-cust" type="text" name="lines[<?= $idx ?>][custodian_name]" value="<?= $e($line['custodian_name']) ?>" placeholder="Staff member responsible" class="ap-input ap-input-full" maxlength="160">
                                </div>
                            </div>
                            <div class="ap-form-grid-3 ap-mt-12">
                                <div class="ap-field">
                                    <label class="ap-label" for="f-l<?= $idx ?>-brand">Brand</label>
                                    <input id="f-l<?= $idx ?>-brand" type="text" name="lines[<?= $idx ?>][brand]" value="<?= $e($line['brand']) ?>" class="ap-input ap-input-full" maxlength="120">
                                </div>
                                <div class="ap-field">
                                    <label class="ap-label" for="f-l<?= $idx ?>-model">Model</label>
                                    <input id="f-l<?= $idx ?>-model" type="text" name="lines[<?= $idx ?>][model]" value="<?= $e($line['model']) ?>" class="ap-input ap-input-full" maxlength="120">
                                </div>
                                <div class="ap-field">
                                    <label class="ap-label" for="f-l<?= $idx ?>-serial">Serial number</label>
                                    <input id="f-l<?= $idx ?>-serial" type="text" name="lines[<?= $idx ?>][serial_number]" value="<?= $e($line['serial_number']) ?>" placeholder="Qty 1 only" class="ap-input ap-input-full" maxlength="120">
                                    <?php if (isset($errors["line_{$idx}_serial"])): ?><span class="ap-err"><?= $e($errors["line_{$idx}_serial"]) ?></span><?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>

                    <?php if (count($draft['lines']) < $maxLines): ?>
                        <button type="submit" name="intent" value="add_line" class="ap-btn-sm" formnovalidate>
                            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#plus"></use></svg>
                            <span>Add another asset line</span>
                        </button>
                    <?php endif; ?>
                </div>
            </section>

            <!-- Step C: Depreciation & Legacy Opening -->
            <section class="ap-step-card">
                <header class="ap-step-head">
                    <span class="ap-step-letter">C</span>
                    <div>
                        <h2>Depreciation schedule &amp; useful life</h2>
                        <p>Straight-line schedule calculated with exact ETB decimal rounding (Half-Up). Automated monthly posting stays off until period-close is enabled.</p>
                    </div>
                </header>
                <div class="ap-step-body">
                    <div class="ap-form-grid">
                        <div class="ap-field">
                            <label class="ap-label" for="f-dep-method">Depreciation method</label>
                            <select id="f-dep-method" name="depreciation_method" class="ap-select ap-select-full">
                                <option value="straight_line"<?= $draft['depreciation_method'] === 'straight_line' ? ' selected' : '' ?>>Straight-line (schedule)</option>
                                <option value="none"<?= $draft['depreciation_method'] === 'none' ? ' selected' : '' ?>>No depreciation</option>
                            </select>
                        </div>
                        <div class="ap-field">
                            <label class="ap-label" for="f-life">Useful life (months)</label>
                            <input id="f-life" type="number" name="useful_life_months" value="<?= $e($draft['useful_life_months']) ?>" min="1" max="1200" placeholder="Leave blank for category default" class="ap-input ap-input-full">
                            <span class="ap-help">36 = 3 yrs · 60 = 5 yrs · 120 = 10 yrs.</span>
                            <?php if (isset($errors['useful_life_months'])): ?><span class="ap-err"><?= $e($errors['useful_life_months']) ?></span><?php endif; ?>
                        </div>
                        <div class="ap-field">
                            <label class="ap-label" for="f-residual">Residual / salvage value per unit (ETB)</label>
                            <input id="f-residual" type="text" name="residual_value" value="<?= $e($draft['residual_value']) ?>" class="ap-input ap-input-full" inputmode="decimal">
                            <?php if (isset($errors['residual_value'])): ?><span class="ap-err"><?= $e($errors['residual_value']) ?></span><?php endif; ?>
                        </div>
                        <div class="ap-field">
                            <label class="ap-label" for="f-opening-acc">Opening accumulated depreciation (ETB)</label>
                            <input id="f-opening-acc" type="text" name="opening_accumulated_depreciation" value="<?= $e($draft['opening_accumulated_depreciation']) ?>" class="ap-input ap-input-full" inputmode="decimal">
                            <span class="ap-help">Per unit. Use only when bringing in legacy/pre-owned assets.</span>
                            <?php if (isset($errors['opening_accumulated_depreciation'])): ?><span class="ap-err"><?= $e($errors['opening_accumulated_depreciation']) ?></span><?php endif; ?>
                        </div>
                        <div class="ap-field ap-form-span-2">
                            <label class="ap-check-row">
                                <input type="checkbox" name="is_legacy" value="1"<?= !empty($draft['is_legacy']) ? ' checked' : '' ?>>
                                <span><strong>Legacy / opening balance asset</strong> — marks this record as imported from prior records on the asset timeline.</span>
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
                        <h2>Warranty &amp; notes</h2>
                        <p>Optional warranty date and operational notes. File attachments will appear once the Document Centre (S-03) is added.</p>
                    </div>
                </header>
                <div class="ap-step-body">
                    <div class="ap-form-grid">
                        <div class="ap-field">
                            <label class="ap-label" for="f-warranty">Warranty expiry (E.C.)</label>
                            <input id="f-warranty" type="text" name="warranty_expiry_ec" value="<?= $e($draft['warranty_expiry_ec']) ?>" placeholder="DD/MM/YYYY" class="ap-input ap-input-full">
                            <?php if (isset($errors['warranty_expiry_ec'])): ?><span class="ap-err"><?= $e($errors['warranty_expiry_ec']) ?></span><?php endif; ?>
                        </div>
                        <div class="ap-field ap-form-span-2">
                            <label class="ap-label" for="f-notes">Notes</label>
                            <textarea id="f-notes" name="notes" class="ap-textarea ap-textarea-full" maxlength="2000" placeholder="Optional remarks, room placement details, or accessories included…"><?= $e($draft['notes']) ?></textarea>
                        </div>
                    </div>
                </div>
            </section>
        </div>

        <!-- Sticky right preview rail -->
        <aside class="ap-sticky-rail" aria-label="Registration summary">
            <div class="ap-card">
                <div class="ap-preview-hero">
                    <small>Estimated total cost</small>
                    <strong><?= $e(EtbMoney::ofMinor($totalCostCents)->format()) ?> ETB</strong>
                    <div class="ap-kpi-sub ap-mt-8"><?= number_format($totalQty) ?> individual <?= $totalQty === 1 ? 'asset' : 'assets' ?> will be created</div>
                </div>
                <div class="ap-card-pad">
                    <div class="ap-label">Next codes to reserve (preview)</div>
                    <p class="ap-help ap-mt-8">Exact codes are locked atomically on save so no gaps or duplicates occur.</p>
                    <div class="ap-preview-codes">
                        <?php foreach ($previewCodes as $code): ?>
                            <span class="ap-code"><?= $e($code) ?></span>
                        <?php endforeach; ?>
                        <?php if ($totalQty > count($previewCodes)): ?>
                            <span class="ap-pill ap-pill-muted">+<?= number_format($totalQty - count($previewCodes)) ?> more</span>
                        <?php endif; ?>
                    </div>

                    <?php if ($depPreview !== null && $depPreview['depreciable_cents'] > 0): ?>
                        <div class="ap-mt-16">
                            <div class="ap-label">Straight-line preview (Line 1, per unit)</div>
                            <dl class="ap-dl ap-mt-8">
                                <div>
                                    <dt>Monthly</dt>
                                    <dd><?= $e(EtbMoney::ofMinor($depPreview['monthly_cents'])->format()) ?> ETB</dd>
                                </div>
                                <div>
                                    <dt>Annual</dt>
                                    <dd><?= $e(EtbMoney::ofMinor($depPreview['annual_cents'])->format()) ?> ETB</dd>
                                </div>
                            </dl>
                        </div>
                    <?php endif; ?>

                    <div class="ap-mt-16">
                        <button type="submit" name="intent" value="preview" class="ap-btn-sm ap-btn-block" formnovalidate>
                            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#refresh"></use></svg>
                            <span>Refresh preview totals</span>
                        </button>
                    </div>
                </div>
            </div>

            <div class="ap-card ap-card-pad">
                <div class="ap-label">Before you submit</div>
                <ul class="ap-flash-list ap-note-muted ap-mt-8">
                    <li>Asset numbers are permanent and never reused.</li>
                    <li>Records cannot be hard-deleted after registration.</li>
                    <li>QR labels encode only <code>QIDUS:ASSET:AST-XXXXXX</code> (no confidential data).</li>
                </ul>
            </div>
        </aside>
    </div>

    <div class="ap-form-footer">
        <a class="ad-btn ad-btn-secondary" href="/asset/register">Cancel</a>
        <div class="ap-actions">
            <button type="submit" name="intent" value="preview" class="ad-btn ad-btn-secondary" formnovalidate>Recalculate</button>
            <button type="submit" name="intent" value="submit" class="ad-btn ad-btn-primary"<?= $categories === [] ? ' disabled' : '' ?>>
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#check"></use></svg>
                <span>Register &amp; issue <?= $totalQty === 1 ? 'asset' : number_format($totalQty) . ' assets' ?></span>
            </button>
        </div>
    </div>
</form>
