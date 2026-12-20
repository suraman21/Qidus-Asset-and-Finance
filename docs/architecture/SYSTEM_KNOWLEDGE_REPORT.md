# Qidus Asset and Finance — System Knowledge Report (Codebase Archaeology)

**Method:** Source-of-truth only. Every conclusion below cites the file/symbol where it was verified.
**Confidence:** `VERIFIED` = directly demonstrated by source · `HIGH CONFIDENCE` = supported by multiple references · `INFERENCE — REQUIRES VERIFICATION` = reasonable but not proven · `UNKNOWN — NOT VERIFIED FROM SOURCE` = insufficient evidence.
**Scope of this phase:** Understanding only. No production code was modified, refactored, or fixed. Bugs/debt are documented, not changed.
**Branch examined:** `arena/3982b45c-qidus-asset-and-finance` (base `8614c1a`).
**Scale verified:** 139 PHP files under `app/` (~34k lines), 48 PHP views under `resources/views/`, 15 Phinx migrations, 8 SQL schema files, 39 test files, 1,142-line `public/index.php` front controller.

> **Acknowledgment (per §39):** Understood — codebase is the source of truth; understand first, verify second, modify only afterward. No assumptions from framework conventions, names, or docs. Gaps are marked UNKNOWN/INFERENCE.

---

## A. Executive System Summary

**VERIFIED:** Qidus is a **standalone, server-rendered PHP 8.5 modular monolith** for Ethiopian asset, inventory, and procurement operations, with platform identity/RBAC, bilingual (English/Amharic) UI, Ethiopian-calendar business dates, and exact ETB money handling. It is **not** a REST API, mobile app, or SaaS multi-tenant system.

What actually exists and runs today:

- **Identity & access:** First-run installer (`/install`), username/password login (`/login`), PHP session auth, Casbin RBAC with 14 built-in roles (10 active, 4 Finance roles `planned`/default-deny), strict `super_admin` technical isolation from all `/asset/*` business routes.
- **Fixed Assets:** Register (bulk, up to 15 lines / 100 assets), detail + status lifecycle, custody assign/transfer/return with handover certificates + QR, maintenance work orders, disposal requests, unified approvals inbox, hierarchical locations (6 levels), categories, numbering config, department settings.
- **Inventory:** Catalogue (consumable/reusable), unit conversions, stock balances per location, receive/issue/return movements, adjustments with approval, stocktakes with count → submit → approve-and-post (auto-generates adjustments + movements).
- **Procurement:** Suppliers, purchase requests (draft → submit → approve/reject/return/cancel, mirrored into `asset_requests`), quotations, purchase orders (only from approved PRs), goods receipts (GRNs) with per-line posting into Inventory or Fixed Assets.
- **Shared platform:** Polymorphic Document Centre (private file storage), append-only business audit + security audit, Amharic-normalized global search (MariaDB-backed index + CLI reindex), reports (HTML/print/PDF/CSV), notifications inbox + DB job queue (only handler: daily prune), Ethiopian datepicker, CSV exports, QR labels.
- **Finance:** **Not implemented.** `app/Modules/Finance/` contains only 12 `.gitkeep` placeholders; `resources/views/finance/` is empty; there are zero Finance routes, tables, use cases, or lang files. The 31 design images `F-01…F-31` and 4 Finance roles in `PermissionCatalog` are requirements/scaffolding, not running code. `finance_reference` / `payment_status` fields exist only as free-text links from maintenance/POs to a future Finance module.

**VERIFIED — entry & rendering:** Single front controller `public/index.php` (Slim 4) → per-controller `requireAccess()` → UseCase (validation + transaction + audit) → Repository (PDO prepared statements) → MariaDB/MySQL. Views are plain PHP (`require` + `ob_start` + `extract`), no template engine, no frontend framework, no JS state management (only `ethiopian-datepicker.js`).

---

## B. Technology Stack (all VERIFIED from manifests/imports/config)

| Layer | Technology | Evidence |
|---|---|---|
| Language/runtime | PHP `>=8.5`, `declare(strict_types=1)` everywhere | `composer.json` `require.php`, every `app/**/*.php` |
| HTTP framework | Slim 4 (`slim/slim ^4.14`, `slim/psr7 ^1.7`) | `composer.json`, `public/index.php` `AppFactory::create()`, `addRoutingMiddleware()` |
| DI container | PHP-DI `^7.0` (minimal use: `Settings`, `PDO`, `SessionManager` only) | `composer.json`, `public/index.php` `ContainerBuilder` |
| DB access | PDO MySQL, `ERRMODE_EXCEPTION`, native prepares (`EMULATE_PREPARES=false`), `utf8mb4_unicode_ci` | `app/Core/Database/PdoFactory.php`, `app/Core/Config/Settings.php::databaseDsn()` |
| DB | MariaDB/MySQL (InnoDB, `DATETIME(6)`, `UTC_TIMESTAMP(6)`) | `database/schema/*.sql`, CI `mariadb:11.4`, `phinx.php` adapter `mysql` |
| Migrations | Phinx `^0.16` + raw SQL schema files + runtime `PlatformPolicyUpgrader` | `phinx.php`, `database/migrations/*.php`, `database/schema/*.sql`, `app/Platform/Access/PlatformPolicyUpgrader.php` |
| AuthN | Custom `SessionManager` + `UsernamePasswordAdapter` + `password_hash(PASSWORD_DEFAULT)`; Laminas Auth installed but **not used** (see §S) | `app/Platform/Identity/Authentication/*`, `composer.json` |
| AuthZ | Casbin `^4.0` (`casbin/casbin`), model `config/casbin-model.conf`, PDO adapter `PdoCasbinAdapter`, allow-only | `app/Platform/Access/CasbinAuthorizer.php`, `config/casbin-model.conf` |
| State machines | Symfony Workflow `^7.4` (`StateMachine` + `MethodMarkingStore`) | `app/Modules/Assets/Domain/AssetStatusWorkflow.php`, `MaintenanceWorkflow.php` |
| Money | Brick Money `^0.15` + Brick Math `^1.0` (integer santim, no float) | `app/Platform/Money/EtbMoney.php`, `app/Platform/Units/UnitCatalog.php` |
| Calendar | `melakudemeke/kenat-php ^1.0` behind `EthiopianCalendar` adapter | `app/Platform/Calendar/EthiopianCalendar.php` |
| QR | `chillerlan/php-qrcode ^6.0` | `app/Platform/Identification/QrCodeRenderer.php` |
| PDF | Dompdf `^3.1.6` | `app/Platform/Pdf/Infrastructure/DompdfRenderer.php` |
| Logging | Monolog `^3.0` via `AppLogger` + PHP `error_log` | `app/Platform/Logging/AppLogger.php`, `public/index.php::$logFailure` |
| I18n | Custom `Locale` + `Translator`, `resources/lang/{en,am}/*.php` (13 files each) | `app/Platform/I18n/*` |
| Tests | PHPUnit `^12.0` (`tests/Unit`, `tests/Integration`), Python Playwright-style `tests/e2e/auth_flow.py` | `phpunit.xml`, `composer.json` scripts |
| CI | GitHub Actions `identity-auth.yml` (PHP 8.5 + MariaDB 11.4, lint+test+migrate+e2e) | `.github/workflows/identity-auth.yml` |
| Deployment | cPanel/shared-hosting oriented (web root = `public/`, `config/local.php` chmod 600, `storage/` private) | `config/local.example.php`, `docs/architecture/CPANEL_DEPLOYMENT.md`, `SessionManager` private session path |

**Not present (VERIFIED absent):** No ORM (no Eloquent/Doctrine), no frontend build (no `package.json`, `node_modules`, Vite/Webpack), no Docker, no Redis/Memcached, no queue broker (DB table `platform_jobs` only), no email/SMS/payment provider, no REST/GraphQL API, no mobile/desktop app.

---

## C. Repository Architecture

```
public/index.php                 # 1,142-line front controller: bootstrap, Slim, ALL routes, lazy loaders
public/assets/{css,js,fonts,icons} # static CSS/JS/fonts (versioned via AssetUrl)
app/Core/                        # Settings, PdoFactory, ErrorPage, AssetUrl, AccessDeniedException
app/Platform/                    # Access, Identity, Audit, Calendar, Documents, Search, Jobs,
                                 # Notifications, Numbering, Money, Units, I18n, Reports, Settings,
                                 # Monitoring, Pdf, Identification, Export, Storage, Logging
app/Modules/Assets/              # Domain / Application(UseCases,DTOs) / Infrastructure(Repositories,
                                 # ReadModels) / Presentation/Web(8 controllers + WorkspaceContext)
app/Modules/Inventory/           # 4 UseCases, 4 Repositories, 4 Controllers
app/Modules/Procurement/         # 4 UseCases, 4 Repositories, 4 Controllers
app/Modules/Finance/             # EMPTY scaffold (12× .gitkeep only) — VERIFIED
app/Integrations/SSMS/           # EMPTY scaffold (3× .gitkeep) — VERIFIED
config/                          # casbin-model.conf, local.example.php (local.php gitignored)
database/migrations/ (15)        # Phinx migrations 20261217… → schema_version 1.13.0
database/schema/ (8 .sql)        # identity, assets, inventory, procurement, documents,
                                 # settings, search, jobs_notifications
resources/views/ (48 .php)       # assets, inventory, procurement, documents, audit, reports,
                                 # search, notifications, platform, auth, layouts, components
resources/lang/{en,am}/ (13 ea)  # admin, assets, audit, auth, calendar, common, documents,
                                 # errors, inventory, procurement, reports, search, validation
resources/templates/{email,pdf}/ # PDF templates (reports/pdf.php etc. rendered via Dompdf)
bin/jobs-work.php                # CLI job worker (cron)
bin/search-reindex.php           # CLI search reindex (cron)
routes/                          # EMPTY (only .gitkeep) — routes live in public/index.php
storage/{sessions,logs,app/private,cache,backups,search-indexes,temp}
docs/                            # PRODUCT_AND_ARCHITECTURE_SOURCES.md + architecture/*.md
                                 # + reference PDFs (PRD v1, Architecture Baseline)
"Qidus Asset and Finance Design/"# 57 design PNGs (A-01…A-22, F-01…F-31, S-01…S-04) + AUDIT.md
                                 # + PRD-ARCHITECTURE-ANALYSIS.md (pre-code review)
tests/{Unit,Integration,e2e}     # 39 test files; Feature/Security/Fixtures are .gitkeep only
vendor/                          # committed production vendor/ (CI verifies vs composer.lock)
```

**VERIFIED:** `routes/` is empty; routing is defined inline in `public/index.php`. `app/Core/{Bootstrap,Container,Routing}` are empty `.gitkeep` dirs. `app/Platform/{Approvals,Workflow,Reporting,Exports,Api,Security}` are empty. `app/Modules/*/Domain/{Entities,Policies,ValueObjects,Contracts}` and `Application/{Contracts,DTOs}` (except one DTO) are empty — domain logic lives in `*Workflow`/`*Rules`/`*Catalog` classes and UseCases, not entity objects.

---

## D. Application Architecture

### Request lifecycle (VERIFIED from `public/index.php`)

```
Browser (form POST / link GET)
  ↓  public/index.php
  ├─ require error/i18n helpers (AssetUrl, Locale, Translator, ErrorPage, PermissionCatalog)
  ├─ Settings::fromEnvironment()  [config/local.php + getenv override]
  ├─ HTTPS enforcement if APP_ENV=production (else 400 QIDUS-SEC-*)
  ├─ PHP-DI → PDO (PdoFactory) + SessionManager::start() [private storage/sessions, QIDUSSESSID]
  ├─ Slim AppFactory + addRoutingMiddleware + addErrorMiddleware(false,false,false)
  ├─ installation_state check → $installed?  [if not installed, only /install + /login-redirect]
  ├─ PlatformPolicyUpgrader::upgradeIfNeeded() [runtime schema/policy backfill to 1.13.0]
  ├─ CasbinAuthorizer + AuthorizationGuard
  └─ Route closure → lazy loader (require_once chain) → Controller method
       ↓  AssetWorkspaceContext::requireAccess(resource, action)
       │     → AuthorizationGuard::require() → SessionManager::currentUser() [DB revalidation]
       │     → CasbinAuthorizer::allows() + super_admin block
       ├─ CSRF check (POST only): SessionManager::validCsrf() [hash_equals]
       ├─ UseCase::method()  [validate → SELECT … FOR UPDATE → mutate → audit → commit]
       ├─ Repository (PDO prepared statements, no ORM)
       └─ AssetWorkspaceContext::renderView() [extract + ob_start + require view + shell]
            ↓  HTML + Cache-Control: no-store, private + CSP (script-src 'none' default)
```

**Key architectural facts (VERIFIED):**

