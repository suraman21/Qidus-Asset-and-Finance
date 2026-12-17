# Dependency Register

**Status:** locked in `composer.lock` (with matching PHP 8.5 `--no-dev` `vendor/` committed and checked by `identity-auth.yml`). The Architecture Baseline (`docs/architecture/reference/finance_asset_platform_architecture_baseline.pdf`, §3 & §9.2) requires license/security review and target-host validation before production sign-off.

## Runtime dependencies (`composer.json`)

| Package | Constraint | License | Extra PHP ext. | Purpose & platform adapter | Slice |
|---|---|---|---|---|---|
| `slim/slim` | `^4.14` | MIT | none | Web routes and PSR-7 request handling (`public/index.php`) | Identity foundation |
| `slim/psr7` | `^1.7` | MIT | none | PSR-7 HTTP message implementation | Identity foundation |
| `php-di/php-di` | `^7.0` | MIT | none | PSR-11 dependency container | Identity foundation |
| `laminas/laminas-authentication` | `^2.18` | BSD-3-Clause | none | Authentication adapter/result contract (`UsernamePasswordAdapter`) | Identity foundation |
| `casbin/casbin` | `^4.0` | Apache-2.0 | none | Server-side RBAC policy engine (`CasbinAuthorizer`, `PdoCasbinAdapter`) | Identity foundation |
| `robmorgan/phinx` | `^0.16` | MIT | none | Versioned MariaDB migrations (`database/migrations/`) | Identity foundation |
| `brick/money` | `^0.15` | MIT | none | Exact ETB currency arithmetic & half-up rounding (`App\Platform\Money\EtbMoney`) | Fixed Assets core |
| `brick/math` | `^1.0` | MIT | none | Arbitrary-precision decimal math backing `EtbMoney` (`RoundingMode::HalfUp`) | Fixed Assets core |
| `chillerlan/php-qrcode` | `^6.0` | MIT / Apache-2.0 | `ext-mbstring` (SVG only; GD not required) | Opaque SVG QR codes for asset labels (`App\Platform\Identification\QrCodeRenderer`) | Fixed Assets core |
| `melakudemeke/kenat-php` | `^1.0` | MIT | `ext-json` | Bidirectional Ethiopian ↔ Gregorian calendar & Pagume/leap-year rules (`App\Platform\Calendar\EthiopianCalendar`) | Fixed Assets core |
| `symfony/workflow` | `^7.4` (LTS) | MIT | none | Explicit state-machine transitions for fixed assets (`App\Modules\Assets\Domain\AssetStatusWorkflow`) | Fixed Assets core |
| `monolog/monolog` | `^3.0` | MIT | none | Structured technical logs under `storage/logs/app.log` (`App\Platform\Logging\AppLogger`) | Fixed Assets core |

## Self-hosted static frontend assets (no CDN / no npm runtime)

| Asset | Source / version | License | Verification | Purpose | Slice |
|---|---|---|---|---|---|
| `public/assets/fonts/noto-sans-ethiopic-wght-normal.woff2` | `@fontsource-variable/noto-sans-ethiopic` `5.3.1` | OFL-1.1 (`public/assets/fonts/OFL-NotoSansEthiopic.txt`) | `198,324` B, `wOF2`, SHA-256 `ca2b45a582e89f9bb2a96d955039db5c413eb439b0b73ee56a6c1fd26b15cbe1` | Self-hosted variable Ethiopic sans-serif font (weights 100–900) for Amharic (`am`) typography under strict `default-src 'self'` CSP | Amharic i18n & Ethiopian datepicker |
| `public/assets/js/ethiopian-datepicker.js` | First-party vanilla JS (aligned with `melakudemeke/kenat-php` `v1.0.3` JDN arithmetic) | Repository license | Strict CSP `script-src 'self'` (loaded only on `/asset/register/new` and `/asset/items/{id}?panel=edit`); no inline scripts or styles | Reusable Ethiopian-only (13-month + Pagume) progressive-enhancement datepicker UI backed by server-side `EthiopianCalendar::pickerConfig()` | Amharic i18n & Ethiopian datepicker |

*Note:* `kenat-ui` was evaluated and intentionally not added because it targets React/JSX with a Node build chain; Qidus remains server-rendered PHP with zero Node runtime and reuses the already-installed `melakudemeke/kenat-php` package directly.

## Development dependencies

| Package | Constraint | License | Purpose |
|---|---|---|---|
| `phpunit/phpunit` | `^12.0` | BSD-3-Clause | Unit and MariaDB integration test runner (`composer test`) |

## Deferred Architecture Baseline candidates (not yet added)

Added only when their owning vertical slice is implemented and target-host extensions are verified:
- `league/flysystem` (Document Centre `S-03` & attachments)
- `intervention/image` v3 (asset photo thumbnails; requires GD)
- `dompdf/dompdf` (printable PDF handover certificate `A-08` & Ethiopic-font reports; LGPL-2.1 review + Ethiopic font proof)
- `phpoffice/phpspreadsheet` (XLSX import/export; requires `ext-zip`, `ext-xml`)
- `teamtnt/tntsearch` (full-text Amharic search; requires `pdo_sqlite` check & SSMS tokenizer verification)
- `picqer/php-barcode-generator` (linear barcodes; LGPL-3.0 review required)
- `symfony/validator`, `symfony/cache`, `phpmailer/phpmailer`, `guzzlehttp/guzzle`, `zircote/swagger-php`

## cPanel `vendor/` & `composer.lock` delivery

`composer.lock` and the matching production-only `vendor/` tree (built on PHP 8.5 with `composer --no-dev --prefer-dist --optimize-autoloader`, without dev packages) are committed directly in the repository so cPanel `git pull` deploys dependencies automatically without running Composer on the host. `.github/workflows/identity-auth.yml` validates `composer.lock` against `composer.json`, verifies that the committed `vendor/` loads cleanly and contains the exact locked production packages (0 dev packages), runs tests using `composer install`, and also builds a fresh locked **`qidus-cpanel-vendor-php85.zip`** backup artifact (30-day retention). Whenever `composer.json` changes, regenerate and commit `composer.lock` and `vendor/` together.
