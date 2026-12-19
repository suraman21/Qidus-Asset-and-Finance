# Ethiopic report PDF

Track D PR #29 adds a dedicated private PDF download to report detail pages at `GET /asset/reports/{slug}/pdf`.

## Rendering and security

- Uses `dompdf/dompdf` 3.1.6 or later, resolved through Composer; the tested lockfile must pin a patched release.
- Requires PHP extension `ext-dom` in addition to existing `ext-mbstring`; the CI and cPanel Composer-install jobs enable DOM.
- Bundles official `NotoSansEthiopic-Regular.ttf` from Noto Ethiopic release `NotoSansEthiopic-v2.102`; its SIL Open Font License 1.1 notice is shipped in `resources/fonts/OFL-1.1.txt`.
- Uses an inline, self-contained report template. All report data and labels are escaped before rendering; only local, fixed template content is included.
- Dompdf has remote resources, JavaScript and embedded PHP disabled. The local font is under the application-root chroot. Temporary files/font cache live under private `storage/cache/dompdf` and `storage/tmp/dompdf` directories.
- PDF generation requires both report view and report export permission, is capped at `AssetReportRepository::PRINT_MAX_ROWS` (1,000), and records a `report.exported` audit event with format `pdf`.
- Response uses `application/pdf`, attachment disposition, `nosniff`, and `Cache-Control: no-store, private`.

Browser print/save-as-PDF remains available as a separate action; the direct PDF endpoint provides a server-generated, font-embedded file for consistent Ethiopic output.
