<?php

declare(strict_types=1);

namespace App\Platform\Identification;

use InvalidArgumentException;

/** Small self-contained Code 128B encoder and SVG bar renderer (ISO/IEC 15417 symbol patterns). */
final class Code128SvgRenderer
{
    private const float QUIET_ZONE_MM = 2.5;
    private const float MIN_MODULE_MM = 0.19;

    /** Symbol patterns 0–105 from the standardized Code 128 pattern table. */
    private const array PATTERNS = [
        '212222','222122','222221','121223','121322','131222','122213','122312','132212','221213',
        '221312','231212','112232','122132','122231','113222','123122','123221','223211','221132',
        '221231','213212','223112','312131','311222','321122','321221','312212','322112','322211',
        '212123','212321','232121','111323','131123','131321','112313','132113','132311','211313',
        '231113','231311','112133','112331','132131','113123','113321','133121','313121','211331',
        '231131','213113','213311','213131','311123','311321','331121','312113','312311','332111',
        '314111','221411','431111','111224','111422','121124','121421','141122','141221','112214',
        '112412','122114','122411','142112','142211','241211','221114','413111','241112','134111',
        '111242','121142','121241','114212','124112','124211','411212','421112','421211','212141',
        '214121','412121','111143','111341','131141','114113','114311','411113','411311','113141',
        '114131','311141','411131','211412','211214','211232',
    ];

    /**
     * @return array{symbols:list<int>,runs:list<array{bar:bool,modules:int}>,module_count:int}
     */
    public static function encode(string $value): array
    {
        $value = strtoupper(trim($value));
        if (preg_match('/\A[A-Z0-9][A-Z0-9-]{1,38}\z/', $value) !== 1) {
            throw new InvalidArgumentException('Code 128 asset value must be a valid uppercase asset number.');
        }

        $data = [];
        foreach (str_split($value) as $char) {
            $data[] = ord($char) - 32;
        }
        $checksum = 104;
        foreach ($data as $index => $symbol) {
            $checksum += ($index + 1) * $symbol;
        }
        $symbols = [104, ...$data, $checksum % 103, 106];
        $runs = [];
        foreach ($symbols as $symbol) {
            $pattern = $symbol === 106 ? '2331112' : (self::PATTERNS[$symbol] ?? null);
            if (!is_string($pattern)) {
                throw new InvalidArgumentException('Unsupported Code 128 symbol.');
            }
            foreach (str_split($pattern) as $index => $width) {
                $runs[] = ['bar' => $index % 2 === 0, 'modules' => (int) $width];
            }
        }
        $moduleCount = array_sum(array_column($runs, 'modules'));
        return ['symbols' => $symbols, 'runs' => $runs, 'module_count' => $moduleCount];
    }

    public static function minimumWidthMm(string $value): float
    {
        $encoded = self::encode($value);
        $minimum = $encoded['module_count'] * self::MIN_MODULE_MM + 2 * self::QUIET_ZONE_MM;
        return ceil(($minimum - 1.0e-9) * 100) / 100;
    }

    public static function renderSvg(
        string $value,
        float $xMm,
        float $yMm,
        float $widthMm,
        float $heightMm,
        string $foreground = '#111827',
        string $background = '#FFFFFF',
    ): string {
        self::validateColor($foreground);
        self::validateColor($background);
        if ($widthMm <= 0 || $heightMm <= 0) {
            throw new InvalidArgumentException('Code 128 output dimensions must be positive.');
        }
        $encoded = self::encode($value);
        $available = $widthMm - 2 * self::QUIET_ZONE_MM;
        $moduleWidth = $available / $encoded['module_count'];
        if ($moduleWidth + 1.0e-9 < self::MIN_MODULE_MM) {
            throw new InvalidArgumentException(sprintf(
                'Code 128 needs at least %.2f mm width for this asset number; the template provides %.2f mm.',
                self::minimumWidthMm($value),
                $widthMm,
            ));
        }

        $safeForeground = strtoupper($foreground);
        $safeBackground = strtoupper($background);
        $parts = [sprintf(
            '<g aria-label="Code 128 barcode"><rect x="%.2f" y="%.2f" width="%.2f" height="%.2f" fill="%s"/>',
            $xMm, $yMm, $widthMm, $heightMm, $safeBackground,
        )];
        $cursor = $xMm + self::QUIET_ZONE_MM;
        foreach ($encoded['runs'] as $run) {
            $runWidth = $moduleWidth * $run['modules'];
            if ($run['bar']) {
                $parts[] = sprintf(
                    '<rect x="%.4f" y="%.2f" width="%.4f" height="%.2f" fill="%s"/>',
                    $cursor, $yMm, $runWidth, $heightMm, $safeForeground,
                );
            }
            $cursor += $runWidth;
        }
        $parts[] = '</g>';
        return implode('', $parts);
    }

    private static function validateColor(string $color): void
    {
        if (preg_match('/\A#[0-9A-Fa-f]{6}\z/', $color) !== 1) {
            throw new InvalidArgumentException('SVG color must be a six-digit hexadecimal value.');
        }
    }
}
