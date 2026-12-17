<?php

declare(strict_types=1);

use App\Platform\I18n\Translator;
use App\Platform\Money\EtbMoney;

/**
 * Asset Categories management view.
 *
 * @var list<array<string, mixed>> $items
 * @var string $panel
 * @var ?array<string, mixed> $editCategory
 * @var array<int, string> $colorLabels
 * @var array<string, string> $errors
 * @var array<string, mixed> $formInput
 * @var bool $canCreate
 * @var bool $canEdit
 * @var bool $canDeactivate
 * @var ?array{tone:string, message:string} $flash
 * @var string $csrfToken
 * @var string $iconSprite
 * @var callable(mixed): string $e
 */

$te = static fn (string $k, array $p = []): string => Translator::e($k, $p);
$tm = static fn (string $msg): string => $e(Translator::message($msg));
$showForm = ($panel === 'create' && $canCreate) || ($editCategory !== null && $canEdit);
$val = static fn (string $k, mixed $fb = ''): string => (string) (array_key_exists($k, $formInput) ? $formInput[$k] : ($fb ?? ''));
?>

<section class="ap-head">
    <div class="ap-head-main">
        <div>
            <h1 class="ap-title"><?= $te('assets.cat_title') ?></h1>
            <p class="ap-subtitle"><?= $te('assets.cat_subtitle') ?></p>
        </div>
    </div>
    <div class="ap-actions">
        <?php if ($canCreate): ?>
            <a class="ad-btn ad-btn-primary" href="/asset/categories?panel=create">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#plus"></use></svg>
                <span><?= $te('assets.btn_new_category') ?></span>
            </a>
        <?php endif; ?>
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

<?php if ($showForm): ?>
    <?php $isEdit = $editCategory !== null; ?>
    <section class="ap-card ap-panel-card" aria-label="<?= $te($isEdit ? 'assets.cat_edit_aria' : 'assets.cat_create_aria') ?>">
        <header class="ap-card-head">
            <div>
                <h2><?= $isEdit ? $te('assets.cat_edit_title', ['code' => (string) $editCategory['code']]) : $te('assets.btn_new_category') ?></h2>
                <p><?= $te('assets.cat_life_hint') ?></p>
            </div>
            <a class="ap-btn-sm" href="/asset/categories"><?= $te('common.cancel') ?></a>
        </header>
        <form method="post" action="/asset/categories" class="ap-card-pad">
            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
            <input type="hidden" name="action" value="<?= $isEdit ? 'update' : 'create' ?>">
            <?php if ($isEdit): ?><input type="hidden" name="id" value="<?= (int) $editCategory['id'] ?>"><?php endif; ?>
            <div class="ap-form-grid">
                <div class="ap-field">
                    <label class="ap-label" for="c-code"><?= $te('assets.field_cat_code') ?> <span class="ap-req">*</span></label>
                    <input id="c-code" type="text" name="code" value="<?= $e($val('code', $editCategory['code'] ?? '')) ?>" placeholder="<?= $te('assets.ph_cat_code') ?>" class="ap-input ap-input-full" maxlength="24" required>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="c-name"><?= $te('assets.field_cat_name') ?> <span class="ap-req">*</span></label>
                    <input id="c-name" type="text" name="name" value="<?= $e($val('name', $editCategory['name'] ?? '')) ?>" placeholder="<?= $te('assets.ph_cat_name') ?>" class="ap-input ap-input-full" maxlength="120" required>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="c-life"><?= $te('assets.field_default_life') ?></label>
                    <input id="c-life" type="number" name="default_useful_life_months" value="<?= $e($val('default_useful_life_months', $editCategory['default_useful_life_months'] ?? '')) ?>" min="1" max="1200" placeholder="<?= $te('assets.ph_default_life') ?>" class="ap-input ap-input-full">
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="c-color"><?= $te('assets.field_color') ?></label>
                    <?php $curColor = (int) $val('color_index', $editCategory['color_index'] ?? 0); ?>
                    <select id="c-color" name="color_index" class="ap-select ap-select-full">
                        <?php foreach ($colorLabels as $idx => $label): ?>
                            <option value="<?= (int) $idx ?>"<?= $curColor === (int) $idx ? ' selected' : '' ?>><?= $e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field ap-form-span-2">
                    <label class="ap-label" for="c-desc"><?= $te('common.description') ?></label>
                    <input id="c-desc" type="text" name="description" value="<?= $e($val('description', $editCategory['description'] ?? '')) ?>" class="ap-input ap-input-full" maxlength="255">
                </div>
            </div>
            <div class="ap-actions ap-mt-16">
                <button type="submit" class="ad-btn ad-btn-primary"><?= $te($isEdit ? 'assets.btn_save_category' : 'assets.btn_create_category') ?></button>
                <a class="ad-btn ad-btn-secondary" href="/asset/categories"><?= $te('common.cancel') ?></a>
            </div>
        </form>
    </section>
