<?php

declare(strict_types=1);

namespace App\Modules\Assets\Domain;

/** Versioned, non-executable label-layout contract for the visual designer. */
final class AssetLabelTemplateDefinition
{
    private const int VERSION = 1;
    private const int MAX_COMPONENTS = 40;
    private const float MIN_QR_MM = 15.0;
    private const float MIN_BARCODE_WIDTH_MM = 25.0;
    private const float MIN_BARCODE_HEIGHT_MM = 6.0;

    /**
     * This allowlist deliberately excludes custodian, financial, depreciation, internal-note,
     * and Finance-reference data. Keep the list extensible only through reviewed additions.
     * @var list<string>
     */
    private const array DATA_TOKENS = [
        'organization_name', 'department', 'organization_logo',
        'asset_number', 'asset_name', 'description', 'category', 'location',
        'brand', 'model', 'serial_number', 'condition', 'acquisition_date',
    ];

    /** @return array<string, mixed> */
    public static function standardDualCode(): array
    {
        return [
            'version' => self::VERSION,
            'mode' => 'standard_dual',
            'name' => 'Standard dual-code',
            'width_mm' => 100,
            'height_mm' => 50,
            'components' => [
                self::text('organization', 'organization_name', 3, 1, 94, 4, 6, false),
                self::text('asset_number', 'asset_number', 30, 6, 67, 6, 12, true),
                self::qr('asset_qr', 3, 12, 24, 24),
                self::text('asset_name', 'asset_name', 30, 13, 67, 9, 10, true),
                self::text('category', 'category', 30, 23, 67, 5, 7, false),
                self::barcode('asset_barcode', 30, 30, 67, 12),
                self::text('location', 'location', 3, 44, 94, 5, 7, false),
            ],
        ];
    }

    /** @return array<string, mixed> */
    public static function compactQr(): array
    {
        return [
            'version' => self::VERSION,
            'mode' => 'compact_qr',
            'name' => 'Compact QR',
            'width_mm' => 50,
            'height_mm' => 30,
            'components' => [
                self::text('organization', 'organization_name', 2, 1, 46, 4, 5, false),
                self::qr('asset_qr', 2, 6, 20, 20),
                self::text('asset_number', 'asset_number', 24, 8, 24, 7, 8, true),
                self::text('asset_name', 'asset_name', 24, 16, 24, 9, 6, false),
            ],
        ];
    }