- **No middleware chain for auth.** There is no Slim middleware for authentication/authorization. Every controller method calls `requireAccess()`/`requireBusinessUser()`/`guard->require()` explicitly. Forgetting the call = open route (see §S).
- **Lazy loading pattern:** `public/index.php` defines `$loadAssetCore`, `$loadInventoryCore`, `$loadProcurementCore`, `$loadDocumentsCore`, `$loadAuditCore`, `$loadReportsCore`, `$loadSettingsCore`, `$loadSearchCore`, `$loadNotificationsCore`, `$loadRoleController` closures that `require_once` explicit file lists and memoize controllers in `static $controller`. Comment states purpose: resilience against stale Composer authoritative class maps on source-only cPanel deploys. **VERIFIED** — this is why `vendor/autoload.php` alone is not trusted for business classes.
- **No API layer.** `Presentation/Api/` dirs are empty. All responses are `text/html` (plus `text/csv`, `image/svg+xml` for QR, `application/pdf` for reports). No JSON endpoints exist.
- **Transactions:** UseCases use `SELECT … FOR UPDATE` + `beginTransaction/commit/rollback`. `SequenceNumberGenerator::reserve()` participates in caller transaction when already in one (gap-free on rollback).
- **Dual audit:** `security_audit_events` (identity/login/install) via `SecurityAuditWriter` + `business_audit_events` (append-only business trail with `before_json`/`after_json`) via `BusinessAuditWriter`. Plus `asset_events` (asset timeline) and `error_log`/`AppLogger` (technical failures). These are four separate stores — **VERIFIED** in `database/schema/identity.sql` + `assets.sql`.
- **CSP:** Default `script-src 'none'; style-src 'self'`. Only pages including the Ethiopian datepicker get `script-src 'self'` (`AssetWorkspaceContext::CSP_DATEPICKER`). All inline JS/CSS is therefore forbidden by design.

---

## E. Module-by-Module Explanation

### Core (`app/Core/`)
- `Config/Settings.php` — `fromEnvironment()` merges `config/local.php` (string values only) then `getenv()` overrides. `databaseDsn()` builds `mysql:host=…;port=…;dbname=…;charset=utf8mb4`. `required()` throws if missing/empty. `isProduction()` = `APP_ENV==='production'` (default `production`).
- `Database/PdoFactory.php` — Single PDO factory (see §B).
- `Errors/ErrorPage.php` — Static HTML error page renderer (used by all error paths).
- `Http/AssetUrl.php` — Versioned static asset URLs (filemtime-based cache busting).
- `Security/AccessDeniedException.php` — Thrown by guard/context; caught by Slim error handler → 403 page (or 303 to `/login` if unauthenticated).

### Platform — Access (`app/Platform/Access/`)
- `PermissionCatalog.php` — **Single source of truth** for 14 roles, 22 resources, default Casbin policies, scope/status helpers (`isTechnicalRole`, `isKnownPermission`, `v150…v1110*PoliciesByRole()` for migrations). Finance roles have `[]` policies.
- `CasbinAuthorizer.php` — Wraps `Casbin\Enforcer` with `PdoCasbinAdapter`, `enableAutoSave(false)`. `allows(userId, resource, action)` enforces `user:{id}`. `rolesForUser()`, `isSuperAdmin()`.
- `AuthorizationGuard.php` — `require(userId, resource, action)`: revalidates session via `currentUser()`, checks ID match, then Casbin. Throws `AccessDeniedException` otherwise. **No client-supplied role is trusted.**
- `PdoCasbinAdapter.php` — PDO-backed Casbin policy store (`casbin_rule` table, `rule_hash` unique).
- `RolePermissionService.php` + `Presentation/Web/RolePermissionController.php` — `/admin/roles` CRUD with escalation guards (cannot grant `platform:*` to business roles, cannot add business policy to role held by super_admin, etc.).
- `WorkspaceHomeResolver.php` — Ordered `HOME_CANDIDATES` (dashboard → register → inventory → procurement → custody → … → `/admin/overview` fallback). `homePath()` + `fallbackAction()` for 403 pages.
- `PlatformPolicyUpgrader.php` — Runtime upgrader: `needsUpgrade()`, `upgradeIfNeeded()`, `ensure*Schema()` (executes `database/schema/*.sql`), `ensureAssetV130/V140/V180Columns()`, `seedDefaultAssetSequences()`, `applyV150…V1110*Expansion()`, `seedBuiltInNonAdminRoles()`. Called on every installed request from `public/index.php`.

### Platform — Identity (`app/Platform/Identity/`)
- `Authentication/SessionManager.php` — `start()` (strict mode, cookies-only, `QIDUSSESSID`, `Lax`, `HttpOnly`, `Secure` in prod, 8h GC), `signIn()` (regenerate ID, preserve locale, set `user_id`/`session_version`/`authz_version`/`csrf_token`), `signOut()`, `csrfToken()`/`validCsrf()` (`hash_equals`), `currentUser()` (8h absolute + 30min idle + DB status/version revalidation on **every** request).
- `Authentication/UsernamePasswordAdapter.php` — `authenticate()` via `password_verify` against `users.password_hash`; checks `status='active'`.
- `Authentication/LoginThrottle.php` — DB-backed (`login_throttles`) rate limiting: account 5/900s, IP 30/900s, installer 5/900s (verified in `LoginController` + `InstallerController`).
- `PasswordPolicy.php` — `MIN_CHARACTERS=12`, valid UTF-8, ≤72 bytes (bcrypt truncation guard).
- `AccountManagementService.php` — `createRole()`, `create()`, `update()`, deactivate/reset (see `UserManagementController`). Enforces: reserved role names, ≥1 role, no privileged department mix, only super_admin can assign/modify super_admin, cannot remove own super_admin, must retain another active super_admin. All mutations in transactions + `SecurityAuditWriter`.
- `Presentation/Web/InstallerController.php` — `show()`/`install()`: requires `QIDUS_INSTALL_KEY` (≥32 chars, `hash_equals`), CSRF, throttle, `GET_LOCK('qidus_identity_install',10)`, creates `super_admin` role + first user + `installation_state` + seeds all schemas/policies. Once installed, redirects to `/login`.
- `Presentation/Web/LoginController.php` — `show()`/`signIn()`: CSRF → input limits (username ≤64, password ≤4096) → throttle → `UsernamePasswordAdapter` → on success `UPDATE users SET last_login_at` in tx + audit → `SessionManager::signIn()` → 303 to `WorkspaceHomeResolver::homePath()`. Failures: 401 bad credentials (generic), 429 rate-limited, 503 unavailable (no detail leak).
- `Presentation/Web/UserManagementController.php` — `/admin/users` GET/POST (`index`/`mutate`) behind `platform:identity:accounts:*`.

### Platform — Audit
- `BusinessAuditWriter.php` — `record(module, actorUserId, actorName, operation, entityType, entityId, entityCode, summary, before, after, outcome, source)` → `INSERT business_audit_events` (truncates to column widths, `UTC_TIMESTAMP(6)`). Outcomes: `success|rejected|failure`.
- `SecurityAuditWriter.php` — `record()` → `security_audit_events` (HMAC-hashed identifiers, IP as `VARBINARY(16)`, `request_id` UUID).
- `Domain/AuditCatalog.php` — Modules (`assets|inventory|procurement|documents`), `MODULE_VIEW_PERMISSIONS` (OR-any), entity types, activity event types (`register|custody|service|repair|disposal|retire|import|update`), `allowedModules()`/`canViewModule()`.
- `Infrastructure/AuditReadRepository.php` + `Presentation/Web/AuditController.php` — `/asset/audit` + `/asset/audit/export` (CSV), gated by `assets:audit:view` + module scoping.

### Platform — Calendar / Money / Units / Numbering / Identification / Export / Storage / Logging
- `Calendar/EthiopianCalendar.php` + `EthiopianDate.php` — Adapter over Kenat. `today()`, `fromGregorian()`, `toGregorianUtc()`, `weekday()`, month/weekday names (EN/AM), fiscal year, `formatStorage()` (`DD/MM/YYYY`). Timezone `Africa/Addis_Ababa`. Business dates stored as `*_ec VARCHAR(16)` + split `year/month/day` ints for indexing.
- `Money/EtbMoney.php` — `parse()` (strips `ETB`, commas/spaces/underscores; regex `^-?\d+(\.\d{1,2})?$`; rejects >2 decimals, negatives unless allowed, >999B ETB), `ofMinor()`, `format()`/`formatCompact()`/`formatInput()`, `straightLineMetrics()` (HalfUp monthly/annual, NBV, depreciated %). All persistence is `*_cents BIGINT`.
- `Units/UnitCatalog.php` — `SCALE=3`, `MAX_QTY=99999999999.999`, 6 dimensions, 19 units. `implicitFactor()` (same-dimension physical only), `validateItemConversionRule()` (package units need explicit item rule; cross-dimension forbidden), `parseQuantity()` (≤3 decimals), `toBaseQuantity()`, `add/sub/compare/negate/format`, `totalCostMinor()`. Backed by `BigDecimal`, never float.
- `Numbering/SequenceNumberGenerator.php` — 15 series (`AST,CST,DSP,MNT,ITM,RCV,ISS,RTN,ADJ,STK,SUP,PR,PO,GRN,DOC`). `reserve(series, count 1–500)` → `SELECT … FOR UPDATE` + `UPDATE asset_sequences` (gap-free when caller holds tx). `peekNext()`/`peekRange()` (no lock), `listAll()`, `ManageNumberingSeriesUseCase.php` (prefix/digits edit, gated by `assets:numbering:edit`).
- `Identification/QrCodeRenderer.php` — `assetPayload()`/`custodyPayload()` (opaque IDs only, no PII) → SVG via chillerlan.
- `Export/CsvExporter.php` — Streaming CSV writer (used by register/inventory/PR/audit exports).
- `Storage/LocalPrivateFileStorage.php` — `FileStorageInterface` impl; files under `storage/app/private/` (outside `public/`), served only via authenticated download controller.
- `Logging/AppLogger.php` — Monolog wrapper → `storage/logs/app.log` (job worker + app failures; payloads/messages never logged — see `JobWorker`).

### Platform — Documents
- `Domain/DocumentCatalog.php` — 9 entity types (`general,asset,maintenance,disposal,inventory_item,purchase_request,purchase_order,goods_receipt,location`), each with `module`, `requires_id`, `view:[res,act]`, `write:[[res,act]…]`, `default_category`. Categories: `photo,maintenance_report,disposal_evidence,quotation,purchase_order,delivery_note,other`.
- `Domain/DocumentFileValidator.php` — Extension/MIME/size allowlist (see `DocumentFileValidatorTest`).
- `Application/ManageDocumentsUseCase.php` — `upload()` (validates parent-entity permission + file, reserves `DOC-XXXXXX`, stores privately, inserts `documents` row), `delete()` (blocks deletion when linked to disposed asset / approved disposal / posted GRN — audit retention lock).
- `Infrastructure/DocumentRepository.php` + `Presentation/Web/DocumentController.php` — `/asset/documents`, `POST /asset/documents`, `GET /asset/documents/{id}/download`, `POST /asset/documents/{id}/delete`. Every operation checks `documents:files:*` **plus** parent-entity permission (AC-19).

### Platform — Search
- `Domain/SearchCatalog.php` — 12 searchable types (`asset,location,category,custody,maintenance,inventory_item,inventory_movement,supplier,purchase_request,purchase_order,goods_receipt,document`), each with `module/resource/action/icon/list_url`.
- `Domain/AmharicNormalizer.php` — Ethiopic normalization (fidel variants, whitespace) for index + query.
- `Domain/SearchHighlighter.php`, `SearchQuery.php`, `SearchHit.php`, `SearchResult.php`, `SearchEngineInterface.php`.
- `Infrastructure/SearchSourceExtractor.php` — Extracts searchable text from source tables.
- `Infrastructure/SearchIndexRepository.php` — `search_documents` + `search_index_state` (watermarks).
- `Infrastructure/MariaDbSearchEngine.php` — `LIKE`/fulltext queries against index, filtered by caller `*:view` permissions (no new Casbin policies).
- `Application/SearchIndexer.php` + `GlobalSearchUseCase.php` — `rebuild(type?)`, `search(query, allows)`.
- `Presentation/Web/SearchController.php` — `GET /asset/search`. CLI: `bin/search-reindex.php [--if-stale|--type=…|--json]`.

### Platform — Jobs / Notifications
- `Jobs/Domain/JobHandlerInterface.php`, `JobRetryPolicy.php` (`MAX_ATTEMPTS=8`, backoff `15*2^(n-1)` capped 3600s), `Jobs/Infrastructure/JobQueueRepository.php` (`platform_jobs`: `queued|running|succeeded|failed`, idempotency + correlation unique keys, `claimNext()` with `FOR UPDATE SKIP LOCKED` semantics — **INFERENCE**: exact claim SQL not fully traced, see §T), `Jobs/Application/JobWorker.php` (`run(queue, max 1–100, timeLimit 1–300s)`, logs only `job_type/correlation_id/exception_class/attempt`).
- `Notifications/Infrastructure/NotificationRepository.php` (`user_notifications`, FK `ON DELETE CASCADE` to users), `Notifications/Application/PruneNotificationsJob.php` (retention 180 days), `Notifications/Presentation/Web/NotificationController.php` (`GET /asset/notifications`, `POST /asset/notifications/{id}/read`).
- `bin/jobs-work.php` — CLI-only (`PHP_SAPI==='cli'` else 403), enqueues daily `notifications.prune` (idempotent per UTC date) then runs worker. **Only registered handler is `notifications.prune`** — VERIFIED.

