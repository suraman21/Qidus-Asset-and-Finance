<?php

declare(strict_types=1);

use App\Platform\I18n\Translator;

/** @var list<array<string,mixed>> $profiles */
/** @var array<string,mixed> $formInput */
/** @var array<string,string> $errors */
/** @var int $editingId */
/** @var bool $canEdit */
$te = static fn (string $key): string => Translator::e($key);
$tm = static fn (string $message): string => $e(Translator::message($message));
$value = static fn (string $key, mixed $fallback = ''): string => (string) ($formInput[$key] ?? $fallback ?? '');
$editing = $editingId > 0;
?>
<section class="ap-head">
    <div class="ap-head-main">
        <div>
            <h1 class="ap-title"><?= $te('assets.stock_profiles_title') ?></h1>
            <p class="ap-subtitle"><?= $te('assets.stock_profiles_desc') ?></p>
        </div>
        <div class="ap-actions">
            <a class="ad-btn ad-btn-secondary" href="/asset/settings/label-templates"><?= $te('assets.label_templates_title') ?></a>
            <a class="ad-btn ad-btn-secondary" href="/asset/settings"><?= $te('assets.nav_settings') ?></a>
        </div>
    </div>
</section>

<?php if ($errors !== []): ?>
    <div class="ap-flash ap-flash-danger" role="alert">
        <strong><?= $te('assets.set_fix_errors') ?></strong>
        <ul class="ap-error-list"><?php foreach ($errors as $message): ?><li><?= $tm($message) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>