    /**
     * Validate and canonicalize a JSON-decoded definition. No executable markup, stylesheets,
     * scripts, external references, or arbitrary asset fields are accepted.
     *
     * @param array<string, mixed> $input
     * @return array{definition:array<string,mixed>,errors:array<string,string>}
     */
    public static function normalize(array $input): array
    {
        $errors = [];
        self::rejectUnknownKeys($input, ['version', 'mode', 'name', 'width_mm', 'height_mm', 'components'], 'definition', $errors);

        $version = filter_var($input['version'] ?? null, FILTER_VALIDATE_INT);
        if ($version !== self::VERSION) {
            $errors['version'] = 'Unsupported label-template definition version.';
        }

        $mode = is_string($input['mode'] ?? null) ? $input['mode'] : '';
        if (!in_array($mode, ['standard_dual', 'compact_qr'], true)) {
            $errors['mode'] = 'Choose Standard dual-code or Compact QR template mode.';
        }
        $name = trim(is_string($input['name'] ?? null) ? $input['name'] : '');
        if ($name === '' || !mb_check_encoding($name, 'UTF-8') || mb_strlen($name, 'UTF-8') > 120) {
            $errors['name'] = 'Template name is required (maximum 120 characters).';
        }

        $expected = match ($mode) {
            'standard_dual' => [100.0, 50.0],
            'compact_qr' => [50.0, 30.0],
            default => [0.0, 0.0],
        };
        $width = self::canvasDimension($input['width_mm'] ?? null, 'width_mm', $errors);
        $height = self::canvasDimension($input['height_mm'] ?? null, 'height_mm', $errors);
        if ($expected[0] > 0 && $width !== null && abs($width - $expected[0]) > 0.001) {
            $errors['width_mm'] = 'Template mode uses its approved physical width; edit component layout instead.';
        }
        if ($expected[1] > 0 && $height !== null && abs($height - $expected[1]) > 0.001) {
            $errors['height_mm'] = 'Template mode uses its approved physical height; edit component layout instead.';
        }

        $rawComponents = $input['components'] ?? null;
        if (!is_array($rawComponents) || !array_is_list($rawComponents) || $rawComponents === []) {
            $errors['components'] = 'Add at least one valid template component.';
            $rawComponents = [];
        } elseif (count($rawComponents) > self::MAX_COMPONENTS) {
            $errors['components'] = 'A template may contain no more than 40 components.';
            $rawComponents = array_slice($rawComponents, 0, self::MAX_COMPONENTS);
        }

        $components = [];
        $ids = [];
        $hasQr = false;
        $hasVisibleBarcode = false;
        $hasVisibleAssetNumber = false;
        foreach ($rawComponents as $index => $rawComponent) {
            $path = 'components.' . $index;
            if (!is_array($rawComponent)) {
                $errors[$path] = 'Component must be a structured object.';
                continue;
            }
            $component = self::normalizeComponent($rawComponent, $path, $width, $height, $errors);
            if ($component === null) {
                continue;
            }
            if (isset($ids[$component['id']])) {
                $errors[$path . '.id'] = 'Component IDs must be unique within a template.';
            }
            $ids[$component['id']] = true;

            if ($component['type'] === 'qr') {
                $hasQr = $hasQr || ($component['visible'] && $component['data_token'] === 'asset_number');
            }
            if ($component['type'] === 'barcode' && $component['visible']
                && $component['data_token'] === 'asset_number' && $component['symbology'] === 'code128') {
                $hasVisibleBarcode = true;
            }
            if ($component['type'] === 'text' && $component['visible']
                && $component['data_token'] === 'asset_number' && $component['when'] === null) {
                $hasVisibleAssetNumber = true;
            }
            $components[] = $component;
        }

        if (!$hasQr) {
            $errors['components.qr'] = 'Every template must show a QR code for the asset number.';
        }
        if (!$hasVisibleAssetNumber) {
            $errors['components.asset_number'] = 'Every template must show the asset number as readable text.';
        }
        if ($mode === 'standard_dual' && !$hasVisibleBarcode) {
            $errors['components.barcode'] = 'Standard dual-code must include a visible Code 128 of the same asset number; use Compact QR when a barcode is not wanted.';
        }

        return [
            'definition' => [
                'version' => self::VERSION,
                'mode' => $mode,
                'name' => $name,
                'width_mm' => $width,
                'height_mm' => $height,
                'components' => $components,
            ],
            'errors' => $errors,
        ];
    }