### Platform — Reports / Settings / Monitoring / Pdf / I18n
- `Reports/Domain/ReportCatalog.php` — Report slugs (asset register, custody, maintenance, approvals, locations, inventory stock, …) with `code` (`RPT-…`), `group`, `view_all`/`export_all` permission pairs, filters, status options.
- `Reports/Application/RunAssetReportUseCase.php` + `Infrastructure/AssetReportRepository.php` + `Presentation/Web/ReportController.php` — `/asset/reports`, `/asset/reports/{slug}`, `/print`, `/pdf` (Dompdf), `/export` (CSV). Hub requires `requireBusinessUser()` + per-report permission.
- `Settings/Domain/DepartmentSettingsCatalog.php` — 12 whitelisted keys: 5 organization/printout identity fields and 7 operational department/inventory settings. Locked governance (`OD-08` self-approval allowed, `OD-15` PO required, Ethiopian-only, ETB) is read-only, not stored.
- `Settings/Application/SaveDepartmentSettingsUseCase.php` + `Infrastructure/PlatformSettingsRepository.php` (`platform_settings` table) + `Presentation/Web/DepartmentSettingsController.php` — `/asset/settings` GET/POST for operational settings only; users cannot overwrite organization identity through this route.
- `Settings/Application/SaveOrganizationIdentityUseCase.php` + `Presentation/Web/OrganizationSettingsController.php` — `/admin/settings` GET/POST, explicitly Super Administrator-only; saves organization/department name and printout contact identity to the same live settings repository used by reports, labels, and custody certificates.
- `Monitoring/Application/SystemOverviewReadModel.php` + `SystemOverviewSnapshot.php` + `Presentation/Web/SystemOverviewController.php` — `/admin/overview` (super_admin only, `platform:system:overview:view`): DB/session/config health snapshot. **No business data.**
- `Pdf/Domain/PdfRendererInterface.php` + `Infrastructure/DompdfRenderer.php` — Ethiopic font embedding from `resources/fonts/NotoSansEthiopic-Regular.ttf`, including bold face registration for Ethiopic glyph coverage.
- `I18n/Locale.php` (`en|am`, cookie `qidus_locale` 365d, session key, `safeReturnPath()`) + `Translator.php` (`text(key, params)`, `message()`).

### Modules — Assets
- **Domain:** `AssetStatusWorkflow.php` (5 statuses, 6 transitions, Symfony StateMachine), `MaintenanceWorkflow.php` (6 statuses, 7 transitions), `LocationHierarchy.php` (`MAX_DEPTH=6`, `indexById/ancestors/pathOf/descendantIds/maxSubtreeHeight/validateParentAssignment`, cycle-safe), `AssetValidationException.php` (field→message map).
- **Application/UseCases:**
  - `RegisterAssetsUseCase.php::execute()` — Validates category/location/Ethiopian dates/depreciation/lines (≤15 lines, qty 1–50/line, ≤100 total), reserves `AST-XXXXXX` per asset, inserts `assets` + `asset_events(register)` + audit. `MAX_LINES=15`, `MAX_QTY_PER_LINE=50`, `MAX_TOTAL_ASSETS=100`.
  - `ManageAssetUseCase.php` — `updateDetails()` (edit name/desc/brand/model/supplier/condition/cost/depreciation), `transitionStatus()` (workflow + note-required check + event + audit), `requestDisposal()` (method ∈ `DISPOSAL_METHODS`, reason ≥10 chars, blocks if disposed or pending disposal exists, reserves `DSP-XXXXXX`, inserts `asset_requests(disposal,pending)`).
  - `ManageCustodyUseCase.php` — `recordMovement()` (assign/transfer/return; blocks disposed, blocks retired for assign/transfer; transfer must change custodian/location; return clears custodian; AST-03: if `require_transfer_approval` then creates pending `asset_requests(custody)` with `payload_json` instead of mutating asset; else reserves `CST-XXXXXX`, inserts `asset_custody_records`, updates `assets.custodian_name/location_id/condition_label`, closes prior `is_current`), `acknowledge()` (sets `acknowledged_by/at`).
  - `ManageMaintenanceUseCase.php` — `create()` (title 3–180, problem 5–2000, priority, Ethiopian date, blocks disposed asset, reserves `MNT-XXXXXX`, inserts `reported`; if `enforce_maintenance_approval` or `request_approval` then creates pending `asset_requests(maintenance)`), `transition()` (workflow + cost/provider updates + completion date).
  - `ManageLocationsAndCategoriesUseCase.php` — `saveLocation()` (code unique, sibling-name unique per parent, hierarchy validation via `LocationHierarchy`, `withHierarchyLock`), `toggleLocation()` (blocks deactivation if active assets/children/stocked items), `saveCategory()`/`toggleCategory()` (code+name unique).
  - `DecideApprovalUseCase.php::decide()` — Unified inbox decider for `asset_requests` (`approve|reject|cancel`, reject note ≥5 chars). Side effects: disposal approve → `retire`→`dispose` via workflow + clear custodian + close custody; maintenance approve/cancel → mirror `asset_maintenance_records` status; custody approve → execute deferred transfer from `payload_json`; purchase approve/reject → sync `procurement_requests` status (see Procurement). Self-approval flagged (`self_approved`) but **allowed** (OD-08).
- **Infrastructure/Repositories:** `AssetRepository` (`summary/search/searchForExport/findById/findEvents/findRequests/findAuditTrail/hasPendingDisposal`), `AssetCustodyRepository` (`ACTION_TYPES=assign|transfer|return`, `summary/search/findById/findForCertificate/findByAsset/listSelectableAssets`), `AssetMaintenanceRepository` (`summary/search/findById/findByAsset/hasActiveWork`), `AssetApprovalRepository` (`summary/listPendingCrossModule/search/findById`), `AssetLocationRepository` (`listAll/listHierarchyNodes/withHierarchyLock/find/codeExists/siblingNameExists/countActiveAssets/countActiveChildren/countStockedInventoryItems/create/update`), `AssetCategoryRepository`.
- **Infrastructure/Persistence:** `AssetDashboardReadModel.php::collect(period, …, flags)` → `AssetDashboardSnapshot` (counts, NBV, low-stock, pending approvals, recent events; respects `include_inventory_*` flags); `LocationDetailReadModel.php`.
- **Presentation/Web (8 controllers):** `AssetDashboardController` (`/asset/dashboard`), `AssetRegisterController` (`/asset/register`, `/export.csv`, `/new` GET+POST), `AssetDetailController` (`/asset/items/{id}` GET+POST, `/qr.svg`, `/label`), `AssetDirectoryController` (`/asset/locations`, `/categories`, `/numbering` GET+POST), `AssetLocationDetailController` (`/asset/locations/{id}`), `AssetCustodyController` (`/asset/custody` GET+POST, `/{id}/certificate`, `/{id}/qr.svg`), `AssetMaintenanceController` (`/asset/maintenance` GET+POST), `AssetApprovalController` (`/asset/approvals` GET+POST), plus `AssetWorkspaceContext` (shared auth/CSRF/flash/shell/nav — see §D).

### Modules — Inventory
- **Domain:** `InventoryRules.php` (`ITEM_TYPES=consumable|reusable`, `MOVEMENT_TYPES=receive|issue|return|adjustment_in|adjustment_out`, `CONDITIONS=New|Good|Fair|Damaged|Lost`, `RETURN_OUTCOMES`, `ADJUSTMENT_DIRECTIONS/REASONS/STATUSES/DECISIONS`, `STOCKTAKE_STATUSES/SCOPES`), `InventoryValidationException.php`.
- **UseCases:**
  - `ManageInventoryCatalogUseCase.php` — `createCategory/createItem/updateItem/setItemActive/addConversion/removeConversion` (code/SKU unique, base unit immutable after movements — **HIGH CONFIDENCE**, exact guard in `updateItem` not fully quoted here but `hasMovements()` exists in repo).
  - `RecordStockMovementUseCase.php` — `receive()` (validates item/location/qty/date/condition/cost, converts to base via `UnitCatalog`, `lockOrCreateBalance`, `on_hand += base`, reserves `RCV-XXXXXX`, inserts movement + audit), `issue()` (same + insufficient-stock check, `on_hand -= base`, `issued_qty += base`, reserves `ISS-XXXXXX`), `returnReusable()` (links `related_movement_id`, `returned_ok|returned_damaged|lost`, reserves `RTN-XXXXXX`), `acknowledge()`.
  - `ManageStockAdjustmentUseCase.php` — `submit()` (reserves `ADJ-XXXXXX`, inserts `pending`), `decide()` (`approve|reject|cancel`; approve posts `adjustment_in/out` movement + balance update atomically; self-approval flagged).
  - `ManageStocktakeUseCase.php` — `create()` (reserves `STK-XXXXXX`, snapshots lines via `snapshotLines()`), `saveCounts()` (counted/variance per line), `submit()` (`open→submitted`), `approveAndPost()` (`submitted→posted`: for each non-zero variance, `lockOrCreateBalance`, insufficient check for decreases, inserts `approved` adjustment + `adjustment_in/out` movement, updates balance, `markPosted`), `cancel()` (`open|submitted→cancelled`).
- **Repositories:** `InventoryCatalogRepository` (511 lines: categories, items, conversions, balances with `lockItemById/lockOrCreateBalance/updateBalance`), `InventoryMovementRepository` (`insert/findById/lockById/updateReturnedQty/markAcknowledged/listOpenReusableIssues/search/summary`), `InventoryAdjustmentRepository`, `InventoryStocktakeRepository` (`snapshotLines`).
- **Controllers:** `InventoryCatalogController` (`/asset/inventory`, `/export.csv`, `/items/{id}`), `InventoryMovementController` (`/asset/inventory/movements`), `InventoryAdjustmentController` (`/asset/inventory/adjustments`), `InventoryStocktakeController` (`/asset/inventory/stocktakes`). All POSTs dispatch on `action` field with per-action `requireAccess()` (e.g. `receive` vs `issue` vs `return`).

### Modules — Procurement
- **Domain:** `ProcurementRules.php` (`MAX_LINES_PER_REQUEST=50`, `PRIORITIES=low|medium|high|urgent`, `ITEM_KINDS=asset|inventory|service`, `REQUEST_STATUSES` 10 values, `EDITABLE=draft|returned`, `ORDERABLE=approved|ordered`, `ORDER_STATUSES=issued|partially_received|received|closed|cancelled`, `PAYMENT_STATUSES=unlinked|pending_payment|partially_paid|paid`, `RECEIPT_CONDITIONS`, `POSTING_STATUSES=pending|posted|not_applicable`), `ProcurementValidationException.php`.
- **UseCases:**
  - `ManageSuppliersUseCase.php` — `create/update/setActive` (code+name unique).
  - `ManagePurchaseRequestUseCase.php` (768 lines, largest UseCase) — `create/updateHeader/addLine/removeLine` (draft/returned only, ≤50 lines, asset qty ≤50/line), `addQuotation/selectQuotation/removeQuotation` (draft/returned/submitted/approved), `submit()` (draft/returned→submitted, requires ≥1 line, recalculates total, upserts `asset_requests(purchase,pending)` mirror), `decide()` (`approve|reject|return|cancel`; only `submitted` can be approved/rejected/returned; cancel allowed from draft/returned/submitted/approved but blocked if non-cancelled PO exists when approved; syncs mirror status; self-approval flagged).
  - `ManagePurchaseOrderUseCase.php` — `createFromRequest()` (requires `approved|ordered` PR — OD-15, reserves `PO-XXXXXX`, copies lines, sets PR→`ordered`), `updateFinanceLink()` (free-text `finance_reference` + `payment_status` — no Finance validation), `close()` (`received|partially_received→closed`), `cancel()` (blocked if any GRN exists — **HIGH CONFIDENCE** per RBAC doc + code path).
  - `RecordGoodsReceiptUseCase.php` — `recordReceipt()` (reserves `GRN-XXXXXX`, inserts receipt + lines with `accepted/damaged/missing` qty, updates PO line totals + PO status `issued→partially_received→received`), `postLine()` (per-line idempotent posting: `inventory` → `RecordStockMovementUseCase::receive()` + `markLinePosted(movementId)`; `asset` → `RegisterAssetsUseCase::execute(source_type=purchase)` + `markLinePosted(assetIdsJson)`; `service` → `not_applicable`; all `FOR UPDATE` locked).