<?php if ($canEdit): ?>
<section class="ap-card ap-mb-16">
    <header class="ap-card-head"><div><h2><?= $te($editing ? 'assets.stock_profile_edit' : 'assets.stock_profile_add') ?></h2>
        <p><?= $te('assets.stock_profile_draft_help') ?></p></div></header>
    <form method="post" action="/asset/settings/stock-profiles" class="ap-card-pad">
        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
        <input type="hidden" name="action" value="<?= $editing ? 'update' : 'create' ?>">
        <?php if ($editing): ?><input type="hidden" name="id" value="<?= (int) $editingId ?>"><?php endif; ?>
        <div class="ap-form-grid">
            <div class="ap-field ap-form-span-2">
                <label class="ap-label" for="sp-name"><?= $te('assets.stock_profile_name') ?></label>
                <input id="sp-name" class="ap-input ap-input-full" name="profile_name" maxlength="120" required value="<?= $e($value('profile_name')) ?>">
            </div>
            <div class="ap-field">
                <label class="ap-label" for="sp-label-width"><?= $te('assets.stock_profile_label_size') ?> · <?= $te('assets.stock_profile_width') ?></label>
                <input id="sp-label-width" class="ap-input ap-input-full" name="label_width_mm" type="number" min="0.01" max="5000" step="0.01" required value="<?= $e($value('label_width_mm')) ?>">
            </div>
            <div class="ap-field">
                <label class="ap-label" for="sp-label-height"><?= $te('assets.stock_profile_height') ?></label>
                <input id="sp-label-height" class="ap-input ap-input-full" name="label_height_mm" type="number" min="0.01" max="5000" step="0.01" required value="<?= $e($value('label_height_mm')) ?>">
            </div>
            <div class="ap-field">
                <label class="ap-label" for="sp-media"><?= $te('assets.stock_profile_media') ?></label>
                <select id="sp-media" name="media_type" class="ap-select ap-select-full"<?= $editing && ($formInput['status'] ?? '') === 'active' ? ' disabled' : '' ?>>
                    <option value=""><?= $te('assets.stock_profile_unconfigured') ?></option>
                    <option value="sheet"<?= $value('media_type') === 'sheet' ? ' selected' : '' ?>><?= $te('assets.stock_profile_sheet') ?></option>
                    <option value="roll"<?= $value('media_type') === 'roll' ? ' selected' : '' ?>><?= $te('assets.stock_profile_roll') ?></option>
                </select>
                <?php if ($editing && ($formInput['status'] ?? '') === 'active'): ?>
                    <input type="hidden" name="media_type" value="<?= $e($value('media_type')) ?>">
                <?php endif; ?>
            </div>
            <div class="ap-field">
                <label class="ap-label" for="sp-orientation"><?= $te('assets.stock_profile_orientation') ?></label>
                <select id="sp-orientation" name="orientation" class="ap-select ap-select-full">
                    <option value=""></option>
                    <option value="portrait"<?= $value('orientation') === 'portrait' ? ' selected' : '' ?>><?= $te('assets.stock_profile_portrait') ?></option>
                    <option value="landscape"<?= $value('orientation') === 'landscape' ? ' selected' : '' ?>><?= $te('assets.stock_profile_landscape') ?></option>
                </select>
            </div>
            <div class="ap-field"><label class="ap-label" for="sp-sheet-width"><?= $te('assets.stock_profile_sheet_size') ?> · <?= $te('assets.stock_profile_width') ?></label>
                <input id="sp-sheet-width" class="ap-input ap-input-full" name="sheet_width_mm" type="number" min="0" max="5000" step="0.01" value="<?= $e($value('sheet_width_mm')) ?>"></div>
            <div class="ap-field"><label class="ap-label" for="sp-sheet-height"><?= $te('assets.stock_profile_height') ?></label>
                <input id="sp-sheet-height" class="ap-input ap-input-full" name="sheet_height_mm" type="number" min="0" max="5000" step="0.01" value="<?= $e($value('sheet_height_mm')) ?>"></div>
            <div class="ap-field"><label class="ap-label" for="sp-rows"><?= $te('assets.stock_profile_rows') ?></label>
                <input id="sp-rows" class="ap-input ap-input-full" name="sheet_rows" type="number" min="1" max="100" step="1" value="<?= $e($value('sheet_rows')) ?>"></div>
            <div class="ap-field"><label class="ap-label" for="sp-cols"><?= $te('assets.stock_profile_columns') ?></label>
                <input id="sp-cols" class="ap-input ap-input-full" name="sheet_columns" type="number" min="1" max="100" step="1" value="<?= $e($value('sheet_columns')) ?>"></div>
            <?php foreach (['top' => 'sheet_margin_top_mm', 'bottom' => 'sheet_margin_bottom_mm', 'left' => 'sheet_margin_left_mm', 'right' => 'sheet_margin_right_mm'] as $side => $field): ?>
                <div class="ap-field"><label class="ap-label" for="sp-margin-<?= $side ?>"><?= $te('assets.stock_profile_margins') ?> · <?= $te('assets.stock_profile_' . $side) ?></label>
                    <input id="sp-margin-<?= $side ?>" class="ap-input ap-input-full" name="<?= $e($field) ?>" type="number" min="0" max="5000" step="0.01" value="<?= $e($value($field, '0')) ?>"></div>
            <?php endforeach; ?>
            <div class="ap-field"><label class="ap-label" for="sp-gap-x"><?= $te('assets.stock_profile_gaps') ?> · <?= $te('assets.stock_profile_gap_x') ?></label>
                <input id="sp-gap-x" class="ap-input ap-input-full" name="sheet_gap_x_mm" type="number" min="0" max="5000" step="0.01" value="<?= $e($value('sheet_gap_x_mm', '0')) ?>"></div>
            <div class="ap-field"><label class="ap-label" for="sp-gap-y"><?= $te('assets.stock_profile_gaps') ?> · <?= $te('assets.stock_profile_gap_y') ?></label>
                <input id="sp-gap-y" class="ap-input ap-input-full" name="sheet_gap_y_mm" type="number" min="0" max="5000" step="0.01" value="<?= $e($value('sheet_gap_y_mm', '0')) ?>"></div>
            <div class="ap-field"><label class="ap-label" for="sp-roll-width"><?= $te('assets.stock_profile_roll_width') ?></label>
                <input id="sp-roll-width" class="ap-input ap-input-full" name="roll_width_mm" type="number" min="0" max="5000" step="0.01" value="<?= $e($value('roll_width_mm')) ?>"></div>
            <div class="ap-field"><label class="ap-label" for="sp-feed"><?= $te('assets.stock_profile_feed') ?></label>
                <select id="sp-feed" name="roll_feed_direction" class="ap-select ap-select-full">
                    <option value=""></option><option value="width_first"<?= $value('roll_feed_direction') === 'width_first' ? ' selected' : '' ?>><?= $te('assets.stock_profile_feed_width') ?></option>
                    <option value="height_first"<?= $value('roll_feed_direction') === 'height_first' ? ' selected' : '' ?>><?= $te('assets.stock_profile_feed_height') ?></option>
                </select></div>
            <div class="ap-field"><label class="ap-label" for="sp-roll-gap"><?= $te('assets.stock_profile_roll_gap') ?></label>
                <input id="sp-roll-gap" class="ap-input ap-input-full" name="roll_gap_mm" type="number" min="0" max="5000" step="0.01" value="<?= $e($value('roll_gap_mm', '0')) ?>"></div>
            <div class="ap-field"><label class="ap-label" for="sp-roll-margin-left"><?= $te('assets.stock_profile_margins') ?> · <?= $te('assets.stock_profile_left') ?></label>
                <input id="sp-roll-margin-left" class="ap-input ap-input-full" name="roll_margin_left_mm" type="number" min="0" max="5000" step="0.01" value="<?= $e($value('roll_margin_left_mm', '0')) ?>"></div>
            <div class="ap-field"><label class="ap-label" for="sp-roll-margin-right"><?= $te('assets.stock_profile_margins') ?> · <?= $te('assets.stock_profile_right') ?></label>
                <input id="sp-roll-margin-right" class="ap-input ap-input-full" name="roll_margin_right_mm" type="number" min="0" max="5000" step="0.01" value="<?= $e($value('roll_margin_right_mm', '0')) ?>"></div>
            <div class="ap-field ap-form-span-2"><label class="ap-check-row">
                <input type="checkbox" name="roll_continuous_media" value="1"<?= !empty($formInput['roll_continuous_media']) ? ' checked' : '' ?>>
                <span><?= $te('assets.stock_profile_continuous') ?></span>
            </label></div>
            <div class="ap-field ap-form-span-2"><label class="ap-label" for="sp-printer-hint"><?= $te('assets.stock_profile_printer_hint') ?></label>
                <input id="sp-printer-hint" class="ap-input ap-input-full" name="preferred_printer_hint" maxlength="160" value="<?= $e($value('preferred_printer_hint')) ?>"></div>
        </div>
        <div class="ap-actions ap-mt-16">
            <button class="ad-btn ad-btn-primary" type="submit"><?= $te($editing ? 'assets.stock_profile_save' : 'assets.stock_profile_create') ?></button>
            <?php if ($editing): ?><a class="ad-btn ad-btn-secondary" href="/asset/settings/stock-profiles"><?= $te('assets.stock_profile_cancel') ?></a><?php endif; ?>
        </div>
    </form>
