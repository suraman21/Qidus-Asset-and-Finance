<?php

declare(strict_types=1);

namespace App\Platform\Identification;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Data\QRMatrix;
use chillerlan\QRCode\Output\QRMarkupSVG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use InvalidArgumentException;

/**
 * Generates pure SVG QR codes backed by chillerlan/php-qrcode v6.
 * Uses only ext-mbstring (no GD required) and emits explicit fill attributes
 * with no <style>, inline style=, or <script> elements for strict CSP safety.
 */
final class QrCodeRenderer
{
    /**
     * Builds the opaque, non-confidential asset QR payload per PRD §9.3 & §14.2.
     * Never encodes values, custodian names, serial numbers, or internal URLs/secrets.
     */
    public static function assetPayload(string $assetNumber): string
    {
        $code = strtoupper(trim($assetNumber));
        if (preg_match('/^[A-Z0-9][A-Z0-9\-]{1,38}$/', $code) !== 1) {
            throw new InvalidArgumentException('Invalid asset code for QR payload.');
        }
        return 'QIDUS:ASSET:' . $code;
    }

    /**
     * Builds the opaque, non-confidential custody certificate verification QR payload
     * (A-08, PRD §9.3 & §14.2). Never encodes custodian names, values, or secrets.
     */
    public static function custodyPayload(string $referenceCode): string
    {
        $code = strtoupper(trim($referenceCode));
        if (preg_match('/^[A-Z0-9][A-Z0-9\-]{1,38}$/', $code) !== 1) {
            throw new InvalidArgumentException('Invalid custody reference code for QR payload.');
        }
        return 'QIDUS:CUSTODY:' . $code;
    }

    /** Renders a standalone XML SVG string suitable for image/svg+xml responses. */
    public static function renderSvg(
        string $payload,
        bool $includeXmlHeader = true,
        string $foreground = '#000000',
        string $background = '#FFFFFF',
    ): string {
        if (preg_match('/\A#[0-9A-Fa-f]{6}\z/', $foreground) !== 1
            || preg_match('/\A#[0-9A-Fa-f]{6}\z/', $background) !== 1) {
            throw new InvalidArgumentException('QR foreground and background must be six-digit hexadecimal colors.');
        }
        $foreground = strtoupper($foreground);
        $background = strtoupper($background);
        if (trim($payload) === '' || strlen($payload) > 256) {
            throw new InvalidArgumentException('QR payload must be between 1 and 256 bytes.');
        }

        $options = new QROptions([
            'outputInterface' => QRMarkupSVG::class,
            'outputBase64' => false,
            'eccLevel' => EccLevel::M,
            'addQuietzone' => true,
            'quietzoneSize' => 2,
            'drawLightModules' => false,
            'connectPaths' => true,
            'svgUseFillAttributes' => true,
            'svgAddXmlHeader' => $includeXmlHeader,
            'svgDefs' => '',
            'moduleValues' => array_fill_keys([
                QRMatrix::M_DARKMODULE, QRMatrix::M_DATA_DARK, QRMatrix::M_FINDER_DARK,
                QRMatrix::M_SEPARATOR_DARK, QRMatrix::M_ALIGNMENT_DARK, QRMatrix::M_TIMING_DARK,
                QRMatrix::M_FORMAT_DARK, QRMatrix::M_VERSION_DARK, QRMatrix::M_QUIETZONE_DARK,
                QRMatrix::M_LOGO_DARK, QRMatrix::M_FINDER_DOT,
            ], $foreground),
        ]);

        $svg = (string) (new QRCode($options))->render($payload);
        // Add an explicit background rect behind paths for dark-mode/print readability.
        if (preg_match('/viewBox="0 0 (\d+) (\d+)"/', $svg, $m) === 1) {
            $bg = sprintf('<rect width="%s" height="%s" fill="%s"/>', $m[1], $m[2], $background);
            $svg = preg_replace('/(<svg\b[^>]*>)/', '$1' . "\n" . $bg, $svg, 1) ?? $svg;
        }
        return $svg;
    }
}
