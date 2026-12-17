<?php

declare(strict_types=1);

use App\Core\Http\AssetUrl;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\I18n\Translator;

/**
 * Reusable Ethiopian-only calendar datepicker field (progressive enhancement).
 * Works as a plain DD/MM/YYYY text input without JS; enhanced into an accessible
 * Ethiopian-calendar popover by /assets/js/ethiopian-datepicker.js.
 *
 * Expected local variables (unset after include by caller or overwritten):
 * @var string      $dpId          Input element id.
 * @var string      $dpName        Input form field name.
 * @var string      $dpValue       Current DD/MM/YYYY value (may be empty).
 * @var bool        $dpRequired    Whether the field is required (default false).
 * @var string|null $dpPlaceholder Optional placeholder override.
 * @var string|null $dpDescribedBy Optional aria-describedby id list.
 * @var string      $dpInputClass  Optional extra CSS class on the input (e.g. 'ap-input').
 */
$id = isset($dpId) && is_string($dpId) ? $dpId : 'ec-date';
$name = isset($dpName) && is_string($dpName) ? $dpName : 'date_ec';
$value = isset($dpValue) && is_string($dpValue) ? $dpValue : '';
$required = isset($dpRequired) && $dpRequired === true;
$placeholder = isset($dpPlaceholder) && is_string($dpPlaceholder) && $dpPlaceholder !== ''
    ? $dpPlaceholder
    : Translator::text('calendar.placeholder');
$describedBy = isset($dpDescribedBy) && is_string($dpDescribedBy) ? trim($dpDescribedBy) : '';
$extraClass = isset($dpInputClass) && is_string($dpInputClass) ? trim($dpInputClass) : 'ap-input';

$publicRoot = dirname(__DIR__, 3) . '/public';
$iconsHref = AssetUrl::versioned('/assets/icons/system.svg', $publicRoot);
$esc = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$previewText = EthiopianCalendar::formatLongDateFromStored($value);
$previewId = $id . '-preview';
$ariaDescribed = trim($describedBy . ' ' . $previewId);

// Emit localized picker metadata once per page inside a non-script hidden element
// so datepicker pages contain strictly one external <script> tag under CSP script-src 'self'.
if (empty($GLOBALS['__qdp_config_emitted'])) {
    $GLOBALS['__qdp_config_emitted'] = true;
    $configJson = json_encode(
        EthiopianCalendar::pickerConfig(),
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP
    );
    if (is_string($configJson)) {
        echo '<div id="qdp-locale-config" hidden data-config="' . $esc($configJson) . '"></div>' . "\n";
    }
}
?>
<div class="qdp" data-qdp="ethiopian">
    <div class="qdp-control">
        <input
            type="text"
            class="<?= $esc($extraClass) ?> qdp-input"
            id="<?= $esc($id) ?>"
            name="<?= $esc($name) ?>"
            value="<?= $esc($value) ?>"
            placeholder="<?= $esc($placeholder) ?>"
            inputmode="numeric"
            autocomplete="off"
            maxlength="20"
            aria-describedby="<?= $esc($ariaDescribed) ?>"
            <?= $required ? 'required' : '' ?>
        >
        <button
            type="button"
            class="qdp-trigger"
            aria-label="<?= Translator::e('calendar.open_picker') ?>"
            aria-haspopup="dialog"
            aria-expanded="false"
        ><svg viewBox="0 0 24 24" aria-hidden="true"><use href="<?= $esc($iconsHref) ?>#calendar"/></svg></button>
    </div>
    <span class="qdp-preview" id="<?= $esc($previewId) ?>" aria-live="polite"<?= $previewText === '' ? ' hidden' : '' ?>><?= $esc($previewText) ?></span>
</div>