<?php endif; ?>

<section class="ap-card" aria-label="<?= $te('assets.cat_table_aria') ?>">
    <?php if ($items === []): ?>
        <div class="ap-empty">
            <span class="ap-empty-icon" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#tag"></use></svg></span>
            <h3><?= $te('assets.cat_none_title') ?></h3>
            <p><?= $te('assets.cat_none_body') ?></p>
            <?php if ($canCreate): ?>
                <a class="ad-btn ad-btn-primary" href="/asset/categories?panel=create"><?= $te('assets.btn_create_first_cat') ?></a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="ap-table-wrap">
            <table class="ap-table">
                <thead>
                    <tr>
                        <th><?= $te('common.code') ?></th>
                        <th><?= $te('assets.col_category') ?></th>
                        <th class="ap-num"><?= $te('assets.col_default_life') ?></th>
                        <th class="ap-num"><?= $te('assets.col_assets') ?></th>
                        <th class="ap-num"><?= $te('assets.col_nbv_etb') ?></th>
                        <th><?= $te('common.status') ?></th>
                        <th class="ap-num"><?= $te('common.actions') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $cat): ?>
                        <tr>
                            <td><span class="ap-code"><?= $e($cat['code']) ?></span></td>
                            <td>
                                <span class="ap-cat-tag">
                                    <span class="ap-cat-dot ap-swatch-<?= (int) ($cat['color_index'] % 6) ?>" aria-hidden="true"></span>
                                    <strong><?= $e($cat['name']) ?></strong>
                                </span>
                                <?php if (!empty($cat['description'])): ?>
                                    <div class="ap-item-sub"><?= $e($cat['description']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="ap-num"><?= $cat['default_useful_life_months'] !== null ? $te('common.months_short', ['count' => number_format((int) $cat['default_useful_life_months'])]) : '—' ?></td>
                            <td class="ap-num"><a href="/asset/register?category=<?= (int) $cat['id'] ?>"><?= number_format((int) $cat['asset_count']) ?></a></td>
                            <td class="ap-num"><?= $e(EtbMoney::ofMinor((int) $cat['total_nbv_cents'])->format()) ?></td>
                            <td>
                                <span class="ap-pill ap-pill-<?= $cat['is_active'] ? 'ok' : 'muted' ?>"><?= $te($cat['is_active'] ? 'common.active' : 'common.inactive') ?></span>
                            </td>
                            <td class="ap-num">
                                <span class="ap-row-actions">
                                    <?php if ($canEdit): ?>
                                        <a class="ap-btn-sm" href="/asset/categories?edit=<?= (int) $cat['id'] ?>"><?= $te('common.edit') ?></a>
                                    <?php endif; ?>
                                    <?php if ($canDeactivate): ?>
                                        <form method="post" action="/asset/categories" class="ap-inline-form">
                                            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                                            <input type="hidden" name="id" value="<?= (int) $cat['id'] ?>">
                                            <input type="hidden" name="action" value="<?= $cat['is_active'] ? 'deactivate' : 'reactivate' ?>">
                                            <button type="submit" class="ap-btn-sm<?= $cat['is_active'] ? ' ap-btn-danger' : '' ?>">
                                                <?= $te($cat['is_active'] ? 'assets.btn_deactivate' : 'assets.btn_reactivate') ?>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
