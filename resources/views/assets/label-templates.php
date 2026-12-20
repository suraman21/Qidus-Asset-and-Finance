<?php

declare(strict_types=1);

use App\Platform\I18n\Translator;

/** @var list<array<string,mixed>> $templates */
/** @var ?array<string,mixed> $editing */
/** @var int $editingId */
/** @var array<string,mixed> $definition */
/** @var array<string,mixed> $formInput */
/** @var array<string,string> $errors */
/** @var bool $canEdit */
/** @var string $csrfToken */
/** @var array<string,mixed> $standardPreset */
/** @var array<string,mixed> $compactPreset */
$te = static fn (string $key): string => Translator::e($key);
$tm = static fn (string $message): string => $e(Translator::message($message));
$editingExisting = $editingId > 0 && $editing !== null;
$definitionJson = json_encode($definition, JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
$presetsJson = json_encode(
    ['standard_dual' => $standardPreset, 'compact_qr' => $compactPreset],
    JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE,
);
$designerLabelsJson = json_encode([
    'organization_name' => Translator::text('assets.token_organization_name'),
    'department' => Translator::text('assets.token_department'),
    'organization_logo' => Translator::text('assets.token_organization_logo'),
    'asset_number' => Translator::text('assets.token_asset_number'),
    'asset_name' => Translator::text('assets.token_asset_name'),
    'description' => Translator::text('assets.token_description'),
    'category' => Translator::text('assets.token_category'),
    'location' => Translator::text('assets.token_location'),
    'brand' => Translator::text('assets.token_brand'),
    'model' => Translator::text('assets.token_model'),
    'serial_number' => Translator::text('assets.token_serial_number'),
    'condition' => Translator::text('assets.token_condition'),
    'acquisition_date' => Translator::text('assets.token_acquisition_date'),
    'qr' => Translator::text('assets.label_component_qr'),
    'barcode' => Translator::text('assets.label_component_barcode'),
    'image' => Translator::text('assets.label_component_image'),
    'text' => Translator::text('assets.label_component_text'),
    'static_text' => Translator::text('assets.label_component_custom_text'),
    'schematic' => Translator::text('assets.label_preview_schematic'),
    'componentAdded' => Translator::text('assets.label_component_added'),
    'protectedComponent' => Translator::text('assets.label_required_component'),
    'canvasHelp' => Translator::text('assets.label_template_canvas_help'),
    'previewErrors' => Translator::text('assets.label_preview_errors'),
    'overflow' => Translator::text('assets.label_preview_overflow'),
    'qrSize' => Translator::text('assets.label_preview_qr_size'),
    'barcodeSize' => Translator::text('assets.label_preview_barcode_size'),
], JSON_THROW_ON_ERROR | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
?>
<section class="ap-head">
    <div class="ap-head-main">
        <div>
            <h1 class="ap-title"><?= $te('assets.label_templates_title') ?></h1>
            <p class="ap-subtitle"><?= $te('assets.label_templates_desc') ?></p>
        </div>
        <div class="ap-actions">
            <a class="ad-btn ad-btn-secondary" href="/asset/settings/stock-profiles"><?= $te('assets.stock_profiles_title') ?></a>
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
<section class="ap-card ap-mb-16" aria-labelledby="alt-editor-title">
    <header class="ap-card-head">
        <div>
            <h2 id="alt-editor-title"><?= $te($editingExisting ? 'assets.label_template_edit' : 'assets.label_template_new') ?></h2>
            <p><?= $te('assets.label_template_editor_help') ?></p>
        </div>
    </header>
    <form method="post" action="/asset/settings/label-templates" id="asset-label-template-form" class="ap-card-pad">
        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
        <input type="hidden" name="action" value="<?= $editingExisting ? 'update' : 'create' ?>">
        <?php if ($editingExisting): ?>
            <input type="hidden" name="id" value="<?= (int) $editingId ?>">
            <input type="hidden" name="row_version" value="<?= (int) $editing['row_version'] ?>">
        <?php endif; ?>
        <input type="hidden" name="definition_json" id="alt-definition-json" value="<?= $e($definitionJson) ?>">
        <div class="ap-form-grid ap-mb-16">
            <div class="ap-field ap-form-span-2">
                <label class="ap-label" for="alt-name"><?= $te('assets.label_template_name') ?></label>
                <input id="alt-name" class="ap-input ap-input-full" maxlength="120" required value="<?= $e($definition['name'] ?? '') ?>">
            </div>
            <?php if (!$editingExisting): ?>
                <div class="ap-field">
                    <label class="ap-label" for="alt-key"><?= $te('assets.label_template_key') ?></label>
                    <input id="alt-key" name="template_key" class="ap-input ap-input-full" pattern="[a-z][a-z0-9_]{2,63}" maxlength="64" required value="<?= $e($formInput['template_key'] ?? '') ?>">
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="alt-mode"><?= $te('assets.label_template_mode') ?></label>
                    <select id="alt-mode" class="ap-select ap-select-full">
                        <option value="standard_dual"<?= ($definition['mode'] ?? '') === 'standard_dual' ? ' selected' : '' ?>><?= $te('assets.label_mode_standard') ?></option>
                        <option value="compact_qr"<?= ($definition['mode'] ?? '') === 'compact_qr' ? ' selected' : '' ?>><?= $te('assets.label_mode_compact') ?></option>
                    </select>
                </div>
            <?php else: ?>
                <div class="ap-field">
                    <label class="ap-label"><?= $te('assets.label_template_mode') ?></label>
                    <p class="ap-input ap-input-full" aria-readonly="true"><?= $te(($definition['mode'] ?? '') === 'compact_qr' ? 'assets.label_mode_compact' : 'assets.label_mode_standard') ?></p>
                </div>
                <div class="ap-field">
                    <label class="ap-label"><?= $te('assets.label_template_revision') ?></label>
                    <p class="ap-input ap-input-full" aria-readonly="true">v<?= (int) ($editing['row_version'] ?? 1) ?></p>
                </div>
            <?php endif; ?>
        </div>

        <div id="asset-label-designer" class="alt-designer"
             data-definition="<?= $e($definitionJson) ?>"
             data-presets="<?= $e($presetsJson) ?>"
             data-labels="<?= $e($designerLabelsJson) ?>"
             data-can-edit="1">
            <section class="alt-canvas-panel" aria-label="<?= $te('assets.label_template_canvas') ?>">
                <div class="alt-toolbox" role="group" aria-label="<?= $te('assets.label_component_add') ?>">
                    <span class="alt-toolbox-label"><?= $te('assets.label_component_add') ?></span>
                    <button type="button" class="ad-btn ad-btn-secondary" data-add-component="text"><?= $te('assets.label_component_text') ?></button>
                    <button type="button" class="ad-btn ad-btn-secondary" data-add-component="static_text"><?= $te('assets.label_component_custom_text') ?></button>
                    <button type="button" class="ad-btn ad-btn-secondary" data-add-component="image"><?= $te('assets.label_component_image') ?></button>
                    <button type="button" class="ad-btn ad-btn-secondary" data-add-component="qr"><?= $te('assets.label_component_qr') ?></button>
                    <button type="button" class="ad-btn ad-btn-secondary" data-add-component="barcode"><?= $te('assets.label_component_barcode') ?></button>
                </div>
                <div class="alt-canvas-wrap">
                    <svg id="alt-canvas" class="alt-canvas" role="application" aria-label="<?= $te('assets.label_template_canvas_help') ?>"></svg>
                </div>
                <p class="ap-help" id="alt-canvas-status" aria-live="polite"><?= $te('assets.label_template_canvas_help') ?></p>
                <p class="alt-size-caption" id="alt-size-caption"></p>
            </section>

            <section class="alt-properties" aria-labelledby="alt-properties-title">
                <h3 id="alt-properties-title"><?= $te('assets.label_component_properties') ?></h3>
                <div class="ap-field">
                    <label class="ap-label" for="alt-component-select"><?= $te('assets.label_component_select') ?></label>
                    <select id="alt-component-select" class="ap-select ap-select-full"></select>
                </div>
                <div class="alt-property-grid">
                    <div class="ap-field"><label class="ap-label" for="alt-x"><?= $te('assets.label_x_mm') ?></label><input id="alt-x" class="ap-input ap-input-full" type="number" min="0" step="0.1"></div>
                    <div class="ap-field"><label class="ap-label" for="alt-y"><?= $te('assets.label_y_mm') ?></label><input id="alt-y" class="ap-input ap-input-full" type="number" min="0" step="0.1"></div>
                    <div class="ap-field"><label class="ap-label" for="alt-width"><?= $te('assets.label_width_mm') ?></label><input id="alt-width" class="ap-input ap-input-full" type="number" min="0.1" step="0.1"></div>
                    <div class="ap-field"><label class="ap-label" for="alt-height"><?= $te('assets.label_height_mm') ?></label><input id="alt-height" class="ap-input ap-input-full" type="number" min="0.1" step="0.1"></div>
                </div>
                <label class="ap-check-row alt-visible-control"><input id="alt-visible" type="checkbox"><span><?= $te('assets.label_component_visible') ?></span></label>
                <div class="ap-field" id="alt-token-field">
                    <label class="ap-label" for="alt-token"><?= $te('assets.label_data_field') ?></label>
                    <select id="alt-token" class="ap-select ap-select-full">
                        <?php foreach ([
                            'organization_name', 'department', 'organization_logo', 'asset_number', 'asset_name',
                            'description', 'category', 'location', 'brand', 'model', 'serial_number', 'condition', 'acquisition_date',
                        ] as $token): ?><option value="<?= $e($token) ?>"><?= $te('assets.token_' . $token) ?></option><?php endforeach; ?>
                    </select>
                </div>
                <div class="ap-field" id="alt-content-field">
                    <label class="ap-label" for="alt-content"><?= $te('assets.label_custom_text') ?></label>
                    <input id="alt-content" class="ap-input ap-input-full" maxlength="120">
                </div>
                <div class="alt-property-grid" id="alt-text-style">
                    <div class="ap-field"><label class="ap-label" for="alt-font-family"><?= $te('assets.label_font_family') ?></label>
                        <select id="alt-font-family" class="ap-select ap-select-full"><option value="sans">Sans</option><option value="serif">Serif</option><option value="monospace">Monospace</option></select></div>
                    <div class="ap-field"><label class="ap-label" for="alt-font-size"><?= $te('assets.label_font_size') ?></label><input id="alt-font-size" class="ap-input ap-input-full" type="number" min="4" max="36" step="0.5"></div>
                    <div class="ap-field"><label class="ap-label" for="alt-font-weight"><?= $te('assets.label_font_weight') ?></label>
                        <select id="alt-font-weight" class="ap-select ap-select-full"><option value="normal"><?= $te('assets.label_font_normal') ?></option><option value="bold"><?= $te('assets.label_font_bold') ?></option></select></div>
                    <div class="ap-field"><label class="ap-label" for="alt-font-style"><?= $te('assets.label_font_style') ?></label>
                        <select id="alt-font-style" class="ap-select ap-select-full"><option value="normal"><?= $te('assets.label_font_normal') ?></option><option value="italic"><?= $te('assets.label_font_italic') ?></option></select></div>
                    <div class="ap-field"><label class="ap-label" for="alt-text-align"><?= $te('assets.label_text_align') ?></label>
                        <select id="alt-text-align" class="ap-select ap-select-full"><option value="left"><?= $te('assets.label_align_left') ?></option><option value="center"><?= $te('assets.label_align_center') ?></option><option value="right"><?= $te('assets.label_align_right') ?></option></select></div>
                    <div class="ap-field"><label class="ap-label" for="alt-text-color"><?= $te('assets.label_text_color') ?></label><input id="alt-text-color" class="ap-input ap-input-full" type="color"></div>
                    <div class="ap-field"><label class="ap-label" for="alt-bg-enabled"><?= $te('assets.label_background') ?></label>
                        <label class="ap-check-row"><input id="alt-bg-enabled" type="checkbox"><span><?= $te('assets.label_background_enabled') ?></span></label>
                        <input id="alt-text-background" class="ap-input ap-input-full" type="color"></div>
                </div>
                <div class="alt-property-grid" id="alt-code-style">
                    <div class="ap-field"><label class="ap-label" for="alt-code-foreground"><?= $te('assets.label_code_foreground') ?></label><input id="alt-code-foreground" class="ap-input ap-input-full" type="color"></div>
                    <div class="ap-field"><label class="ap-label" for="alt-code-background"><?= $te('assets.label_background') ?></label><input id="alt-code-background" class="ap-input ap-input-full" type="color"></div>
                </div>
                <div class="ap-field" id="alt-condition-field">
                    <label class="ap-label" for="alt-condition-token"><?= $te('assets.label_condition') ?></label>
                    <div class="alt-property-grid">
                        <select id="alt-condition-token" class="ap-select ap-select-full"><option value=""><?= $te('assets.label_no_condition') ?></option>
                            <?php foreach (['organization_name', 'department', 'asset_name', 'description', 'category', 'location', 'brand', 'model', 'serial_number', 'condition', 'acquisition_date'] as $token): ?><option value="<?= $e($token) ?>"><?= $te('assets.token_' . $token) ?></option><?php endforeach; ?>
                        </select>
                        <select id="alt-condition-op" class="ap-select ap-select-full"><option value="not_empty"><?= $te('assets.label_condition_not_empty') ?></option><option value="is_empty"><?= $te('assets.label_condition_is_empty') ?></option><option value="equals"><?= $te('assets.label_condition_equals') ?></option></select>
                    </div>
                    <input id="alt-condition-value" class="ap-input ap-input-full ap-mt-8" maxlength="100" placeholder="<?= $te('assets.label_condition_value') ?>">
                </div>
                <div class="ap-field" id="alt-image-fit-field">
                    <label class="ap-label" for="alt-image-fit"><?= $te('assets.label_image_fit') ?></label>
                    <select id="alt-image-fit" class="ap-select ap-select-full"><option value="contain">Contain</option><option value="cover">Cover</option></select>
                </div>
                <button type="button" id="alt-delete-component" class="ad-btn ad-btn-danger"><?= $te('assets.label_component_delete') ?></button>
            </section>
        </div>
        <div class="ap-actions ap-mt-16">
            <button class="ad-btn ad-btn-primary" type="submit"><?= $te($editingExisting ? 'assets.label_template_save' : 'assets.label_template_create') ?></button>
            <a class="ad-btn ad-btn-secondary" href="/asset/settings/label-templates"><?= $te('assets.stock_profile_cancel') ?></a>
        </div>
        <noscript><p class="ap-flash ap-flash-info"><?= $te('assets.label_template_javascript_required') ?></p></noscript>
    </form>
</section>
<?php endif; ?>

<section class="ap-card">
    <header class="ap-card-head"><h2><?= $te('assets.label_templates_title') ?></h2></header>
    <?php foreach ($templates as $template): ?>
        <article class="ap-card-pad ap-divider-top">
            <div class="ap-head-main">
                <div>
                    <h3><?= $e($template['template_name']) ?> <span class="ap-pill ap-pill-muted"><?= $te('assets.label_template_state_' . $template['status']) ?></span></h3>
                    <p class="ap-muted"><?= $te($template['template_mode'] === 'standard_dual' ? 'assets.label_mode_standard' : 'assets.label_mode_compact') ?> · <?= $e($template['definition']['width_mm']) ?> × <?= $e($template['definition']['height_mm']) ?> mm · v<?= (int) $template['row_version'] ?></p>
                    <?php if (in_array($template['template_key'], ['standard_dual', 'compact_qr'], true)): ?><p class="ap-help"><?= $te('assets.label_template_builtin_help') ?></p><?php endif; ?>
                </div>
                <div class="ap-actions">
                    <?php if ($template['status'] === 'active'): ?>
                        <a class="ad-btn ad-btn-secondary" href="/asset/settings/label-templates?edit=<?= (int) $template['id'] ?>"><?= $te('assets.label_template_edit') ?></a>
                    <?php endif; ?>
                    <?php if ($canEdit && $template['status'] === 'active' && !in_array($template['template_key'], ['standard_dual', 'compact_qr'], true)): ?>
                        <form method="post" action="/asset/settings/label-templates" data-confirm="<?= $te('assets.label_template_retire_confirm') ?>">
                            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>"><input type="hidden" name="id" value="<?= (int) $template['id'] ?>"><input type="hidden" name="action" value="retire">
                            <button class="ad-btn ad-btn-danger" type="submit"><?= $te('assets.label_template_retire') ?></button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        </article>
    <?php endforeach; ?>
</section>
<script src="<?= $assetUrl('/assets/js/asset-label-template-designer.js') ?>" defer></script>