- **Repositories:** `SupplierRepository`, `PurchaseRequestRepository` (`lockById/listLines/recalculateEstimatedTotal/markSubmitted/markDecided`), `PurchaseOrderRepository` (`lockById/lockLines/updateLineReceiptTotals/updateStatus/updateFinanceLink`), `GoodsReceiptRepository` (`lockLineById/markLinePosted/auditEventsFor`).
- **Controllers:** `SupplierController` (`/asset/procurement/suppliers`), `PurchaseRequestController` (`/asset/procurement`, `/export.csv`, `/requests/{id}`), `PurchaseOrderController` (`/asset/procurement/orders`, `/orders/{id}`), `GoodsReceiptController` (`/asset/procurement/receipts`, `/receipts/{id}`).

### Modules — Finance (VERIFIED EMPTY)
- `app/Modules/Finance/{Application,Domain,Infrastructure,Presentation}/**` = 12 `.gitkeep` files, zero PHP classes. `resources/views/finance/` empty. No `finance` lang files. No Finance tables. No Finance routes. The only Finance-adjacent code is: `PermissionCatalog` planned roles with `[]` policies, `ManagePurchaseOrderUseCase::updateFinanceLink()` (unvalidated string + enum), `ManageMaintenanceUseCase` `finance_reference` free text, `assets.source_type='expense'` enum value (no writer verified — **UNKNOWN** whether any code sets `expense`; `RegisterAssetsUseCase` accepts it but no Finance flow creates it).

### Integrations — SSMS (VERIFIED EMPTY)
- `app/Integrations/SSMS/{Client,Mapping,Sync}/` = 3 `.gitkeep` files. Zero HTTP clients, zero sync jobs, zero config. **No external integration exists.**

---

## F. File-Level Map (important files only; full tree in §C)

| File | Responsibility | Key symbols |
|---|---|---|
| `public/index.php` | Bootstrap + all 70+ routes + lazy loaders + error handlers | `$loadAssetCore`, `$loadInventoryCore`, `$loadProcurementCore`, `$errorResponse`, `$newErrorCode` |
| `app/Core/Config/Settings.php` | Env/config merge + DSN | `fromEnvironment()`, `databaseDsn()`, `isProduction()` |
| `app/Core/Database/PdoFactory.php` | PDO creation | `create()` |
| `app/Core/Errors/ErrorPage.php` | Error HTML | `html()` |
| `app/Core/Http/AssetUrl.php` | Static asset versioning | `versioned()` |
| `app/Platform/Access/PermissionCatalog.php` | Roles/resources/policies source of truth | `BUILT_IN_ROLES`, `RESOURCES`, `DEFAULT_POLICIES` |
| `app/Platform/Access/CasbinAuthorizer.php` | Casbin enforcement | `allows()`, `rolesForUser()`, `isSuperAdmin()` |
| `app/Platform/Access/AuthorizationGuard.php` | Per-request authZ | `require()` |
| `app/Platform/Access/PlatformPolicyUpgrader.php` | Runtime schema/policy upgrade | `upgradeIfNeeded()`, `ensure*Schema()`, `applyV*Expansion()` |
| `app/Platform/Access/WorkspaceHomeResolver.php` | Home/fallback routing | `homePath()`, `fallbackAction()` |
| `app/Platform/Identity/Authentication/SessionManager.php` | Session + CSRF + revalidation | `start()`, `signIn()`, `currentUser()`, `validCsrf()` |
| `app/Platform/Identity/Presentation/Web/LoginController.php` | Login flow | `show()`, `signIn()` |
| `app/Platform/Identity/Presentation/Web/InstallerController.php` | First-run install | `show()`, `install()` |
| `app/Platform/Identity/AccountManagementService.php` | User/role invariants | `create()`, `update()`, `createRole()` |
| `app/Modules/Assets/Presentation/Web/AssetWorkspaceContext.php` | Shared workspace auth/shell | `requireAccess()`, `requireBusinessUser()`, `renderView()`, `navPermissions()`, `unifiedPendingApprovalsCount()` |
| `app/Modules/Assets/Domain/AssetStatusWorkflow.php` | Asset state machine | `machine()`, `canTransition()`, `apply()`, `allowedTransitions()` |
| `app/Modules/Assets/Domain/MaintenanceWorkflow.php` | Maintenance state machine | same API |
| `app/Modules/Assets/Domain/LocationHierarchy.php` | Location tree rules | `validateParentAssignment()`, `pathOf()`, `descendantIds()` |
| `app/Modules/Assets/Application/UseCases/*.php` (6) | Asset business logic | see §E |
| `app/Modules/Inventory/Application/UseCases/*.php` (4) | Inventory logic | see §E |
| `app/Modules/Procurement/Application/UseCases/*.php` (4) | Procurement logic | see §E |
| `app/Platform/Money/EtbMoney.php` | Exact ETB money | `parse()`, `ofMinor()`, `straightLineMetrics()` |
| `app/Platform/Units/UnitCatalog.php` | Exact quantities/conversions | `parseQuantity()`, `toBaseQuantity()`, `implicitFactor()` |
| `app/Platform/Calendar/EthiopianCalendar.php` | EC adapter | `today()`, `fromGregorian()`, `toGregorianUtc()` |
| `app/Platform/Numbering/SequenceNumberGenerator.php` | Gap-free numbering | `reserve()`, `peekNext()`, `listAll()` |
| `app/Platform/Audit/BusinessAuditWriter.php` | Business audit | `record()` |
| `app/Platform/Documents/Domain/DocumentCatalog.php` | Doc types + RBAC map | `ENTITY_TYPES` |
| `app/Platform/Search/Domain/SearchCatalog.php` | Searchable types | `TYPES` |
| `app/Platform/Reports/Domain/ReportCatalog.php` | Report registry | `REPORTS` (slugs) |
| `app/Platform/Settings/Domain/DepartmentSettingsCatalog.php` | Settings whitelist | `DEFINITIONS` |
| `bin/jobs-work.php` | Cron job worker | `JobWorker::run()` |
| `bin/search-reindex.php` | Cron search reindex | `SearchIndexer::rebuild()` |
| `config/casbin-model.conf` | Casbin model | `r=sub,obj,act`, `m=g(r.sub,p.sub)&&…` |
| `phinx.php` | Migration config | `production` + `testing` envs |
| `database/schema/*.sql` (8) | Canonical DDL | 38 `CREATE TABLE` |
| `database/migrations/*.php` (15) | Versioned migrations | `schema_version` 1.13.0 |

---

## G. Function/Class/Component Map (critical symbols)

**Auth/session:** `SessionManager::currentUser()` — every protected request re-queries `users` and compares `session_version`/`authz_version`; 8h absolute (`auth_started_at`), 30min idle (`last_activity_at` refreshed on success). `LoginThrottle::checkAndConsume(scope, key, limit, window)` — DB-backed sliding window. `UsernamePasswordAdapter::authenticate()` — `password_verify` + `status='active'`.

**AuthZ:** `AuthorizationGuard::require()` — throws unless session user == requested user AND Casbin allows. `AssetWorkspaceContext::requireAccess()` — guard + `isTechnicalAccount()` block (super_admin OR `platform:system:overview:view` holder denied from all `/asset/*`). `requireBusinessUser()` — session revalidation + technical block without single permission (used by reports hub + search/notifications hubs which then enforce per-item permissions).

**Numbering:** `SequenceNumberGenerator::reserve()` — `SELECT … FOR UPDATE` on `asset_sequences`, formats `PREFIX-000001`, bumps `next_number`. Must be called inside business tx for gap-free rollback; if called standalone it commits immediately (see §S).

**Money/quantity:** `EtbMoney::parse()` — strict regex, no silent rounding. `UnitCatalog::toBaseQuantity(enteredQty, fromUnit, baseUnit, itemConversions)` — implicit factor if same physical dimension, else item rule, else throw. `UnitCatalog::compare/add/sub` — `BigDecimal` scale-3.

**Calendar:** `EthiopianDate::parse(DD/MM/YYYY)` — validates EC month/day incl. Pagume/leap via Kenat. `EthiopianCalendar::today()` — `Africa/Addis_Ababa` date from UTC now.

**Workflows:** `AssetStatusWorkflow::apply()` / `MaintenanceWorkflow::apply()` — Symfony `StateMachine::apply()` on anonymous `getStatus/setStatus` subject; throws `RuntimeException` if illegal. `allowedTransitions()` drives UI buttons (only enabled transitions rendered).

**Approvals:** `DecideApprovalUseCase::decide()` — `SELECT * FROM asset_requests WHERE id FOR UPDATE`, status must be `pending`, then per-`request_type` side effects (disposal/custody/maintenance/purchase) in same tx. `ManagePurchaseRequestUseCase::decide()` — separate decider for `procurement_requests` that syncs the `asset_requests` mirror. **Two deciders, one inbox** — see §S.

**Stock:** `RecordStockMovementUseCase::receive/issue` — `lockItemById` + `lockOrCreateBalance` (row lock on `inventory_stock_balances`), balance update + movement insert + audit in one tx. `ManageStocktakeUseCase::approveAndPost()` — loops lines, posts each variance as adjustment+movement pair.

**Procurement posting:** `RecordGoodsReceiptUseCase::postLine()` — `lockLineById`, checks `posting_status='pending'` (idempotent), dispatches by `item_kind` to inventory receive or asset registration, then `markLinePosted()`.

**Documents:** `ManageDocumentsUseCase::upload/delete` — parent-permission check via `DocumentCatalog`, retention lock on delete.

**Search:** `GlobalSearchUseCase::search()` — normalizes query, queries `MariaDbSearchEngine` (index table), filters hits by `allows(resource,action)` per `SearchCatalog::TYPES` + document parent check.

**Jobs:** `JobWorker::run()` — `claimNext(queue)` loop until `maxJobs`/`deadline`, `handler->handle(payload)`, `markSucceeded`/`markFailed(attempt, max_attempts, exception_class, delay)`.

---

## H. Database Architecture

**VERIFIED:** MySQL/MariaDB, InnoDB, `utf8mb4_unicode_ci`, `DATETIME(6)`, `UTC_TIMESTAMP(6)` for technical timestamps. Business dates are Ethiopian `DD/MM/YYYY` strings + split Y/M/D ints. Money is `BIGINT` santim. Quantities are `DECIMAL(14,3)` strings via `UnitCatalog` (scale 3).

**38 tables** (from `database/schema/*.sql` + `PlatformPolicyUpgrader::ensure*Schema()`):

- **Identity (7):** `installation_state` (singleton `id=1`, `schema_version`), `users` (`username_normalized` unique, `status active|disabled|locked`, `credential/session/authz_version`, `password_hash`), `roles` (`name` unique, `is_system`), `user_roles` (PK `user_id,role_id`, FKs `SET NULL` on actor), `casbin_rule` (`rule_hash BINARY(32)` unique, indexes on subject/object), `login_throttles` (`subject_hash CHAR(64)` PK), `security_audit_events` (FK actor `SET NULL`, indexes on subject/actor/event).
- **Assets (9):** `asset_categories` (code+name unique), `asset_locations` (code unique, `(parent_scope_id,name)` unique where `parent_scope_id=COALESCE(parent_id,0)` generated, self-FK `RESTRICT`, lead FK `SET NULL`), `assets` (`asset_number` unique, `status` ENUM 5, category FK, location FK `SET NULL`, creator FK `SET NULL`), `asset_sequences` (PK `series_key`), `asset_events` (asset FK `SET NULL`), `asset_requests` (`reference_code`, `request_type`, `asset_id` FK `SET NULL`, `status pending|approved|rejected|cancelled`, `payload_json`), `asset_custody_records` (`reference_code` unique, asset FK `RESTRICT`, `is_current`), `asset_maintenance_records` (`reference_code` unique, asset FK `RESTRICT`), `business_audit_events` (no FKs, indexes on entity/module/actor).
- **Inventory (8):** `inventory_categories` (code unique), `inventory_items` (`item_code`+`sku` unique, `item_type consumable|reusable`, category/location/creator FKs `SET NULL`), `inventory_unit_conversions` (`(item_id,from_unit)` unique, item FK `CASCADE`), `inventory_stock_balances` (`(item_id,location_id)` unique, both FKs `RESTRICT`), `inventory_movements` (`reference_code`+`idempotency_key` unique, item/location FKs `RESTRICT`, related FK `RESTRICT`, actor FK `SET NULL`), `inventory_stocktakes` (`reference_code` unique, location FK `RESTRICT`), `inventory_stocktake_lines` (`(stocktake_id,item_id)` unique, stocktake FK `CASCADE`, item FK `RESTRICT`), `inventory_adjustments` (`reference_code` unique, item/location FKs `RESTRICT`, stocktake/movement FKs `SET NULL`).
- **Procurement (8):** `procurement_suppliers` (code+name unique), `procurement_requests` (`request_number` unique, `status` ENUM 10, supplier/location/requester/decider FKs `SET NULL`), `procurement_request_lines` (request FK `CASCADE`, category FK `SET NULL`, inventory FK `RESTRICT`), `procurement_quotations` (request FK `CASCADE`, supplier FK `SET NULL`), `procurement_orders` (`po_number` unique, `status` ENUM 5, `payment_status` ENUM 4, request FK `RESTRICT`, supplier/quotation FKs `SET NULL`, location FK `RESTRICT`), `procurement_order_lines` (order FK `CASCADE`, request-line FK `RESTRICT`), `procurement_receipts` (`grn_number` unique, order/location FKs `RESTRICT`), `procurement_receipt_lines` (receipt FK `CASCADE`, order-line FK `RESTRICT`, movement FK `SET NULL`).
- **Shared (6):** `documents` (`document_number`+`storage_key` unique, uploader/deleter FKs `SET NULL`, **no FK to polymorphic parent** — by design), `platform_settings` (PK `setting_key`, updated_by FK `SET NULL`), `search_documents` (`(entity_type,entity_id)` unique), `search_index_state` (PK `entity_type`), `platform_jobs` (`idempotency_key`+`correlation_id` unique, `status queued|running|succeeded|failed`), `user_notifications` (user FK `CASCADE`).