    /** @param array<string,mixed> $raw @param array<string,string> $errors @return ?array<string,mixed> */
    private static function normalizeComponent(array $raw, string $path, ?float $canvasWidth, ?float $canvasHeight, array &$errors): ?array
    {
        $type = is_string($raw['type'] ?? null) ? $raw['type'] : '';
        $allowedCommon = ['id', 'type', 'x_mm', 'y_mm', 'width_mm', 'height_mm', 'visible', 'data_token', 'content', 'symbology', 'style', 'when'];
        self::rejectUnknownKeys($raw, $allowedCommon, $path, $errors);
        if (!in_array($type, ['text', 'static_text', 'image', 'qr', 'barcode'], true)) {
            $errors[$path . '.type'] = 'Unsupported component type.';
            return null;
        }
        $typeSpecificKeys = match ($type) {
            'text' => ['id', 'type', 'x_mm', 'y_mm', 'width_mm', 'height_mm', 'visible', 'data_token', 'style', 'when'],
            'static_text' => ['id', 'type', 'x_mm', 'y_mm', 'width_mm', 'height_mm', 'visible', 'content', 'style', 'when'],
            'image' => ['id', 'type', 'x_mm', 'y_mm', 'width_mm', 'height_mm', 'visible', 'data_token', 'style', 'when'],
            'qr' => ['id', 'type', 'x_mm', 'y_mm', 'width_mm', 'height_mm', 'visible', 'data_token', 'style', 'when'],
            'barcode' => ['id', 'type', 'x_mm', 'y_mm', 'width_mm', 'height_mm', 'visible', 'data_token', 'symbology', 'style', 'when'],
        };
        self::rejectUnknownKeys($raw, $typeSpecificKeys, $path, $errors);

        $id = is_string($raw['id'] ?? null) ? trim($raw['id']) : '';
        if (preg_match('/\A[a-z][a-z0-9_-]{0,39}\z/', $id) !== 1) {
            $errors[$path . '.id'] = 'Component ID must use lowercase letters, numbers, dash or underscore.';
        }
        $visible = $raw['visible'] ?? null;
        if (!is_bool($visible)) {
            $errors[$path . '.visible'] = 'Component visibility must be an explicit boolean.';
            $visible = false;
        }

        $x = self::coordinate($raw['x_mm'] ?? null, $path . '.x_mm', $errors);
        $y = self::coordinate($raw['y_mm'] ?? null, $path . '.y_mm', $errors);
        $w = self::coordinate($raw['width_mm'] ?? null, $path . '.width_mm', $errors, true);
        $h = self::coordinate($raw['height_mm'] ?? null, $path . '.height_mm', $errors, true);
        if ($x !== null && $w !== null && $canvasWidth !== null && $x + $w > $canvasWidth + 0.001) {
            $errors[$path . '.width_mm'] = 'Component exceeds the template right edge.';
        }
        if ($y !== null && $h !== null && $canvasHeight !== null && $y + $h > $canvasHeight + 0.001) {
            $errors[$path . '.height_mm'] = 'Component exceeds the template bottom edge.';
        }

        $component = [
            'id' => $id,
            'type' => $type,
            'x_mm' => $x,
            'y_mm' => $y,
            'width_mm' => $w,
            'height_mm' => $h,
            'visible' => $visible,
        ];

        if ($type === 'text') {
            $component['data_token'] = self::token($raw['data_token'] ?? null, $path . '.data_token', $errors, false);
            if ($component['data_token'] === 'organization_logo') {
                $errors[$path . '.data_token'] = 'Organization logo must use an image component.';
            }
            $component['style'] = self::textStyle($raw['style'] ?? null, $path . '.style', $errors);
            $component['when'] = self::condition($raw['when'] ?? null, $path . '.when', $errors);
        } elseif ($type === 'static_text') {
            $content = is_string($raw['content'] ?? null) ? trim($raw['content']) : '';
            if ($content === '' || !mb_check_encoding($content, 'UTF-8') || mb_strlen($content, 'UTF-8') > 120) {
                $errors[$path . '.content'] = 'Custom text is required and must be at most 120 characters.';
            }
            $component['content'] = $content;
            $component['style'] = self::textStyle($raw['style'] ?? null, $path . '.style', $errors);
            $component['when'] = self::condition($raw['when'] ?? null, $path . '.when', $errors);
        } elseif ($type === 'image') {
            $component['data_token'] = self::token($raw['data_token'] ?? null, $path . '.data_token', $errors, true);
            if ($component['data_token'] !== 'organization_logo') {
                $errors[$path . '.data_token'] = 'The only approved image source is the organization logo.';
            }
            $component['style'] = self::imageStyle($raw['style'] ?? null, $path . '.style', $errors);
            $component['when'] = self::condition($raw['when'] ?? null, $path . '.when', $errors);
        } elseif ($type === 'qr') {
            $component['data_token'] = self::token($raw['data_token'] ?? null, $path . '.data_token', $errors, false);
            if ($component['data_token'] !== 'asset_number') {
                $errors[$path . '.data_token'] = 'QR must identify the asset number.';
            }
            if ($w !== null && $h !== null && (min($w, $h) < self::MIN_QR_MM || abs($w - $h) > 0.5)) {
                $errors[$path . '.size'] = 'QR components must be square and at least 15 mm for readability.';
            }
            $component['style'] = self::codeStyle($raw['style'] ?? null, $path . '.style', $errors);
            $component['when'] = self::condition($raw['when'] ?? null, $path . '.when', $errors);
            if ($component['when'] !== null) {
                $errors[$path . '.when'] = 'The QR identity component cannot be conditional.';
            }
        } else {
            $component['data_token'] = self::token($raw['data_token'] ?? null, $path . '.data_token', $errors, false);
            if ($component['data_token'] !== 'asset_number') {
                $errors[$path . '.data_token'] = 'Code 128 must identify the same asset number as the QR.';
            }
            $symbology = is_string($raw['symbology'] ?? null) ? $raw['symbology'] : '';
            if ($symbology !== 'code128') {
                $errors[$path . '.symbology'] = 'Only Code 128 is supported for asset barcodes.';
            }
            $component['symbology'] = 'code128';
            if ($w !== null && $w < self::MIN_BARCODE_WIDTH_MM) {
                $errors[$path . '.width_mm'] = 'Code 128 must be at least 25 mm wide.';
            }
            if ($h !== null && $h < self::MIN_BARCODE_HEIGHT_MM) {
                $errors[$path . '.height_mm'] = 'Code 128 must be at least 6 mm high.';
            }
            $component['style'] = self::codeStyle($raw['style'] ?? null, $path . '.style', $errors);
            $component['when'] = self::condition($raw['when'] ?? null, $path . '.when', $errors);
            if ($component['when'] !== null) {
                $errors[$path . '.when'] = 'The barcode identity component cannot be conditional.';
            }
        }

        return $component;
    }

