<?php

declare(strict_types=1);

namespace App\Modules\Assets\Domain;

/** Validates and canonicalizes user-supplied label-stock geometry in millimetres. */
final class AssetStockProfileGeometry
{
    private const int MAX_MM = 5000_00;
    private const int MAX_GRID = 100;

    /**
     * @param array<string, mixed> $input
     * @return array{profile:array<string, mixed>, errors:array<string, string>}
     */
    public static function normalize(array $input, bool $requireComplete = false): array
    {
        $errors = [];
        $name = trim((string) ($input['profile_name'] ?? ''));
        if ($name === '' || mb_strlen($name, 'UTF-8') > 120) {
            $errors['profile_name'] = 'Profile name is required (maximum 120 characters).';
        }

        $width = self::dimension($input['label_width_mm'] ?? null, 'label_width_mm', $errors, true);
        $height = self::dimension($input['label_height_mm'] ?? null, 'label_height_mm', $errors, true);
        $media = trim((string) ($input['media_type'] ?? ''));
        if (!in_array($media, ['', 'sheet', 'roll'], true)) {
            $errors['media_type'] = 'Choose sheet or roll media.';
            $media = '';
        }
        if ($requireComplete && $media === '') {
            $errors['media_type'] = 'Select sheet or roll media before activating this profile.';
        }

        $profile = [
            'profile_name' => $name,
            'status' => 'draft',
            'media_type' => $media !== '' ? $media : null,
            'label_width_mm' => $width,
            'label_height_mm' => $height,
            'orientation' => null,
            'sheet_width_mm' => null,
            'sheet_height_mm' => null,
            'sheet_rows' => null,
            'sheet_columns' => null,
            'sheet_margin_top_mm' => null,
            'sheet_margin_bottom_mm' => null,
            'sheet_margin_left_mm' => null,
            'sheet_margin_right_mm' => null,
            'sheet_gap_x_mm' => null,
            'sheet_gap_y_mm' => null,
            'roll_width_mm' => null,
            'roll_feed_direction' => null,
            'roll_gap_mm' => null,
            'roll_continuous_media' => null,
            'roll_margin_left_mm' => null,
            'roll_margin_right_mm' => null,
            'preferred_printer_hint' => self::cleanOptional((string) ($input['preferred_printer_hint'] ?? ''), 160),
        ];

        if ($media === 'sheet') {
            $profile['orientation'] = trim((string) ($input['orientation'] ?? ''));
            if (!in_array($profile['orientation'], ['portrait', 'landscape'], true)) {
                $errors['orientation'] = 'Choose portrait or landscape orientation.';
            }
            $profile['sheet_width_mm'] = self::dimension($input['sheet_width_mm'] ?? null, 'sheet_width_mm', $errors, $requireComplete);
            $profile['sheet_height_mm'] = self::dimension($input['sheet_height_mm'] ?? null, 'sheet_height_mm', $errors, $requireComplete);
            $profile['sheet_rows'] = self::whole($input['sheet_rows'] ?? null, 'sheet_rows', $errors, $requireComplete);
            $profile['sheet_columns'] = self::whole($input['sheet_columns'] ?? null, 'sheet_columns', $errors, $requireComplete);
            foreach ([
                'sheet_margin_top_mm', 'sheet_margin_bottom_mm', 'sheet_margin_left_mm', 'sheet_margin_right_mm',
                'sheet_gap_x_mm', 'sheet_gap_y_mm',
            ] as $field) {
                $profile[$field] = self::dimension($input[$field] ?? '0', $field, $errors, false, true);
            }
            if ($requireComplete && $width !== null && $height !== null
                && $profile['sheet_width_mm'] !== null && $profile['sheet_height_mm'] !== null
                && $profile['sheet_rows'] !== null && $profile['sheet_columns'] !== null) {
                $needW = $profile['sheet_columns'] * (int) round((float) $width * 100)
                    + max(0, $profile['sheet_columns'] - 1) * (int) round((float) $profile['sheet_gap_x_mm'] * 100)
                    + (int) round(((float) $profile['sheet_margin_left_mm'] + (float) $profile['sheet_margin_right_mm']) * 100);
                $needH = $profile['sheet_rows'] * (int) round((float) $height * 100)
                    + max(0, $profile['sheet_rows'] - 1) * (int) round((float) $profile['sheet_gap_y_mm'] * 100)
                    + (int) round(((float) $profile['sheet_margin_top_mm'] + (float) $profile['sheet_margin_bottom_mm']) * 100);
                if ($needW > (int) round((float) $profile['sheet_width_mm'] * 100)) {
                    $errors['sheet_width_mm'] = 'Labels, horizontal gaps and side margins exceed the sheet width.';
                }
                if ($needH > (int) round((float) $profile['sheet_height_mm'] * 100)) {
                    $errors['sheet_height_mm'] = 'Labels, vertical gaps and top/bottom margins exceed the sheet height.';
                }
            }
        } elseif ($media === 'roll') {
            $profile['orientation'] = trim((string) ($input['orientation'] ?? ''));
            if (!in_array($profile['orientation'], ['portrait', 'landscape'], true)) {
                $errors['orientation'] = 'Choose portrait or landscape feed orientation.';
            }
            $profile['roll_width_mm'] = self::dimension($input['roll_width_mm'] ?? null, 'roll_width_mm', $errors, $requireComplete);
            $profile['roll_feed_direction'] = trim((string) ($input['roll_feed_direction'] ?? ''));
            if (!in_array($profile['roll_feed_direction'], ['', 'width_first', 'height_first'], true)) {
                $errors['roll_feed_direction'] = 'Choose a valid roll feed direction.';
            } elseif ($requireComplete && $profile['roll_feed_direction'] === '') {
                $errors['roll_feed_direction'] = 'Select the roll feed direction.';
            }
            $continuousRaw = $input['roll_continuous_media'] ?? '0';
            if (!in_array($continuousRaw, [true, 1, '1', false, 0, '0', ''], true)) {
                $errors['roll_continuous_media'] = 'Choose a valid continuous-media value.';
            }
            $continuous = in_array($continuousRaw, [true, 1, '1'], true);
            $profile['roll_continuous_media'] = $continuous;
            $profile['roll_gap_mm'] = self::dimension($input['roll_gap_mm'] ?? '0', 'roll_gap_mm', $errors, false, true);
            $profile['roll_margin_left_mm'] = self::dimension($input['roll_margin_left_mm'] ?? '0', 'roll_margin_left_mm', $errors, false, true);
            $profile['roll_margin_right_mm'] = self::dimension($input['roll_margin_right_mm'] ?? '0', 'roll_margin_right_mm', $errors, false, true);
            if ($continuous && $profile['roll_gap_mm'] !== '0.00') {
                $errors['roll_gap_mm'] = 'Continuous media must use a zero label gap.';
            }
            if ($requireComplete && $width !== null && $height !== null && $profile['roll_width_mm'] !== null) {
                $feedWidth = $profile['roll_feed_direction'] === 'height_first' ? $height : $width;
                $need = $feedWidth + (int) round(((float) $profile['roll_margin_left_mm'] + (float) $profile['roll_margin_right_mm']) * 100);
                if ($need > (int) round((float) $profile['roll_width_mm'] * 100)) {
                    $errors['roll_width_mm'] = 'Label width and side margins exceed the roll width.';
                }
            }
        }

        return ['profile' => $profile, 'errors' => $errors];
    }