**Migrations:** 15 Phinx migrations (`20261217000001` → `20261219000001`) drive `installation_state.schema_version` `1.0.0` → `1.13.0`. Early migrations execute `database/schema/*.sql` files; later ones call `PlatformPolicyUpgrader` helpers (idempotent `CREATE TABLE IF NOT EXISTS` + `INSERT IGNORE` policies). `down()` for identity is intentionally irreversible (throws). CI verifies `migrate → rollback to 0001 → migrate` round-trip.

**Conceptual model:** `users ↔ user_roles ↔ roles ↔ casbin_rule` (RBAC). `assets → asset_categories + asset_locations`; `assets ← asset_custody_records / asset_maintenance_records / asset_requests / asset_events`. `inventory_items ↔ inventory_stock_balances ↔ asset_locations`; `inventory_movements` is the ledger; `inventory_adjustments` + `inventory_stocktakes(+lines)` are controlled writers to the ledger. `procurement_requests → procurement_request_lines → procurement_orders → procurement_order_lines → procurement_receipts → procurement_receipt_lines → (inventory_movements | assets)`. `documents` floats polymorphically (`entity_type+entity_id`, no FK). `business_audit_events` + `security_audit_events` are append-only (no update/delete code paths verified).

**Soft deletion:** **None.** Deactivation is `is_active`/`status` flags (`asset_categories`, `asset_locations`, `inventory_items`, `procurement_suppliers`, `users`). No `deleted_at` columns. Historical rows are retained (disposed assets, cancelled requests).

---

## I. API Map

**VERIFIED: There is no REST/JSON API.** All endpoints are server-rendered HTML (or CSV/SVG/PDF downloads). `Presentation/Api/` is empty. The table below is the complete route inventory from `public/index.php` (70+ routes). Auth = `requireAccess(resource,action)` unless noted; all POSTs require `_csrf`.

| Method | Path | Controller::method | Permission |
|---|---|---|---|
| GET | `/` | redirect → `/login` or `/install` | — |
| GET/POST | `/install` | `InstallerController::show/install` | install key + CSRF (POST) |
| GET/POST | `/login` | `LoginController::show/signIn` | CSRF (POST) |
| POST | `/logout` | closure | CSRF |
| POST | `/locale` | closure | CSRF |
| GET | `/admin/overview` | `SystemOverviewController::index` | `platform:system:overview:view` |
| GET | `/admin` | redirect → `WorkspaceHomeResolver::homePath()` | session |
| GET/POST | `/admin/users` | `UserManagementController::index/mutate` | `platform:identity:accounts:*` |
| GET/POST | `/admin/roles` | `RolePermissionController::index/mutate` | `platform:identity:roles:*` |
| GET | `/asset` | redirect → home | session |
| GET | `/asset/dashboard` | `AssetDashboardController::index` | `assets:dashboard:view` + non-technical |
| GET/POST | `/asset/register`, `/new`, `/export.csv` | `AssetRegisterController` | `assets:register:view/create/export` |
| GET/POST | `/asset/items/{id}`, `/qr.svg`, `/label` | `AssetDetailController` | `assets:register:view/edit/transition/dispose_request` |
| GET/POST | `/asset/locations`, `/categories`, `/numbering` | `AssetDirectoryController` | `assets:locations/categories/numbering:*` |
| GET | `/asset/locations/{id}` | `AssetLocationDetailController::show` | `assets:locations:view` |
| GET/POST | `/asset/custody`, `/{id}/certificate`, `/{id}/qr.svg` | `AssetCustodyController` | `assets:custody:view/create/acknowledge` |
| GET/POST | `/asset/maintenance` | `AssetMaintenanceController` | `assets:maintenance:view/create/update/approve/cancel` |
| GET/POST | `/asset/approvals` | `AssetApprovalController` | `assets:approvals:view/approve/reject/cancel` (+ module approvers) |
| GET/POST | `/asset/inventory`, `/export.csv`, `/items/{id}` | `InventoryCatalogController` | `inventory:items:view/create/edit/export/deactivate` |
| GET/POST | `/asset/inventory/movements` | `InventoryMovementController` | `inventory:movements:view/receive/issue/return/acknowledge` |
| GET/POST | `/asset/inventory/adjustments` | `InventoryAdjustmentController` | `inventory:adjustments:view/create/approve/reject/cancel` |
| GET/POST | `/asset/inventory/stocktakes` | `InventoryStocktakeController` | `inventory:stocktakes:view/create/count/submit/approve/cancel` |
| GET/POST | `/asset/procurement`, `/export.csv`, `/requests/{id}` | `PurchaseRequestController` | `procurement:requests:view/create/edit/submit/approve/reject/return/cancel/export` |
| GET/POST | `/asset/procurement/orders`, `/orders/{id}` | `PurchaseOrderController` | `procurement:orders:view/create/edit/cancel/close` |
| GET/POST | `/asset/procurement/receipts`, `/receipts/{id}` | `GoodsReceiptController` | `procurement:receipts:view/create/post` |
| GET/POST | `/asset/procurement/suppliers` | `SupplierController` | `procurement:suppliers:view/create/edit/deactivate` |
| GET/POST | `/asset/documents`, `/{id}/download`, `/{id}/delete` | `DocumentController` | `documents:files:view/upload/delete` + parent perm |
| GET | `/asset/audit`, `/audit/export` | `AuditController` | `assets:audit:view` + module scope |
| GET | `/asset/reports`, `/{slug}`, `/{slug}/print`, `/{slug}/pdf`, `/{slug}/export` | `ReportController` | `requireBusinessUser()` + per-report `view_all`/`export_all` |
| GET/POST | `/asset/settings` | `DepartmentSettingsController` | `assets:settings:view/edit` (operational department values only) |
| GET/POST | `/admin/settings` | `OrganizationSettingsController` | explicit `super_admin` role + `platform:system:overview:view` |
| GET | `/asset/search` | `SearchController::index` | `requireBusinessUser()` + per-type `view` |
| GET/POST | `/asset/notifications`, `/{id}/read` | `NotificationController` | `requireBusinessUser()` (own inbox) |

**Response formats:** HTML (`text/html; charset=utf-8`, `Cache-Control: no-store, private`), CSV (`text/csv` via `CsvExporter`), SVG QR (`image/svg+xml`), PDF (`application/pdf` via Dompdf). **Status codes:** 200, 303 (PRG redirects), 400 (HTTPS), 401 (login fail), 403 (CSRF/denied), 404, 405, 422 (validation), 429 (throttle), 500, 503. Error pages carry `X-Error-Code: QIDUS-{CAT}-{TOKEN}`.

---

## J. Authentication & Authorization

**Authentication (VERIFIED):**
- Credentials processed in `LoginController::signIn()` → `UsernamePasswordAdapter::authenticate()` (`password_verify`, `status='active'` only). Passwords hashed with `password_hash(PASSWORD_DEFAULT)` at install/create/reset. Policy: ≥12 chars, ≤72 bytes, valid UTF-8.
- Sessions: PHP native session, name `QIDUSSESSID`, stored in `storage/sessions/` (private, must exist+writable or boot fails 503). Cookie: `HttpOnly`, `SameSite=Lax`, `Secure` if prod/HTTPS, `path=/`, session cookie (lifetime 0). `use_strict_mode=1`, `use_only_cookies=1`, `use_trans_sid=0`, `gc_maxlifetime=28800`.
- Session lifecycle: `signIn()` regenerates ID (`session_regenerate_id(true)`), clears `$_SESSION`, preserves only `qidus_locale`, sets `user_id/session_version/authz_version/auth_started_at/last_activity_at/csrf_token`. `currentUser()` on **every** request: rejects if missing IDs, >8h since `auth_started_at`, >30min since `last_activity_at`, user not `active`, or `session_version`/`authz_version` mismatch (then clears session + regenerates ID, preserving locale). `signOut()` clears session + expires cookie + `session_destroy()`.
- Throttling: `LoginThrottle` (DB `login_throttles`, HMAC-hashed keys with `QIDUS_RATE_LIMIT_KEY`): account 5/900s, IP 30/900s, installer 5/900s. 429 + `Retry-After` on exceed.
- Logout: `POST /logout` with CSRF → `signOut()` → 303 `/login`. No GET logout (CSRF-safe).
- No tokens, no refresh, no password-reset flow, no MFA, no remember-me — **VERIFIED absent**. `credential_version` column exists but no reset code path was found (**UNKNOWN** — see §T).

**Authorization (VERIFIED):**
- Casbin RBAC, default-deny (`some(where (p.eft == allow))`). Model: `r=sub,obj,act`, `p=sub,obj,act`, `g=_,_`, `m=g(r.sub,p.sub)&&r.obj==p.obj&&r.act==p.act`. Subjects are `user:{id}` → roles via `g` rows; policies are `(p, role, resource, action)`.
- 14 roles: `super_admin` (technical, locked), `org_admin` (org, 0 policies), `asset_manager` (71→77 policies), `inventory_manager` (31), `storekeeper` (29), `department_head` (30), `department_staff` (9), `auditor` (20 read-only), `management_viewer` (15 read-only), `procurement_officer` (22→25), + 4 Finance `planned` (0 policies). 22 resources (3 technical + 10 assets + 4 inventory + 4 procurement + 1 documents). Full matrix in `docs/architecture/RBAC_PERMISSION_MATRIX.md` (matches `PermissionCatalog` — **HIGH CONFIDENCE**, counts verified for super_admin/Finance; asset_manager total 77 per doc §6).
- Enforcement is **backend-only** (per-controller `requireAccess()`). UI hiding (`navPermissions()`, `WorkspaceHomeResolver`) is UX only. `AssetWorkspaceContext::requireAccess()` additionally blocks any technical account (super_admin OR overview holder) from `/asset/*` even if a rogue policy existed (defense in depth).
- Escalation guards (VERIFIED in `AccountManagementService` + `RolePermissionService`): non-super_admin cannot assign/remove super_admin, edit/deactivate/reset super_admin, or grant/revoke `platform:*`; super_admin cannot hold business policies; business roles cannot hold `platform:*`; custom roles start default-deny.
- Version invalidation: role/policy changes bump `users.authz_version` (and `session_version` on revoke) → next `currentUser()` rejects stale sessions.
- Self-approval (OD-08): **allowed** with `self_approved=true` audit flag + UI badge. Approving/rejecting/cancelling are separate Casbin actions.
- Unauthorized behavior: unauthenticated → 303 `/login`; authenticated but denied → 403 error page with `WorkspaceHomeResolver::fallbackAction()` link (first permitted workspace) + `X-Error-Code: QIDUS-403-*`. CSRF failure → 403 `QIDUS-CSRF-*`.

---

## K. State Management

| State | Store | Created by | Read/modified by | Lifecycle |
|---|---|---|---|---|
| Auth session | PHP session (`storage/sessions/`, `QIDUSSESSID`) | `SessionManager::start/signIn` | `currentUser()` every request | 8h absolute, 30min idle; cleared on logout/expiry/version mismatch |
| CSRF token | `$_SESSION['csrf_token']` (32-byte hex) | `csrfToken()` (lazy) | All POST controllers via `validCsrf()` | Rotated on sign-in; stable per session |
| Locale | `$_SESSION['qidus_locale']` + cookie `qidus_locale` (365d) | `POST /locale`, `Locale::detectFromGlobals()` | `Translator::text()` | Preserved across sign-in/out/expiry |
| Flash messages | `$_SESSION['_qidus_asset_flash']` | `AssetWorkspaceContext::flash()` | `pullFlash()` (one-shot) in `renderView()` | Cleared on next render |
| Business data | MariaDB (38 tables) | UseCases | Repositories | Persistent; no cache layer |
| Search index | `search_documents` + `search_index_state` | `SearchIndexer` (web search miss + CLI cron) | `MariaDbSearchEngine` | Eventual consistency; watermark-based `--if-stale` |
| Job queue | `platform_jobs` | `JobQueueRepository::enqueue()` (only `notifications.prune` daily) | `JobWorker::run()` via cron | `queued→running→succeeded|failed` with backoff |
| File storage | `storage/app/private/` | `LocalPrivateFileStorage` | `DocumentController::download()` | Private; served via auth check only |
| Static assets | `public/assets/` | Deploy | Browser (versioned URLs) | Cache-busted via `AssetUrl::versioned()` |