</section>
<?php endif; ?>

<section class="ap-card">
    <header class="ap-card-head"><h2><?= $te('assets.stock_profiles_title') ?></h2></header>
    <?php if ($profiles === []): ?><div class="ap-card-pad"><p><?= $te('assets.stock_profile_none') ?></p></div><?php endif; ?>
    <?php foreach ($profiles as $profile): ?>
        <article class="ap-card-pad ap-divider-top">
            <div class="ap-head-main">
                <div>
                    <h3><?= $e($profile['profile_name']) ?> <span class="ap-pill ap-pill-muted"><?= $te('assets.stock_profile_state_' . $profile['status']) ?></span></h3>
                    <p class="ap-muted"><?= $e($profile['label_width_mm']) ?> × <?= $e($profile['label_height_mm']) ?> mm · <?= $te('assets.stock_profile_' . ($profile['media_type'] ?? 'unconfigured')) ?></p>
                    <?php if ($profile['status'] === 'active'): ?><p class="ap-help"><?= $te('assets.stock_profile_active_help') ?></p>
                    <?php elseif ($profile['status'] === 'retired'): ?><p class="ap-help"><?= $te('assets.stock_profile_retired_help') ?></p>
                    <?php else: ?><p class="ap-help"><?= $te('assets.stock_profile_draft_help') ?></p><?php endif; ?>
                </div>
                <div class="ap-actions">
                    <?php if ($canEdit && $profile['status'] !== 'retired'): ?>
                        <a class="ad-btn ad-btn-secondary" href="/asset/settings/stock-profiles?edit=<?= (int) $profile['id'] ?>"><?= $te('assets.stock_profile_edit') ?></a>
                    <?php endif; ?>
                    <?php if ($canEdit && $profile['status'] === 'draft'): ?>
                        <form method="post" action="/asset/settings/stock-profiles">
                            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>"><input type="hidden" name="id" value="<?= (int) $profile['id'] ?>"><input type="hidden" name="action" value="activate">
                            <button class="ad-btn ad-btn-primary" type="submit"><?= $te('assets.stock_profile_activate') ?></button>
                        </form>
                    <?php endif; ?>
                    <?php if ($canEdit && $profile['status'] !== 'retired'): ?>
                        <form method="post" action="/asset/settings/stock-profiles">
                            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>"><input type="hidden" name="id" value="<?= (int) $profile['id'] ?>"><input type="hidden" name="action" value="retire">
                            <button class="ad-btn ad-btn-danger" type="submit"><?= $te('assets.stock_profile_retire') ?></button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </article>
    <?php endforeach; ?>
</section>