    /** @param array<string, string> $errors */
    private static function dimension(mixed $raw, string $field, array &$errors, bool $required, bool $allowZero = false): ?string
    {
        $value = is_scalar($raw) ? trim((string) $raw) : '';
        if ($value === '' && !$required) {
            return $allowZero ? '0.00' : null;
        }
        if (preg_match('/\A\d{1,4}(?:\.\d{1,2})?\z/', $value) !== 1) {
            $errors[$field] = 'Enter a measurement in millimetres (maximum two decimal places).';
            return null;
        }
        $hundredths = (int) round((float) $value * 100);
        if (($allowZero ? $hundredths < 0 : $hundredths < 100) || $hundredths > self::MAX_MM) {
            $errors[$field] = $allowZero
                ? 'Measurement must be between 0 and 5,000 mm.'
                : 'Measurement must be greater than 0 and no more than 5,000 mm.';
            return null;
        }
        return number_format($hundredths / 100, 2, '.', '');
    }

    /** @param array<string, string> $errors */
    private static function whole(mixed $raw, string $field, array &$errors, bool $required): ?int
    {
        $value = is_scalar($raw) ? trim((string) $raw) : '';
        if ($value === '' && !$required) {
            return null;
        }
        if (preg_match('/\A\d{1,3}\z/', $value) !== 1 || (int) $value < 1 || (int) $value > self::MAX_GRID) {
            $errors[$field] = 'Enter a whole number of labels between 1 and 100.';
            return null;
        }
        return (int) $value;
    }

    private static function cleanOptional(string $raw, int $max): ?string
    {
        $value = trim($raw);
        return $value === '' ? null : mb_substr($value, 0, $max, 'UTF-8');
    }
}