**No** Redux/Zustand/localStorage/sessionStorage/URL-state/JS framework state — **VERIFIED**. The only client JS is `ethiopian-datepicker.js` (date picker). All filtering/pagination is server-side query-string (`?q=&status=&page=`). After refresh, state is re-derived from session + DB. After logout, session is destroyed (locale preserved). After errors, flash + validation errors re-render the form with preserved input (`extractDraft()` in register controller — **HIGH CONFIDENCE**).

---

## L. Business Rules (extracted, with locations)

**Assets:**
- Register: active category required; default location must be active; acquisition EC date required; `straight_line` requires useful life 1–1200 months (falls back to category default); ≤15 lines, qty 1–50/line, ≤100 total; each unit becomes a serialized `AST-XXXXXX` asset (`RegisterAssetsUseCase`).
- Status: only workflow transitions allowed; note required for `mark_under_repair/report_missing/retire/dispose` (`AssetStatusWorkflow::TRANSITION_META`).
- Disposal: method ∈ `DISPOSAL_METHODS` (see `ManageAssetUseCase`), reason ≥10 chars, one pending disposal per asset, disposed assets immutable (`requestDisposal`).
- Custody: disposed blocked entirely; retired blocked for assign/transfer (return allowed); transfer must change custodian or location; assign requires custodian; transfer requires reason ≥3 chars; handover EC date required, expected return ≥ handover; AST-03 approval gate via `platform_settings.require_transfer_approval` (`ManageCustodyUseCase`).
- Maintenance: title 3–180, problem 5–2000, priority ∈ low/medium/high/critical, EC date required, disposed assets blocked; approval gate via `enforce_maintenance_approval` or opt-in (`ManageMaintenanceUseCase`).
- Locations: code unique, sibling name unique per parent, depth ≤6, no self-parent/cycles, cannot deactivate with active assets/children/stocked items (`LocationHierarchy` + `ManageLocationsAndCategoriesUseCase`).
- Depreciation: `EtbMoney::straightLineMetrics()` — depreciable = cost−residual (residual clamped 0..cost), monthly = depreciable/life HalfUp, NBV = cost−accumulated, % = accumulated/depreciable.

**Inventory:**
- Quantities: `DECIMAL(14,3)`, max `99999999999.999`, ≤3 decimals; conversions dimension-safe (package units need explicit item rule) (`UnitCatalog`).
- Receive: active item + active location required; condition ∈ New/Good/Fair/Damaged; unit cost ≤2 decimals (`RecordStockMovementUseCase::receive`).
- Issue: recipient + purpose required; insufficient stock blocked (`on_hand < requested` → error with available/requested) (`::issue`).
- Return: reusable only, linked to open issue, outcome ∈ returned_ok/returned_damaged/lost (`::returnReusable`).
- Adjustment: direction increase/decrease, reason ∈ loss/damage/expiry/count_correction/other, approval required to post (`ManageStockAdjustmentUseCase`).
- Stocktake: snapshot at create; counted/variance per line; submit then approve-and-post; decreases blocked if live on-hand < variance (`ManageStocktakeUseCase::approveAndPost`).

**Procurement:**
- PR: ≤50 lines, asset qty ≤50/line, priority ∈ low/medium/high/urgent, kind ∈ asset/inventory/service; editable only draft/returned; submit requires ≥1 line; quotations only draft/returned/submitted/approved (`ManagePurchaseRequestUseCase`, `ProcurementRules`).
- PR decide: only submitted → approved/rejected/returned; cancel from draft/returned/submitted/approved but blocked if non-cancelled PO exists when approved; reject/return note ≥5 chars.
- PO: only from approved/ordered PR (OD-15); cancel blocked if GRN exists; close from received/partially_received (`ManagePurchaseOrderUseCase`).
- GRN: accepted/damaged/missing per line; posting idempotent per line (`posting_status`); asset lines require whole-number qty + active category; inventory lines post via receive (`RecordGoodsReceiptUseCase`).

**Platform:**
- Passwords ≥12 chars, ≤72 bytes. Usernames: installer `^[A-Za-z0-9][A-Za-z0-9._-]{2,63}$`; roles `^[a-z][a-z0-9_]{1,79}$`, reserved names blocked.
- Money: ETB only, ≤2 decimals input, max 999B ETB, integer santim storage.
- Dates: Ethiopian calendar only for business dates; technical timestamps UTC.
- Numbering: permanent, gap-free (in-tx), 15 series, prefix/digits editable only by `assets:numbering:edit` (asset_manager only).
- Documents: parent-permission required; delete blocked for disposed/approved-disposal/posted-GRN evidence.
- Settings: 12 whitelisted keys only; governance rules locked read-only.
- Self-approval allowed + audited (OD-08). PO-required (OD-15) enforced.

---

## M. Workflow Maps (end-to-end, VERIFIED traces)

**1. Install:** `GET /install` → form (install key + username/display/email/password) → `POST /install` → CSRF → key `hash_equals` (≥32) → throttle → validate username/display/email/password → `GET_LOCK` → tx: insert `super_admin` role + user + `user_roles` + `installation_state(schema_version=1.13.0)` + `PlatformPolicyUpgrader` seeds (all schemas + default policies + sequences) → commit → 303 `/login`. Once `installation_state` exists, `/install` redirects to `/login`.

**2. Login:** `GET /login` (if session valid → 303 home) → `POST /login` → CSRF → length checks → throttle (account+IP) → `UsernamePasswordAdapter` → fail: audit `identity.login.failed` (HMAC username) + 401 generic; success: tx `UPDATE last_login_at` + audit `succeeded` → `SessionManager::signIn()` → 303 `WorkspaceHomeResolver::homePath()` (first permitted: dashboard/register/inventory/…/overview).

**3. Register assets:** `GET /asset/register/new` (`assets:register:create`) → form (category, location, EC dates, depreciation, lines) → `POST` → CSRF → `RegisterAssetsUseCase::execute()` → validate → `reserve('AST', total)` → loop lines × qty: `INSERT assets` + `INSERT asset_events(register)` → audit `asset.registered` → commit → flash + 303 detail. `GET /asset/register/export.csv` (`export` perm) → `AssetRepository::searchForExport()` → `CsvExporter`.

**4. Asset status:** `POST /asset/items/{id}` (`transition` perm) → `ManageAssetUseCase::transitionStatus()` → `AssetStatusWorkflow::canTransition` → note check → `apply()` → `UPDATE assets.status` + `asset_events` + audit → commit → re-render detail with new status buttons (`allowedTransitions()`).

**5. Custody:** `POST /asset/custody` (`create` perm) → `ManageCustodyUseCase::recordMovement()` → validate action/custodian/location/dates → `SELECT assets FOR UPDATE` → disposed/retired guards → if `transfer && require_transfer_approval`: `INSERT asset_requests(custody,pending,payload_json)` + audit, no asset mutation → else: `reserve('CST')` → `INSERT asset_custody_records(is_current=1)` + `UPDATE prior is_current=0` + `UPDATE assets(custodian,location,condition)` + `asset_events(custody)` + audit → commit. `acknowledge()` sets `acknowledged_by/at`. Certificate: `GET /{id}/certificate` → `findForCertificate()` → `custody-certificate.php` view (+ QR payload).

**6. Maintenance:** `POST /asset/maintenance` (`create` perm) → `ManageMaintenanceUseCase::create()` → validate → `SELECT assets FOR UPDATE` (disposed blocked) → `reserve('MNT')` → `INSERT reported` → if approval required: `INSERT asset_requests(maintenance,pending)` → audit → commit. `transition()` → workflow → update status/costs/completion date → audit.

**7. Approvals inbox:** `GET /asset/approvals` (`canAccessApprovals()` = `assets:approvals:view` OR any module `approve`) → `AssetApprovalRepository::listPendingCrossModule()` (asset_requests + mirrored PRs + adjustments + stocktakes, permission-filtered, no double-count) → `POST` (`approve/reject/cancel` per type) → `DecideApprovalUseCase::decide()` (asset_requests) or `ManagePurchaseRequestUseCase::decide()` (PRs) or `ManageStockAdjustmentUseCase::decide()` / `ManageStocktakeUseCase::approveAndPost()` → side effects + mirror sync + audit → commit. Badge: `AssetWorkspaceContext::unifiedPendingApprovalsCount()`.

**8. Inventory receive/issue/return:** `POST /asset/inventory/movements` (`receive|issue|return` perm) → `RecordStockMovementUseCase::receive/issue/returnReusable()` → validate → `lockItemById` (active check) → `toBaseQuantity()` → `lockOrCreateBalance` → insufficient check (issue) → `updateBalance` → `reserve(RCV|ISS|RTN)` → `INSERT inventory_movements` → audit → commit. Acknowledge: `acknowledge()` sets `acknowledged_by`.

**9. Adjustment:** `POST /asset/inventory/adjustments` (`create`) → `submit()` → `reserve('ADJ')` → `INSERT pending` → audit. `decide(approve|reject|cancel)` (`approve|reject` perm; requester may cancel own with `view`) → approve: `lockOrCreateBalance` + insufficient check → `INSERT adjustment_in/out movement` + `updateBalance` + `recordDecision(approved)` → audit.

**10. Stocktake:** `POST /asset/inventory/stocktakes` (`create`) → `create()` → `reserve('STK')` → `INSERT open` + `snapshotLines()` (system qty per item/location). `saveCounts()` (`count` perm) → `updateLineCount(counted, variance=counted−system)`. `submit()` (`submit` perm) → `open→submitted`. `approveAndPost()` (`approve` perm) → per non-zero variance: `lockOrCreateBalance` + insufficient check → `INSERT approved adjustment(count_correction)` + `INSERT adjustment_in/out movement` + `updateBalance` → `markPosted` → audit. `cancel()` → `cancelled`.

**11. Procurement PR→PO→GRN:** `POST /asset/procurement` (`create`) → `create()` → `reserve('PR')` → `INSERT draft` + lines. `addLine/removeLine/addQuotation/selectQuotation` (draft/returned). `submit()` → `draft/returned→submitted` + upsert `asset_requests(purchase,pending)` mirror. `decide()` → `approved|rejected|returned|cancelled` + mirror sync. `POST /asset/procurement/orders` (`create`) → `createFromRequest()` (approved only) → `reserve('PO')` → `INSERT issued` + lines → PR→`ordered`. `POST /asset/procurement/receipts` (`create`) → `recordReceipt()` → `reserve('GRN')` → `INSERT` + lines → PO totals/status update. `postLine()` (`post` perm) → inventory receive or asset registration → `markLinePosted(posted)` → PO/PR status cascade (`partially_received→received`).

**12. Documents:** `POST /asset/documents` (`upload` + parent `edit/create`) → `ManageDocumentsUseCase::upload()` → validate file + parent exists + parent perm → `reserve('DOC')` → `LocalPrivateFileStorage::store()` → `INSERT documents` → audit → commit. `GET /{id}/download` (`view` + parent `view`) → stream file. `POST /{id}/delete` (`delete` + parent write) → retention lock check → soft-delete flag (`deleted_by/at` — **HIGH CONFIDENCE**, exact columns in `documents.sql` not fully quoted) + audit.

**13. Search:** `GET /asset/search?q=…` → `requireBusinessUser()` → `GlobalSearchUseCase::search()` → `AmharicNormalizer` → `MariaDbSearchEngine` (index + permission filter) → `SearchHighlighter` → `search/index.php` grouped by type. Index refresh: web miss triggers `SearchIndexer` for stale types; cron `bin/search-reindex.php --if-stale` rebuilds.

**14. Reports:** `GET /asset/reports` → `requireBusinessUser()` → `ReportCatalog` filtered by `allows(view_all)` → `GET /{slug}` → `RunAssetReportUseCase` → `AssetReportRepository` → `show.php`; `/print` → `print.php`; `/pdf` → `DompdfRenderer` + `reports/pdf.php`; `/export` → CSV (requires `export_all`).

**15. User/role admin:** `GET/POST /admin/users` (`platform:identity:accounts:*`) → `UserManagementController::mutate()` → `AccountManagementService::create/update/deactivate/reset` → invariants + tx + `SecurityAuditWriter` → bump `authz_version/session_version`. `GET/POST /admin/roles` → `RolePermissionController` → `RolePermissionService` → Casbin policy edits + version bumps.

**16. Jobs/notifications:** Cron `php bin/jobs-work.php` → enqueue daily `notifications.prune` (idempotent) → `JobWorker::run()` → `PruneNotificationsJob` (delete >180d) → `markSucceeded`. Inbox: `GET /asset/notifications` → `NotificationRepository::listForUser()`; `POST /{id}/read` → `markRead()`.

---

## N. Status / State Transition Maps (all VERIFIED)

