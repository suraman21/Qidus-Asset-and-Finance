<?php

declare(strict_types=1);

namespace App\Platform\Documents\Domain;

use finfo;
use ZipArchive;

/**
 * Strict upload validation and optional GD image re-encoding (PRD §9.2, §12.4).
 *
 * Enforces:
 * - byte-size bounds (rejects 0-byte files and > MAX_BYTES)
 * - strict extension allowlist (rejects executable/active extensions incl. php, svg, html, js, docm, xlsm)
 * - forbidden inner extension segments (e.g. invoice.php.jpg)
 * - exact magic-byte / OOXML structure signatures (with macro rejection)
 * - PHP finfo MIME cross-check when ext-fileinfo is available
 * - decompression-bomb pixel guard + GD re-encoding for JPEG/PNG/WebP when ext-gd is available
 * - RFC 5987 Content-Disposition formatting (safe against header injection)
 */
final class DocumentFileValidator
{
    public const int MAX_BYTES = 10485760; // 10 MiB
    public const int MAX_IMAGE_DIM = 12000;
    public const int MAX_IMAGE_PIXELS = 64000000;
    public const string ACCEPT_ATTR = '.pdf,.jpg,.jpeg,.png,.webp,.txt,.csv,.docx,.xlsx';

    /** @var array<string, array{mime:string, finfo:list<string>, is_image:bool}> */
    public const array ALLOWED_TYPES = [
        'pdf' => [
            'mime' => 'application/pdf',
            'finfo' => ['application/pdf', 'application/x-pdf'],
            'is_image' => false,
        ],
        'jpg' => [
            'mime' => 'image/jpeg',
            'finfo' => ['image/jpeg', 'image/pjpeg'],
            'is_image' => true,
        ],
        'png' => [
            'mime' => 'image/png',
            'finfo' => ['image/png', 'image/x-png'],
            'is_image' => true,
        ],
        'webp' => [
            'mime' => 'image/webp',
            'finfo' => ['image/webp'],
            'is_image' => true,
        ],
        'txt' => [
            'mime' => 'text/plain; charset=utf-8',
            'finfo' => ['text/plain'],
            'is_image' => false,
        ],
        'csv' => [
            'mime' => 'text/csv; charset=utf-8',
            'finfo' => ['text/plain', 'text/csv', 'text/x-csv', 'application/csv', 'text/comma-separated-values'],
            'is_image' => false,
        ],
        'docx' => [
            'mime' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'finfo' => [
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'application/zip',
                'application/x-zip-compressed',
            ],
            'is_image' => false,
        ],
        'xlsx' => [
            'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'finfo' => [
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'application/zip',
                'application/x-zip-compressed',
            ],
            'is_image' => false,
        ],
    ];

    /** @var list<string> */
    private const array FORBIDDEN_SEGMENTS = [
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'pht',
        'exe', 'dll', 'com', 'bat', 'cmd', 'msi', 'sh', 'bash', 'zsh', 'ps1',
        'js', 'mjs', 'cjs', 'vbs', 'jar', 'jsp', 'jspx', 'asp', 'aspx', 'cgi', 'pl', 'py', 'rb',
        'html', 'htm', 'xhtml', 'shtml', 'svg', 'svgz', 'xml', 'xsl', 'swf', 'htaccess', 'htpasswd',
        'docm', 'xlsm', 'pptm', 'dotm',
    ];

    public function __construct(
        private readonly int $maxBytes = self::MAX_BYTES,
        private readonly bool $reencodeImages = true,
    ) {
    }

    public function maxBytes(): int
    {
        return $this->maxBytes;
    }

    public static function mapUploadError(int $code): ?string
    {
        return match ($code) {
            UPLOAD_ERR_OK => null,
            UPLOAD_ERR_NO_FILE => 'Choose a file to upload.',
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The selected file exceeds the maximum allowed upload size.',
            UPLOAD_ERR_PARTIAL => 'The file was only partially uploaded. Please try again.',
            default => 'The file upload could not be completed on the server.',
        };
    }

    /**
     * Validates a staged file on disk and optionally re-encodes raster images to strip
     * metadata and trailing payloads. Callers MUST unlink `source_path` when `cleanup_temp` is true.
     *
     * @return array{
     *     canonical_ext: string,
     *     mime_type: string,
     *     original_filename: string,
     *     size_bytes: int,
     *     sha256: string,
     *     is_image: bool,
     *     is_reencoded: bool,
     *     source_path: string,
     *     cleanup_temp: bool
     * }
     */
    public function validateAndPrepare(string $tmpPath, string $clientFilename): array
    {
        if (!is_file($tmpPath) || !is_readable($tmpPath)) {
            throw new DocumentValidationException(['file' => 'Uploaded file could not be read.']);
        }

        $size = filesize($tmpPath);
        if ($size === false || $size <= 0) {
            throw new DocumentValidationException(['file' => 'Empty files cannot be uploaded.']);
        }
        if ($size > $this->maxBytes) {
            throw new DocumentValidationException([
                'file' => 'File exceeds the maximum allowed size of ' . DocumentCatalog::formatBytes($this->maxBytes) . '.',
            ]);
        }

        $sanitized = self::sanitizeFilename($clientFilename);
        $ext = self::extractCanonicalExtension($sanitized);
        if ($ext === null || !isset(self::ALLOWED_TYPES[$ext])) {
            throw new DocumentValidationException([
                'file' => 'Unsupported file type. Allowed formats: PDF, JPG, PNG, WebP, TXT, CSV, DOCX, and XLSX.',
            ]);
        }

        if (self::hasForbiddenInnerSegment($sanitized)) {
            throw new DocumentValidationException([
                'file' => 'Filename contains a restricted executable or active-content extension.',
            ]);
        }

        $spec = self::ALLOWED_TYPES[$ext];

        // 1. Magic-byte / structural signature verification.
        $this->assertSignatureMatches($tmpPath, $ext);

        // 2. PHP Fileinfo MIME cross-check.
        if (class_exists(finfo::class)) {
            $fi = new finfo(FILEINFO_MIME_TYPE);
            $detected = $fi->file($tmpPath);
            if (!is_string($detected) || !in_array(strtolower(trim($detected)), $spec['finfo'], true)) {
                throw new DocumentValidationException([
                    'file' => 'File contents do not match the .' . $ext . ' file extension.',
                ]);
            }
        }

        $sourcePath = $tmpPath;
        $cleanupTemp = false;
        $isReencoded = false;
        $finalSize = (int) $size;

        // 3. Raster image geometry check & optional GD re-encoding.
        if ($spec['is_image']) {
            $this->assertValidImageDimensions($tmpPath, $ext);
            if ($this->reencodeImages) {
                $reencoded = $this->tryReencodeImage($tmpPath, $ext);
                if ($reencoded !== null) {
                    $rSize = filesize($reencoded);
                    if ($rSize === false || $rSize <= 0 || $rSize > $this->maxBytes) {
                        @unlink($reencoded);
                        if ($rSize !== false && $rSize > $this->maxBytes) {
                            throw new DocumentValidationException([
                                'file' => 'Processed image exceeds the maximum allowed size of ' . DocumentCatalog::formatBytes($this->maxBytes) . '.',
                            ]);
                        }
                    } else {
                        $sourcePath = $reencoded;
                        $cleanupTemp = true;
                        $isReencoded = true;
                        $finalSize = (int) $rSize;
                    }
                }
            }
        }

        $hash = hash_file('sha256', $sourcePath);
        if (!is_string($hash) || strlen($hash) !== 64) {
            if ($cleanupTemp) {
                @unlink($sourcePath);
            }
            throw new DocumentValidationException(['file' => 'Could not compute file integrity checksum.']);
        }

        return [
            'canonical_ext' => $ext,
            'mime_type' => $spec['mime'],
            'original_filename' => $sanitized !== '' ? $sanitized : ('document.' . $ext),
            'size_bytes' => $finalSize,
            'sha256' => strtolower($hash),
            'is_image' => $spec['is_image'],
            'is_reencoded' => $isReencoded,
            'source_path' => $sourcePath,
            'cleanup_temp' => $cleanupTemp,
        ];
    }

    public static function sanitizeFilename(string $raw): string
    {
        $name = str_replace(["\0", "\r", "\n"], '', $raw);
        // Strip any client-supplied directory components (both POSIX and Windows separators).
        $name = preg_replace('/^.*[\/\\\\]/u', '', $name) ?? $name;
        $name = preg_replace('/[\x00-\x1F\x7F]+/u', '', $name) ?? $name;
        $name = trim($name, " \t.");
        if ($name === '') {
            return '';
        }
        if (mb_strlen($name, 'UTF-8') > 180) {
            $dot = mb_strrpos($name, '.', 0, 'UTF-8');
            if ($dot !== false && $dot > 0) {
                $ext = mb_substr($name, $dot, null, 'UTF-8');
                $stem = mb_substr($name, 0, max(1, 180 - mb_strlen($ext, 'UTF-8')), 'UTF-8');
                $name = $stem . $ext;
            } else {
                $name = mb_substr($name, 0, 180, 'UTF-8');
            }
        }
        return $name;
    }

    public static function extractCanonicalExtension(string $filename): ?string
    {
        $dot = strrpos($filename, '.');
        if ($dot === false || $dot === 0 || $dot === strlen($filename) - 1) {
            return null;
        }
        $ext = strtolower(substr($filename, $dot + 1));
        if ($ext === 'jpeg') {
            return 'jpg';
        }
        return $ext !== '' ? $ext : null;
    }

    public static function hasForbiddenInnerSegment(string $filename): bool
    {
        $parts = explode('.', $filename);
        if (count($parts) <= 2) {
            return false;
        }
        // Check all segments except the leading stem and the final extension (already allowlisted).
        for ($i = 1, $limit = count($parts) - 1; $i < $limit; $i++) {
            $seg = strtolower(trim($parts[$i]));
            if ($seg !== '' && in_array($seg, self::FORBIDDEN_SEGMENTS, true)) {
                return true;
            }
        }
        return false;
    }

    public static function contentDisposition(string $originalFilename, bool $inline): string
    {
        $safe = self::sanitizeFilename($originalFilename);
        if ($safe === '') {
            $safe = 'document';
        }
        $ascii = preg_replace('/[^A-Za-z0-9._ -]+/', '_', $safe) ?? 'document';
        $ascii = trim(str_replace(['"', '\\', ';'], '_', $ascii));
        if ($ascii === '' || $ascii === '.') {
            $ascii = 'document';
        }
        $disposition = $inline ? 'inline' : 'attachment';
        return sprintf('%s; filename="%s"; filename*=UTF-8\'\'%s', $disposition, $ascii, rawurlencode($safe));
    }

    public static function generateStorageKey(string $canonicalExt): string
    {
        return gmdate('Y/m') . '/' . bin2hex(random_bytes(16)) . '.' . strtolower($canonicalExt);
    }

    private function assertSignatureMatches(string $path, string $ext): void
    {
        $fh = @fopen($path, 'rb');
        if (!is_resource($fh)) {
            throw new DocumentValidationException(['file' => 'Uploaded file could not be read.']);
        }
        $head = (string) fread($fh, 16);
        fclose($fh);

        if ($ext === 'pdf') {
            if (!str_starts_with($head, '%PDF-')) {
                throw new DocumentValidationException(['file' => 'File does not have a valid PDF signature.']);
            }
            return;
        }
        if ($ext === 'jpg') {
            if (!str_starts_with($head, "\xFF\xD8\xFF")) {
                throw new DocumentValidationException(['file' => 'File does not have a valid JPEG image signature.']);
            }
            return;
        }
        if ($ext === 'png') {
            if (!str_starts_with($head, "\x89PNG\r\n\x1A\n")) {
                throw new DocumentValidationException(['file' => 'File does not have a valid PNG image signature.']);
            }
            return;
        }
        if ($ext === 'webp') {
            if (strlen($head) < 12 || substr($head, 0, 4) !== 'RIFF' || substr($head, 8, 4) !== 'WEBP') {
                throw new DocumentValidationException(['file' => 'File does not have a valid WebP image signature.']);
            }
            return;
        }
        if ($ext === 'docx' || $ext === 'xlsx') {
            if (!str_starts_with($head, "PK\x03\x04")) {
                throw new DocumentValidationException(['file' => 'File is not a valid ' . strtoupper($ext) . ' document.']);
            }
            $requiredEntry = $ext === 'docx' ? 'word/document.xml' : 'xl/workbook.xml';
            $macroEntry = $ext === 'docx' ? 'word/vbaProject.bin' : 'xl/vbaProject.bin';
            if (class_exists(ZipArchive::class)) {
                $zip = new ZipArchive();
                if ($zip->open($path, ZipArchive::RDONLY) !== true) {
                    throw new DocumentValidationException(['file' => 'File is not a valid ' . strtoupper($ext) . ' archive.']);
                }
                $hasTypes = $zip->locateName('[Content_Types].xml') !== false;
                $hasBody = $zip->locateName($requiredEntry) !== false;
                $hasMacro = $zip->locateName($macroEntry) !== false;
                $zip->close();
                if (!$hasTypes || !$hasBody) {
                    throw new DocumentValidationException(['file' => 'File is not a valid ' . strtoupper($ext) . ' document.']);
                }
                if ($hasMacro) {
                    throw new DocumentValidationException(['file' => 'Macro-enabled Office files are not permitted.']);
                }
            } else {
                $raw = (string) file_get_contents($path);
                if (!str_contains($raw, '[Content_Types].xml') || !str_contains($raw, $requiredEntry)) {
                    throw new DocumentValidationException(['file' => 'File is not a valid ' . strtoupper($ext) . ' document.']);
                }
                if (str_contains($raw, $macroEntry)) {
                    throw new DocumentValidationException(['file' => 'Macro-enabled Office files are not permitted.']);
                }
            }
            return;
        }
        if ($ext === 'txt' || $ext === 'csv') {
            $fhText = @fopen($path, 'rb');
            if (!is_resource($fhText)) {
                throw new DocumentValidationException(['file' => 'Uploaded file could not be read.']);
            }
            $sample = (string) fread($fhText, 65536);
            $hasNul = str_contains($sample, "\0");
            while (!$hasNul && !feof($fhText)) {
                $chunk = (string) fread($fhText, 65536);
                if (str_contains($chunk, "\0")) {
                    $hasNul = true;
                }
            }
            fclose($fhText);
            if ($hasNul || !mb_check_encoding($sample, 'UTF-8')) {
                throw new DocumentValidationException(['file' => 'Text and CSV files must be valid UTF-8 plain text without binary bytes.']);
            }
            if (preg_match('/(?:<\?(?:php|=)|<!doctype\b|<html\b|<script\b|<svg\b|<iframe\b|<object\b|<embed\b)/i', $sample) === 1) {
                throw new DocumentValidationException(['file' => 'Active script or HTML/SVG content is not allowed in uploaded text files.']);
            }
        }
    }

    private function assertValidImageDimensions(string $path, string $ext): void
    {
        $info = @getimagesize($path);
        if (!is_array($info)) {
            throw new DocumentValidationException(['file' => 'Uploaded image file is corrupt or unreadable.']);
        }
        $width = (int) ($info[0] ?? 0);
        $height = (int) ($info[1] ?? 0);
        $type = (int) ($info[2] ?? 0);
        $expectedType = match ($ext) {
            'jpg' => IMAGETYPE_JPEG,
            'png' => IMAGETYPE_PNG,
            'webp' => IMAGETYPE_WEBP,
            default => 0,
        };
        if ($type !== $expectedType) {
            throw new DocumentValidationException(['file' => 'Image format does not match its file extension.']);
        }
        if ($width < 1 || $height < 1 || $width > self::MAX_IMAGE_DIM || $height > self::MAX_IMAGE_DIM || ($width * $height) > self::MAX_IMAGE_PIXELS) {
            throw new DocumentValidationException(['file' => 'Image dimensions exceed the maximum permitted resolution.']);
        }
    }

    private function tryReencodeImage(string $path, string $ext): ?string
    {
        $src = match ($ext) {
            'jpg' => function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($path) : false,
            'png' => function_exists('imagecreatefrompng') ? @imagecreatefrompng($path) : false,
            'webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            default => false,
        };
        if ($src === false) {
            return null;
        }

        if ($ext === 'jpg' && function_exists('exif_read_data') && function_exists('imagerotate')) {
            $exif = @exif_read_data($path, 'IFD0');
            $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
            $rotated = match ($orientation) {
                3 => @imagerotate($src, 180, 0),
                6 => @imagerotate($src, -90, 0),
                8 => @imagerotate($src, 90, 0),
                default => false,
            };
            if ($rotated !== false) {
                $src = $rotated;
            }
        }

        $w = imagesx($src);
        $h = imagesy($src);
        if ($w < 1 || $h < 1 || !function_exists('imagecreatetruecolor')) {
            return null;
        }

        $dst = @imagecreatetruecolor($w, $h);
        if ($dst === false) {
            return null;
        }
        if ($ext === 'png' || $ext === 'webp') {
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
            if ($transparent !== false) {
                imagefilledrectangle($dst, 0, 0, $w, $h, $transparent);
            }
        }
        imagecopy($dst, $src, 0, 0, 0, 0, $w, $h);

        $tmpOut = tempnam(sys_get_temp_dir(), 'qdoc_');
        if ($tmpOut === false) {
            return null;
        }

        $ok = match ($ext) {
            'jpg' => function_exists('imagejpeg') ? @imagejpeg($dst, $tmpOut, 88) : false,
            'png' => function_exists('imagepng') ? @imagepng($dst, $tmpOut, 6) : false,
            'webp' => function_exists('imagewebp') ? @imagewebp($dst, $tmpOut, 86) : false,
            default => false,
        };
        if (!$ok) {
            @unlink($tmpOut);
            return null;
        }
        return $tmpOut;
    }
}