    /** @param array<string,string> $errors */
    private static function rejectUnknownKeys(array $input, array $allowed, string $path, array &$errors): void
    {
        foreach (array_diff(array_keys($input), $allowed) as $key) {
            $errors[$path . '.' . (string) $key] = 'This property is not allowed in a label-template definition.';
        }
    }

    /** @param array<string,string> $errors */
    private static function token(mixed $raw, string $path, array &$errors, bool $allowLogo): ?string
    {
        $token = is_string($raw) ? $raw : '';
        if (!in_array($token, self::DATA_TOKENS, true) || (!$allowLogo && $token === 'organization_logo')) {
            $errors[$path] = 'Choose an approved label data token.';
            return null;
        }
        return $token;
    }

    /** @param array<string,string> $errors */
    private static function condition(mixed $raw, string $path, array &$errors): ?array
    {
        if ($raw === null) {
            return null;
        }
        if (!is_array($raw)) {
            $errors[$path] = 'Display condition must be a structured condition object.';
            return null;
        }
        self::rejectUnknownKeys($raw, ['token', 'operator', 'value'], $path, $errors);
        $token = self::token($raw['token'] ?? null, $path . '.token', $errors, false);
        $operator = is_string($raw['operator'] ?? null) ? $raw['operator'] : '';
        if (!in_array($operator, ['not_empty', 'is_empty', 'equals'], true)) {
            $errors[$path . '.operator'] = 'Choose a supported display-condition operator.';
        }
        $condition = ['token' => $token, 'operator' => $operator];
        if ($operator === 'equals') {
            $value = is_string($raw['value'] ?? null) ? trim($raw['value']) : '';
            if ($value === '' || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value, 'UTF-8') > 100) {
                $errors[$path . '.value'] = 'Comparison text is required and limited to 100 characters.';
            }
            $condition['value'] = $value;
        } elseif (array_key_exists('value', $raw)) {
            $errors[$path . '.value'] = 'This operator does not accept a comparison value.';
        }
        return $condition;
    }

    /** @param array<string,string> $errors */
    private static function textStyle(mixed $raw, string $path, array &$errors): array
    {
        if (!is_array($raw)) {
            $errors[$path] = 'Text styling must be a structured object.';
            $raw = [];
        }
        self::rejectUnknownKeys($raw, ['font_family', 'font_size_pt', 'font_weight', 'font_style', 'color', 'background', 'text_align'], $path, $errors);
        $font = is_string($raw['font_family'] ?? null) ? $raw['font_family'] : 'sans';
        $size = self::number($raw['font_size_pt'] ?? null, 4, 36, $path . '.font_size_pt', $errors);
        $weight = is_string($raw['font_weight'] ?? null) ? $raw['font_weight'] : 'normal';
        $fontStyle = is_string($raw['font_style'] ?? null) ? $raw['font_style'] : 'normal';
        $align = is_string($raw['text_align'] ?? null) ? $raw['text_align'] : 'left';
        if (!in_array($font, ['sans', 'serif', 'monospace'], true)) {
            $errors[$path . '.font_family'] = 'Choose a supported local font family.';
        }
        if (!in_array($weight, ['normal', 'bold'], true)) {
            $errors[$path . '.font_weight'] = 'Choose normal or bold text weight.';
        }
        if (!in_array($fontStyle, ['normal', 'italic'], true)) {
            $errors[$path . '.font_style'] = 'Choose normal or italic text style.';
        }
        if (!in_array($align, ['left', 'center', 'right'], true)) {
            $errors[$path . '.text_align'] = 'Choose a supported text alignment.';
        }
        $color = self::color($raw['color'] ?? null, $path . '.color', $errors, '#111827');
        $background = array_key_exists('background', $raw) && $raw['background'] !== null
            ? self::color($raw['background'], $path . '.background', $errors, '#FFFFFF')
            : null;
        if (self::contrastRatio($color, $background ?? '#FFFFFF') < 4.5) {
            $errors[$path . '.color'] = 'Text and background colors must meet a 4.5:1 contrast ratio.';
        }
        return [
            'font_family' => in_array($font, ['sans', 'serif', 'monospace'], true) ? $font : 'sans',
            'font_size_pt' => $size,
            'font_weight' => in_array($weight, ['normal', 'bold'], true) ? $weight : 'normal',
            'font_style' => in_array($fontStyle, ['normal', 'italic'], true) ? $fontStyle : 'normal',
            'color' => $color,
            'background' => $background,
            'text_align' => in_array($align, ['left', 'center', 'right'], true) ? $align : 'left',
        ];
    }

    /** @param array<string,string> $errors */
    private static function codeStyle(mixed $raw, string $path, array &$errors): array
    {
        if (!is_array($raw)) {
            $errors[$path] = 'Code styling must be a structured object.';
            $raw = [];
        }
        self::rejectUnknownKeys($raw, ['foreground', 'background'], $path, $errors);
        $foreground = self::color($raw['foreground'] ?? null, $path . '.foreground', $errors, '#111827');
        $background = self::color($raw['background'] ?? null, $path . '.background', $errors, '#FFFFFF');
        if (self::contrastRatio($foreground, $background) < 4.5) {
            $errors[$path] = 'Code foreground and background colors must meet a 4.5:1 contrast ratio.';
        }
        return ['foreground' => $foreground, 'background' => $background];
    }

    /** @param array<string,string> $errors */
    private static function imageStyle(mixed $raw, string $path, array &$errors): array
    {
        if (!is_array($raw)) {
            $errors[$path] = 'Image styling must be a structured object.';
            $raw = [];
        }
        self::rejectUnknownKeys($raw, ['fit'], $path, $errors);
        $fit = is_string($raw['fit'] ?? null) ? $raw['fit'] : 'contain';
        if (!in_array($fit, ['contain', 'cover'], true)) {
            $errors[$path . '.fit'] = 'Choose contain or cover image fit.';
            $fit = 'contain';
        }
        return ['fit' => $fit];
    }

    private static function contrastRatio(string $foreground, string $background): float
    {
        $l1 = self::relativeLuminance($foreground);
        $l2 = self::relativeLuminance($background);
        return (max($l1, $l2) + 0.05) / (min($l1, $l2) + 0.05);
    }

    private static function relativeLuminance(string $color): float
    {
        $hex = ltrim($color, '#');
        $channels = [
            hexdec(substr($hex, 0, 2)) / 255,
            hexdec(substr($hex, 2, 2)) / 255,
            hexdec(substr($hex, 4, 2)) / 255,
        ];
        $linear = array_map(
            static fn (float $channel): float => $channel <= 0.04045
                ? $channel / 12.92
                : (($channel + 0.055) / 1.055) ** 2.4,
            $channels,
        );
        return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
    }

    /** @param array<string,string> $errors */
    private static function color(mixed $raw, string $path, array &$errors, string $default): string
    {
        $color = is_string($raw) ? strtoupper($raw) : $default;
        if (preg_match('/\A#[0-9A-F]{6}\z/', $color) !== 1) {
            $errors[$path] = 'Use a six-digit hexadecimal color.';
            return $default;
        }
        return $color;
    }

    /** @param array<string,string> $errors */
    private static function canvasDimension(mixed $raw, string $path, array &$errors): ?float
    {
        $number = self::number($raw, 1, 1000, $path, $errors);
        return $number;
    }

    /** @param array<string,string> $errors */
    private static function coordinate(mixed $raw, string $path, array &$errors, bool $strictlyPositive = false): ?float
    {
        return self::number($raw, $strictlyPositive ? 0.01 : 0.0, 1000, $path, $errors);
    }

    /** @param array<string,string> $errors */
    private static function number(mixed $raw, float $min, float $max, string $path, array &$errors): ?float
    {
        if (!is_int($raw) && !is_float($raw) && !(is_string($raw) && preg_match('/\A\d{1,4}(?:\.\d{1,2})?\z/', trim($raw)) === 1)) {
            $errors[$path] = 'Enter a finite number with no more than two decimal places.';
            return null;
        }
        $number = (float) $raw;
        if (!is_finite($number) || $number < $min || $number > $max) {
            $errors[$path] = sprintf('Value must be between %s and %s.', (string) $min, (string) $max);
            return null;
        }
        return round($number, 2);
    }

    /** @param array<string,mixed> $style @param array<string,mixed> $when @return array<string,mixed> */
    private static function text(string $id, string $token, float $x, float $y, float $w, float $h, float $fontSize, bool $bold): array
    {
        return [
            'id' => $id,
            'type' => 'text',
            'x_mm' => $x,
            'y_mm' => $y,
            'width_mm' => $w,
            'height_mm' => $h,
            'visible' => true,
            'data_token' => $token,
            'style' => [
                'font_family' => 'sans',
                'font_size_pt' => $fontSize,
                'font_weight' => $bold ? 'bold' : 'normal',
                'font_style' => 'normal',
                'color' => '#111827',
                'text_align' => 'left',
            ],
            'when' => null,
        ];
    }

    /** @return array<string,mixed> */
    private static function qr(string $id, float $x, float $y, float $size, float $height): array
    {
        return [
            'id' => $id,
            'type' => 'qr',
            'x_mm' => $x,
            'y_mm' => $y,
            'width_mm' => $size,
            'height_mm' => $height,
            'visible' => true,
            'data_token' => 'asset_number',
            'style' => ['foreground' => '#111827', 'background' => '#FFFFFF'],
            'when' => null,
        ];
    }

    /** @return array<string,mixed> */
    private static function barcode(string $id, float $x, float $y, float $w, float $h): array
    {
        return [
            'id' => $id,
            'type' => 'barcode',
            'x_mm' => $x,
            'y_mm' => $y,
            'width_mm' => $w,
            'height_mm' => $h,
            'visible' => true,
            'data_token' => 'asset_number',
            'symbology' => 'code128',
            'style' => ['foreground' => '#111827', 'background' => '#FFFFFF'],
            'when' => null,
        ];
    }
}