**Asset (`AssetStatusWorkflow`, Symfony StateMachine, initial `in_service`):**
```
in_service ──mark_under_repair──→ under_repair ──return_to_service──→ in_service
in_service ──report_missing──→ missing ──mark_found──→ in_service
under_repair ──report_missing──→ missing
in_service|under_repair|missing ──retire──→ retired ──dispose──→ disposed (terminal)
```
Note required: `mark_under_repair, report_missing, retire, dispose`. Disposed is terminal. Retired→disposed only via `dispose` (DecideApproval auto-steps `retire`→`dispose` when approving disposal from non-retired).

**Maintenance (`MaintenanceWorkflow`, initial `reported`):**
```
reported ──approve──→ approved ──start_work──→ in_progress ──wait_for_parts──→ waiting_for_parts
waiting_for_parts ──resume_work──→ in_progress
in_progress|waiting_for_parts ──complete──→ completed (terminal)
reported|approved|in_progress|waiting_for_parts ──cancel──→ cancelled (terminal)
```
Note required: `wait_for_parts, cancel`. Open = reported/approved/in_progress/waiting_for_parts.

**Asset requests (`asset_requests.status`):** `pending → approved|rejected|cancelled` (terminal, `FOR UPDATE` guarded, cannot re-decide). Types: `disposal|maintenance|custody|purchase`.

**Inventory adjustments:** `pending → approved|rejected|cancelled`. Approve posts movement; reject/cancel do not.

**Stocktakes:** `open → submitted → posted` (terminal) + `open|submitted → cancelled`. Only `submitted` can post.

**Purchase requests (10):** `draft → submitted → approved|rejected|returned|cancelled`; `returned → submitted` (re-submit); `approved → ordered → partially_received → received → closed`; `cancelled` from draft/returned/submitted/approved (blocked if PO exists when approved). Editable: draft/returned only.

**Purchase orders (5):** `issued → partially_received → received → closed` + `issued|partially_received → cancelled` (blocked if GRN exists).

**GRN lines (`posting_status`):** `pending → posted|not_applicable` (service lines). Idempotent: re-post is no-op/error — **HIGH CONFIDENCE** (exact error text not quoted).

**Users:** `active|disabled|locked`. Only `active` can authenticate; `currentUser()` rejects others.

**Jobs:** `queued → running → succeeded|failed`; failed retries with backoff until `max_attempts` (default 3 for prune, policy max 8).

**Locations/categories/items/suppliers:** `is_active 1↔0` (toggle, with referential guards).

---

## O. External Integrations

**VERIFIED: None.** No HTTP clients, no webhooks, no email/SMS/payment/cloud/monitoring integrations exist in code.

- `app/Integrations/SSMS/` is empty scaffolding (3 `.gitkeep`). No SSMS client, mapping, or sync code. No config for SSMS endpoints/credentials.
- No `curl`, Guzzle, `HttpClient`, `mail()`, SMTP, Twilio, Stripe, or bank connectivity code found (grep verified; only `payment_status` enum + free-text `finance_reference` exist as future links).
- No outbound network calls at all. All “integrations” are internal libraries (Kenat, Brick, Casbin, Dompdf, chillerlan QR, Monolog, Slim, PHP-DI, Phinx, Symfony Workflow).
- `resources/templates/email/` exists but contains no verified email-sending code (**UNKNOWN** — templates without sender; see §T).
- Background processing is cron + DB table only (`bin/jobs-work.php`, `bin/search-reindex.php`). No daemon, no broker, no scheduler in code (cron schedule is host config — **UNKNOWN**).

---

## P. Configuration

**VERIFIED configuration:**
- `config/local.php` (gitignored, chmod 600 per `local.example.php`): `APP_ENV, DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASSWORD, QIDUS_INSTALL_KEY, QIDUS_RATE_LIMIT_KEY`. `Settings::fromEnvironment()` reads file first, then `getenv()` overrides (env wins). All values must be strings; missing required → `RuntimeException` → 503 `QIDUS-BOOT-*`.
- `.env.example` (repo root): same 8 keys with placeholder values (host-provided env, not repo secrets).
- `phinx.php`: `production` (env `DB_*`) + `testing` (env `TEST_DB_*`, default `qidus_test`), `version_order=creation`.
- `config/casbin-model.conf`: allow-only RBAC model (see §J).
- `phpunit.xml`: bootstrap `vendor/autoload.php`, suites `tests/Unit` + `tests/Integration`, `failOnWarning/failOnRisky=true`.
- `composer.json`: PHP ≥8.5, 15 prod deps, PHPUnit dev, scripts `test`/`lint`.
- Storage paths (hardcoded): `storage/sessions/` (must exist+writable), `storage/logs/app.log`, `storage/app/private/` (documents), `storage/{cache,backups,search-indexes,temp}/`.
- CSP headers (hardcoded in `public/index.php` + `AssetWorkspaceContext`): default `script-src 'none'`; datepicker pages `script-src 'self'`.
- Timezone: `Africa/Addis_Ababa` for business dates; UTC for technical timestamps.

**CONFIGURATION EXPECTED BUT NOT PRESENT (UNKNOWN):**
- No `config/local.php` in repo (by design, gitignored) — production values unverifiable.
- No Docker/CI beyond `.github/workflows/identity-auth.yml` (single workflow). No cron schedule file, no web-server config (`.htaccess` only in `storage/app/private/`), no TLS config, no backup/restore docs beyond `CPANEL_DEPLOYMENT.md` (not fully read — **INFERENCE**: cPanel shared hosting).
- No feature flags, no multi-tenancy config, no `organization_id` (single-org per installation — **VERIFIED** absent from schemas).

---

## Q. Error Handling

**VERIFIED behavior:**
- **Boot failures:** Missing `vendor/autoload.php`, missing error helpers, missing DB/session config, HTTPS-in-prod violation → `ErrorPage::html()` + `X-Error-Code: QIDUS-{DEP|BOOT|SEC}-*` + `error_log` JSON (`reference, reason, exception, file, line`) + optional Monolog `AppLogger`. 503 + `Retry-After: 60` for 503s. No stack traces to client.
- **Request failures:** Slim `addErrorMiddleware(false,false,false)` (no display/log by Slim) + custom handlers: `HttpNotFoundException` → 404 `QIDUS-404-*`, `HttpMethodNotAllowedException` → 405 + `Allow` header, `AccessDeniedException` → 303 `/login` (unauth) or 403 `QIDUS-403-*` with fallback link, default `Throwable` → 500 `QIDUS-APP-*` + `logFailure()` (sanitized message ≤500 chars, basename+line only). All error responses: `Cache-Control: no-store, private`, `nosniff`, `DENY`, `strict-origin-when-cross-origin`, `noindex,nofollow`, CSP `script-src 'none'`.
- **Validation:** `AssetValidationException` / `InventoryValidationException` / `ProcurementValidationException` carry `field→message` maps; controllers catch, flash `danger`, re-render form with input preserved + field errors (HTTP 422 or 200 with errors — **HIGH CONFIDENCE**, exact status varies by controller; register create returns 403 on CSRF, 422 on validation in some paths).
- **CSRF:** `validCsrf()` (`hash_equals`) on every POST; failure → 403 `QIDUS-CSRF-*` (logout/locale) or flash + re-render (business controllers).
- **DB/transaction:** UseCases wrap mutations in tx; on `Throwable` rollback if started tx, rethrow → 500 handler. `SELECT … FOR UPDATE` prevents lost updates. Duplicate-key `PDOException` mapped to friendly `DomainException` (e.g. username/role exists).
- **Jobs:** `JobWorker` catches per-job `Throwable`, `markFailed()` with backoff, logs only `job_type/correlation_id/exception_class/attempt` (never payload/message/stack). Worker exit 1 if any failed.
- **Logging:** `error_log('QIDUS …' . json)` for boot/app failures; `AppLogger` (Monolog) for job events + app failures when available. No PII/SQL in logs (verified in `JobWorker` + `bin/jobs-work.php` comments).
- **Retry/fallback:** No HTTP retry, no external-service fallback (no external services). Search index falls back to source extraction on miss (**HIGH CONFIDENCE**). Numbering `peekNext()` falls back to `PREFIX-000001` if series missing (preview only).

---

## R. Dependency Graph

**Internal (VERIFIED via `use` + constructor injection + `require_once` lists):**
- `public/index.php` → `Settings, PdoFactory, SessionManager, CasbinAuthorizer, AuthorizationGuard, PlatformPolicyUpgrader, WorkspaceHomeResolver` + all controllers (lazy).
- Every business controller → `AssetWorkspaceContext` (auth/CSRF/shell) + `AuthorizationGuard` + `CasbinAuthorizer` + `SessionManager` + `PDO` + UseCase + Repository + `BusinessAuditWriter` + `SequenceNumberGenerator` + `EthiopianCalendar` + `EtbMoney`/`UnitCatalog` (as needed).
- UseCases → Repositories + `BusinessAuditWriter` + `SequenceNumberGenerator` + `EthiopianCalendar`/`EthiopianDate` + `EtbMoney`/`UnitCatalog` + Workflow classes + `PlatformSettingsRepository` (custody/maintenance/dashboard).
- Cross-module: `RecordGoodsReceiptUseCase` → `RegisterAssetsUseCase` + `RecordStockMovementUseCase` (asset/inventory posting); `ManagePurchaseRequestUseCase` → `asset_requests` mirror (procurement→assets); `DecideApprovalUseCase` → `procurement_requests` sync (assets→procurement); `AssetWorkspaceContext::unifiedPendingApprovalsCount()` reads all 4 approval tables.
- Platform hotspots: `PermissionCatalog` (imported by migrations, upgrader, controllers, tests), `PlatformPolicyUpgrader` (migrations + `public/index.php` + CLI), `AssetWorkspaceContext` (all `/asset/*` controllers), `BusinessAuditWriter` (all UseCases), `SequenceNumberGenerator` (all numbering UseCases), `EthiopianCalendar` (all date UseCases + views), `UnitCatalog`/`EtbMoney` (all quantity/money UseCases).

**External (VERIFIED via `composer.json` + imports):** `brick/math, brick/money, casbin/casbin, chillerlan/php-qrcode, dompdf/dompdf, laminas/laminas-authentication (installed, unused), melakudemeke/kenat-php, monolog/monolog, php-di/php-di, robmorgan/phinx, slim/psr7, slim/slim, symfony/workflow`. Transitive: `cakephp` (via Phinx?), `laravel` (via Dompdf?) — present in `vendor/` but not directly imported (**UNKNOWN** — see §S).

**Tightly coupled / change-risk:** `public/index.php` lazy-loader file lists must match actual class files (stale list = fatal). `PermissionCatalog::DEFAULT_POLICIES` must match `PlatformPolicyUpgrader` + migrations + `RBAC_PERMISSION_MATRIX.md` (three places). `asset_requests` mirror (procurement↔assets) must stay in sync across `submit()`/`decide()` in two UseCases. `asset_sequences` is shared by all modules (single table, `FOR UPDATE` contention hotspot).

**Circular dependencies:** None verified (all dependencies flow Presentation→Application→Infrastructure→DB, Domain has no infra imports except `EthiopianCalendar` in `AuditCatalog` — minor, not circular).

---

## S. Potential Problems (documented, NOT fixed)

1. **Finance is design-only.** 31 F-designs + 4 planned roles + `payment_status`/`finance_reference` fields suggest Finance, but zero Finance code/tables/routes exist. Any Finance expectation (income/expense/payment/budget/reconciliation) will fail. **VERIFIED.**
2. **No API/mobile.** `Presentation/Api/` empty; PRD/architecture mention web+API+Flutter, but only HTML exists. External consumers cannot integrate. **VERIFIED.**
3. **SSMS integration empty.** Scaffold dirs only. Standalone-only today. **VERIFIED.**
4. **Laminas Authentication installed but unused.** `composer.json` requires `laminas/laminas-authentication ^2.18`; auth is custom (`SessionManager` + `UsernamePasswordAdapter`). Dead dependency (license/audit surface). **VERIFIED** (no `Laminas\Authentication` imports found in `app/`).
5. **Dual/triple schema sources.** DDL lives in `database/schema/*.sql` + Phinx migrations + `PlatformPolicyUpgrader::ensure*Schema()` (which re-executes the same SQL). Drift risk: editing one without the others diverges fresh-install vs upgrade paths. **VERIFIED.**
6. **Lazy `require_once` fragility.** `public/index.php` + `bin/search-reindex.php` hardcode file lists. Adding/renaming a class without updating the list breaks runtime (stale classmap resilience trades off against maintainability). **VERIFIED.**
7. **Duplicated nav/permission logic.** `AssetDashboardController::index()` builds `$navPerms` inline (lines ~70–110) duplicating `AssetWorkspaceContext::navPermissions()`. Divergence risk (dashboard vs shell nav). **VERIFIED.**
8. **Two approval deciders, one inbox.** `DecideApprovalUseCase` (asset_requests) + `ManagePurchaseRequestUseCase::decide()` (procurement_requests) + `ManageStockAdjustmentUseCase::decide()` + `ManageStocktakeUseCase::approveAndPost()` all write to the unified inbox/mirror. Mirror sync (`asset_requests` ↔ `procurement_requests`) is manual SQL in both directions; missed sync = badge/count drift. `unifiedPendingApprovalsCount()` has anti-double-count logic for mirrored PRs — complex and fragile. **VERIFIED.**
9. **`SequenceNumberGenerator::reserve()` gap claim.** Docblock says “gap-free when pairing with business inserts” but standalone `reserve()` commits immediately (own tx). If caller forgets tx, rollback leaves gaps. Also `peekNext()` returns fake `PREFIX-000001` when series missing (preview lie). **VERIFIED.**
10. **Self-approval allowed (OD-08).** Any approver can approve own request (flagged, not blocked). Combined with `department_head` holding both request+approve perms, segregation-of-duties is weak. **VERIFIED** (by design, documented).
11. **No object-level scoping beyond parent-perm.** Documents/search/audit enforce parent/module perms, but asset/inventory/procurement detail pages enforce only `*:view` (no department/location scoping). Any viewer with `view` sees all records. **HIGH CONFIDENCE** (no location/department filter in `findById` paths verified).
12. **Polymorphic documents have no FK.** `documents.entity_type/entity_id` has no FK constraint (by design). Orphaned documents possible if parent deleted (parents use `RESTRICT` mostly, but `SET NULL` cases exist). **VERIFIED.**
13. **Search eventual consistency.** Index is refreshed on web miss + cron `--if-stale`; no transactional outbox. Stale results possible between writes and reindex. **HIGH CONFIDENCE.**
14. **Jobs: single handler.** Only `notifications.prune` registered. Any future job type without handler fails with “No registered handler”. No scheduler in code (cron-dependent). **VERIFIED.**
15. **Empty scaffold dirs suggest incomplete cleanup.** `Core/{Bootstrap,Container,Routing}`, `Platform/{Approvals,Workflow,Reporting,Exports,Api,Security}`, `Modules/*/Domain/{Entities,Policies,ValueObjects}`, `routes/`, `tests/{Feature,Security,Fixtures}` are `.gitkeep` only. **VERIFIED.**
16. **POTENTIAL SECURITY CONCERN — REQUIRES VERIFICATION:** `AssetWorkspaceContext::renderView()` uses `extract($vars, EXTR_SKIP)` + `require view`. If any controller passes user-controlled keys, variable injection is possible (mitigated by `EXTR_SKIP` + hardcoded keys, but not proven for all 27 controllers). Similarly, `LoginController::render()` same pattern. No evidence of exploit, but worth auditing.
17. **POTENTIAL SECURITY CONCERN — REQUIRES VERIFICATION:** File upload validation (`DocumentFileValidator`) was not fully traced (allowlist, MIME sniffing, size limits, polyglot handling). Private storage + authenticated download mitigates, but validator strength unverified.
18. **POTENTIAL SECURITY CONCERN — REQUIRES VERIFICATION:** `QIDUS_INSTALL_KEY`/`QIDUS_RATE_LIMIT_KEY` handling (≥32 bytes enforced at install, but `LoginController` uses `required('QIDUS_RATE_LIMIT_KEY')` which throws → 503 if missing; HMAC key rotation/revocation not implemented). No evidence of leak, but ops risk.
19. **Vendor committed.** `vendor/` is committed (CI verifies `vendor/composer/installed.json` matches `composer.lock` prod packages, 0 dev). Large repo, supply-chain surface. **VERIFIED** (per CI + `vendor/` presence).
20. **No soft delete / no `organization_id`.** Hard deletes only via migrations/`down()`; business rows are never deleted (only deactivated). Single-org assumption blocks future tenancy without schema change. **VERIFIED.**

---

## T. Unknowns (cannot be verified from source)

- **Production host/config:** Actual `config/local.php` values, DB host/version, PHP extensions on host, web-server (Apache/Nginx) config, TLS, cron schedule for `bin/jobs-work.php` + `bin/search-reindex.php`, backup/restore procedure, log rotation. **UNKNOWN — NOT VERIFIED FROM SOURCE.**
- **Password reset / credential recovery:** `users.credential_version` exists, but no reset flow, email sender, or token code found. Whether reset is manual (DB edit) or missing is **UNKNOWN**.
- **Email templates:** `resources/templates/email/` exists; no sender code found. Whether emails are sent (and via what) is **UNKNOWN**.
- **`assets.source_type='expense'` writer:** Enum allows it, but no Finance flow sets it. Whether any code path writes `expense` is **UNKNOWN** (grep found no Finance writer).
- **`JobQueueRepository::claimNext()` exact SQL:** `FOR UPDATE SKIP LOCKED` vs simple `UPDATE … LIMIT` not fully quoted. Concurrency safety under multi-host cron is **INFERENCE — REQUIRES VERIFICATION**.
- **Search engine relevance/performance:** `MariaDbSearchEngine` query construction (LIKE vs FULLTEXT, ranking, pagination) not fully traced. Amharic normalization quality vs SSMS source data unverified.
- **Dompdf Ethiopic rendering:** Font embedding (`NotoSansEthiopic.woff2`) present, but multi-page/PDF correctness with real data unverified (requires runtime test).
- **Test coverage gaps:** 39 test files exist, but `Feature/Security/Fixtures` empty; whether Finance/SSMS/API paths have tests is moot (no code). Integration tests require live MariaDB (CI provides it).
- **Design PNGs vs implementation:** 57 PNGs (A/F/S) were not pixel-compared to views. Whether views match designs is **UNKNOWN** (would require visual diff).
- **PRD/Architecture PDFs:** `docs/product/reference/*.pdf` + `docs/architecture/reference/*.pdf` were not parsed in this pass (checksums in `PRODUCT_AND_ARCHITECTURE_SOURCES.md`). Requirement-to-code traceability beyond `PermissionCatalog` comments is **UNKNOWN**.

---

## U. Documentation / Implementation Mismatches

1. **`Qidus Asset and Finance Design/AUDIT.md` + `PRD-ARCHITECTURE-ANALYSIS.md` say “no application codebase”** (“this checkout contains design images and their audit, not an application codebase”). **MISMATCH — outdated.** Code now exists (139 PHP files, 38 tables, 70+ routes). Treat those docs as pre-code requirements, not current-state truth.
2. **`docs/architecture/RBAC_PERMISSION_MATRIX.md` counts vs `PermissionCatalog`:** Doc says asset_manager 77 policies (§6), procurement_officer 25 (§6), 22 resources. **HIGH CONFIDENCE match** (catalog `DEFAULT_POLICIES` + `RESOURCES` count 22 verified; exact 77/25 not recounted line-by-line in this pass — **INFERENCE** they match, spot-checked super_admin/Finance).
3. **`SequenceNumberGenerator` “gap-free” claim:** Docblock says gap-free, but standalone `reserve()` commits immediately (see §S.9). **MISMATCH (partial)** — true only when caller holds tx.
4. **`PermissionCatalog` “14 built-in PRD §4.1 roles”:** Code has 14, but 4 are `planned` with zero policies. Doc implies 14 roles exist; 4 are placeholders. **MISMATCH (minor)** — status field clarifies, but role count alone overstates implemented RBAC.
5. **Finance in repo name/designs vs code:** Repo is “Asset and Finance”, designs include F-01…F-31, but Finance module is empty. **MISMATCH — requirements vs implementation.** Code is the truth: Finance does not exist.
6. **`composer.json` “Standalone Qidus Finance and Asset Management platform”:** Finance half is aspirational. **MISMATCH (minor)** — same as above.
7. **No README at repo root** (verified absent). `docs/PRODUCT_AND_ARCHITECTURE_SOURCES.md` is the closest index. **MISMATCH (docs gap)** — new contributors lack entry-point docs.

---

## V. Change Impact Map

| If you change… | Likely affected | Why / watch out |
|---|---|---|
| `PermissionCatalog` (roles/resources/policies) | All controllers (`requireAccess`), `PlatformPolicyUpgrader`, migrations, `/admin/roles`, `WorkspaceHomeResolver`, `AuditCatalog`, `DocumentCatalog`, `SearchCatalog`, `ReportCatalog`, tests | Three-way sync: catalog ↔ upgrader/migrations ↔ docs. Missing policy = 403; extra policy = privilege creep. Super_admin isolation must be preserved. |
| `public/index.php` routes/lazy loaders | All features | Hardcoded `require_once` lists must be updated for new classes. Missing route = 404; missing require = fatal. |
| `SessionManager::currentUser()` / version checks | Every authenticated request | Changing timeouts/versions logs out all users or weakens revocation. |
| `AssetStatusWorkflow` / `MaintenanceWorkflow` | Asset detail, custody, maintenance, approvals, reports, search, audit | Symfony StateMachine definitions drive both backend guards and UI buttons. Illegal transition = exception → 500. |
| `DecideApprovalUseCase` + PR mirror sync | Approvals inbox, PRs, custody transfers, disposals, maintenance | Two deciders + mirror SQL must stay consistent. Badge counts (`unifiedPendingApprovalsCount`) depend on mirror state. |
| `SequenceNumberGenerator` / `asset_sequences` | All numbering (AST/CST/DSP/MNT/ITM/RCV/ISS/RTN/ADJ/STK/SUP/PR/PO/GRN/DOC) | Shared table, `FOR UPDATE` contention. Prefix/digits changes affect uniqueness/format. |
| `UnitCatalog` / `EtbMoney` | Inventory balances, procurement totals, asset costs/depreciation, reports | Scale/rounding changes corrupt historical quantities/money. Never float. |
| `EthiopianCalendar` / `EthiopianDate` | All business dates, filters, exports, PDFs | EC↔GC conversion errors shift dates. Storage format `DD/MM/YYYY` + Y/M/D split must stay in sync. |
| `database/schema/*.sql` + migrations + upgrader | Fresh installs vs upgrades | Must edit all three. `installation_state.schema_version` gates upgrade path. |
| `AssetWorkspaceContext` (auth/shell/nav) | All `/asset/*` pages | Single point for CSRF/shell/CSP/nav. Breaking it breaks every business page. |
| `DocumentCatalog` / `DocumentFileValidator` | Document Centre, all module attachments, search, audit | Parent-perm map + validator are security boundaries. Retention lock protects evidence. |
| `SearchCatalog` / `SearchIndexer` / `MariaDbSearchEngine` | Global search, CLI reindex | New entity type needs catalog + extractor + index + permission. Stale index = missing results. |
| `ReportCatalog` / `AssetReportRepository` | Reports hub, print/PDF/export | Per-report perms (`view_all`/`export_all`) are authZ boundaries. |
| `PlatformSettings` (`DepartmentSettingsCatalog`) | Custody approval gate, maintenance approval gate, dashboard low-stock, registration defaults | Toggling `require_transfer_approval`/`enforce_maintenance_approval` changes workflow behavior globally. |
| `JobQueueRepository` / `JobWorker` / `bin/jobs-work.php` | Notifications prune, future jobs | Only one handler registered. Cron schedule is host config (unknown). |
| `resources/views/*` + `resources/lang/*` | All HTML, i18n | Views use `extract()` + `$e()` escaping. Missing lang key falls back to key string (check `Translator`). CSP forbids inline JS/CSS. |
| `config/casbin-model.conf` | All authZ | Allow-only model. Changing matcher/effect redefines every permission. |

**Smallest-safe-change principle (per §37–38):** Before any future modification, trace the exact feature → files → functions → workflow → DB/API/frontend/side-effects/regressions, then make the minimum change preserving existing patterns. Do not redesign, do not introduce dependencies, do not rewrite working modules for style.

---

## Completeness Checklist (§31)

- [x] Repository structure (§C) · Technology stack (§B) · Entry points (`public/index.php`, `bin/*`) · Application architecture (§D)
- [x] Modules (§E) · Important files (§F) · Functions/classes (§G) · Components (views, 48 files) · Services (UseCases/Repositories) · Controllers (27) · Routes (§I, 70+) · Middleware (none — per-controller auth, §D) · Database (§H, 38 tables) · Models (repositories, no ORM) · Migrations (15) · APIs (none — HTML only, §I)
- [x] Authentication (§J) · Authorization (§J) · State management (§K) · Business rules (§L) · Status transitions (§N) · Error handling (§Q) · External integrations (§O, none) · Configuration (§P) · Environment dependencies (§P/T) · Background jobs (§M.16) · Scheduled tasks (cron, host-unknown) · Webhooks (none) · File/storage (§K) · UI workflows (§M) · Backend workflows (§M) · Dependencies (§R) · Data/control flows (§D/M) · Security boundaries (§J/S) · Inconsistencies (§S/U) · Unknowns (§T)

**ANALYSIS COMPLETE** for all code present in this checkout. Areas explicitly marked UNKNOWN/INFERENCE above remain unverified and must not be treated as fact.

---

*End of report. No production code was modified during this analysis.*
