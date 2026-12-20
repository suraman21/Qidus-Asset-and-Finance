# Asset Department Completion — Staged Implementation Plan

**Plan baseline:** `main` commit `8614c1a7c77170cbbd790181b2337df3045c905f`; current working branch `arena/3982b45c-qidus-asset-and-finance`. Plan is based on `ASSET_PRD_ARCHITECTURE_GAP_ANALYSIS.md`, PRD v1.0, Architecture Baseline v0.1, and the Universal AI Software Change/Patch/Update Protocol supplied by the owner.

**Execution rule:** one independently reviewable phase at a time; trace impact before each phase; preserve existing behavior; add tests at the right layer; verify and inspect the full diff before taking the next phase. Do not bundle major scope areas into one patch. No branch changes, no package upgrade, no database change, no permission change, no UI redesign without explicit justification. Any requirement the source documents leave open is a decision gate, not an invitation to guess.

## Objective / contract

Advance the existing asset-department product toward verified alignment with the PRD and architecture baseline by completing specific, traceable gaps: asset registration completeness; identification and scan workflow; Amharic-capable printable/PDF outputs; authorized exports; asset/procurement/document links; and (if explicitly in scope) shared REST/mobile field operations. Finance remains a separate department; this plan does not create Finance screens or accounting logic.

### Current verified baseline

- Core PHP web fixed-asset workflows, custody, maintenance, disposal, locations, audit/documents, QR generation, report CSV/PDF and procurement-to-asset receipt are present.
- Exact baseline CI succeeded, including unit/integration, migrations and browser-flow tests.
- There is no Flutter app, REST API, barcode generator/scanner, XLSX implementation, asset/custody server-PDF endpoint, periodic depreciation posting workflow, or proof of design/device/print quality in the tracked main source.

### Constraints to preserve

- Existing user permissions, CSRF/session behavior, number-series behavior, data model meaning, current routes and user workflows unless the phase's accepted requirements require a documented change.
- Maintain source-code truth; do not claim runtime behavior based only on names/docs.
- No Finance module implementation in this asset-department plan. Cross-department links require an agreed interface/identifier and remain references until Finance actually exposes a contract.
- Avoid irreversible schema changes; if later required, first prepare backward compatibility, data handling, migration/rollback and installation implications.
- Do not introduce dependencies without version, license, security, compatibility, hosting and impact review.

## Phase 0 — Requirement and decision lock (no production code)

**Purpose:** resolve PRD OD-13 and architectural details before selecting barcode, label, document and mobile behavior.

**Items to confirm from the owner/product authority:**
1. **Asset label identity and stock — mostly decided:** QR is primary; Code 128 is optional and encodes the same asset identifier. Provide editable Standard dual-code (100 × 50 mm, default Code 128 on) and Compact QR (50 × 30 mm) templates through an administrator-facing full visual designer. Keep templates independent of named stock profiles; seed Standard adhesive (100 × 50 mm) and Compact adhesive (50 × 30 mm) starter profiles as non-printable drafts; administrators must choose sheet or roll and complete the corresponding physical dimensions before a profile can print. Persist each independently in `asset_stock_profiles`; changes are transactional and audited, retired profiles are retained, and invalid/incomplete profiles cannot print. Permit additional administrator-defined profiles. Sheet profile data distinguishes individual label width/height from full sheet width/height, and includes rows/columns, orientation, per-edge safe margins and horizontal/vertical gaps. Roll profile data is separate: roll width, individual label dimensions, feed direction/orientation, label gap and continuous-media mode; do not force sheet-only fields onto rolls. Let the OS print dialog select the actual printer; defer printer-specific integrations. Validate fit, overlap and configured safe margins in preview; show errors rather than adjusting dimensions silently. Hardware printable-area behavior cannot be queried reliably through a browser, so driver clipping remains a physical-QA item. Never silently drop Code 128: require an explicit compact-template choice or show a clear warning. The existing 380px label remains a visual reference only. Physical print QA is not claimed until tested on real printer/stock.
2. **QR resolution — hybrid behavior decided; deployment/app-link config open:** keep existing `QIDUS:ASSET:{code}` labels working; add an authenticated in-app scanner for both legacy payloads and HTTPS asset URLs; after sign-in preserve the target and enforce normal server-side asset authorization before opening detail. Newly generated QR labels switch to trusted HTTPS asset URLs only after the canonical production URL is configured and validated. Support Android App Links where the mobile app’s package/signing details are configured, with web fallback. Request camera permission only when the scanner opens; provide typed/pasted fallback. QR content is never a credential or permission.
3. **Label output decided; remaining PDF scope open:** accurate, dimensioned preview and PDF/vector output are required for labels. Remaining PDF scope is custody certificate, asset record/register report, and/or GRN receipt. The PRD directly specifies asset label/report templates; receipt-like records must be selected rather than inferred.
4. Spreadsheet scope: which lists/reports get XLSX, maximum rows/columns, formula safety, localization, filenames, memory/time budget and permitted roles. Decide whether import is in scope; current PRD requires export but the architecture candidate mentions import too.
5. Maintenance / Procurement ↔ Finance boundary: what makes a `finance_reference` a validated link, which team owns the referenced record, lookup contract, authorization and failure behavior. Do not build Finance itself here.
6. Depreciation: whether a period-based schedule/posting is required in the asset department's release; policy for useful life, residual value, rounding, partial periods, disposals and backdated edits. Existing straight-line display is not authorization to invent a posting policy.
7. REST/mobile scope and ownership: whether the Flutter client/API are required in this same repository/release, first supported operations, API authentication/session rules, secure storage, offline-allowed operations and conflict policy. Architecture/PRD call for a mobile client; the tracked main tree has no such project.
8. Confirm that A-01–A-22 are the approved web design sources and identify who approves code-vs-design comparison; A-23/A-24 report designs are not present in the design directory.

**Deliverable/gate:** decisions recorded with owner and acceptance checks before phases whose behavior depends on them. In the absence of a decision, proceed only with independent, non-policy-changing fixes.

## Phase 1 — Complete the fixed-asset registration description field (safe first implementation)

**Why first:** PRD AST-01 includes description; schema and edit use case support it, but the new registration form/use case omit it. This is a specific source-verified gap, local to the existing web flow, with a compatible nullable schema field and no need to alter Finance, numbering, authentication or routes.

**Trace/impact:** `GET/POST /asset/register/new` → `AssetRegisterController::createSubmit()` / draft extraction → `RegisterAssetsUseCase::execute()` line normalization and per-asset INSERT → asset detail edit. Existing batch form supports up to 15 lines / 100 individual assets. New optional description must be per asset line because the existing input model creates line-specific items. Preserve current line quantity expansion, sequence reservation, all-or-nothing transaction, audit rows and ability to edit after registration.

**Minimal file scope:**
- `resources/views/assets/register-new.php`: add one optional description control per registration line, using existing escaping and Amharic/English translation patterns.
- `app/Modules/Assets/Presentation/Web/AssetRegisterController.php`: carry description through draft extraction/default line data.
- `app/Modules/Assets/Application/UseCases/RegisterAssetsUseCase.php`: trim to the existing 500-character asset description convention and persist it in the existing nullable `assets.description` column.
- `resources/views/assets/detail.php`: show a saved description on the asset overview and expose it in the existing edit form (the edit use case already supports it, but the current web form does not).
- `resources/lang/en/assets.php` and `resources/lang/am/assets.php`: add matching description labels/placeholders with locale parity.
- `tests/Integration/FixedAssetsFlowTest.php`: assert described and blank lines, quantity expansion, 500-character truncation, and updating a description through the existing use case.
- `tests/e2e/auth_flow.py`: post a description during registration and assert it renders escaped on overview and edit views.

**Acceptance:** blank description remains accepted; non-empty description survives form → server normalization → DB → detail and can be edited through the existing asset edit workflow; values over 500 characters follow the existing truncate-to-500 convention; Amharic and English catalogs remain aligned; quantity expansion shares the line description across generated units; batch registration/number series and existing behavior remain unchanged; focused tests and CI pass. No migration expected because schema column already exists. If source inspection disproves this impact map, stop and re-plan before editing.

## Phase 2 — Configurable asset identification and print system (partially decision-gated)

**Owner decisions recorded:** QR remains primary and Code 128 is optional, both representing the same asset ID. Provide two editable templates through a full administrator visual designer: Standard dual-code, 100 × 50 mm, Code 128 on by default; Compact QR, 50 × 30 mm, QR plus human-readable asset ID. The designer must support free-form placement, typography, colors and custom content. Template and stock are separate concepts. Seed named starter profiles Standard adhesive (100 × 50 mm) and Compact adhesive (50 × 30 mm) as non-printable drafts; require an administrator to select sheet or roll and complete remaining dimensions before use. Persist independent records in the owner-approved additive `asset_stock_profiles` table; transactional create/edit/activate/retire operations are audited, and retirement preserves records. Invalid/incomplete profiles cannot print. Allow multiple named administrator-defined profiles. Sheet profiles store label-face dimensions separately from full sheet width/height, plus rows/columns, orientation, per-edge safe margins and horizontal/vertical gaps. Roll profiles use a separate shape: roll width, individual label dimensions, feed direction/orientation, label gap and continuous-media mode. Select the actual printer in the operating-system print dialog; defer printer-specific integrations. Printing flow selects template, selects stock, shows physical preview and overflow/barcode-readability checks, then prints at 100%. No barcode may be silently dropped; require explicit compact template selection or a clear warning. Provide label PDF/vector output, configurable school branding and asset information. The first-release token allowlist is organization name, department and optional logo plus asset number, name, description, category, location, brand, model, serial number, condition and acquisition date; asset number is mandatory. Custodian, cost, depreciation, notes and Finance references are excluded. Tokens support visibility, positioning, formatting and appropriate conditions; server-side allowlisting must prevent access to excluded fields. The current 380px label is only a visual reference. Do not claim printer QA without real printer/stock testing.

**QR access decision recorded:** after scan, require sign-in and ordinary asset-view authorization, then open the matching asset detail. Scan payload alone grants no access.

**Implementation progress (2026-12-20):** the additive table/migration and two seeded drafts are in place. A first stock-profile slice now adds millimetre geometry normalization, strict sheet/roll fit checks, audited transactional draft creation/edit/activation/retirement, settings-authorized routes, and a bilingual management page, plus focused geometry/print-eligibility unit cases and MariaDB lifecycle, uniqueness and eligibility integration coverage (added but not executed in this environment). A shared eligibility use case now rejects non-active or geometrically invalid rows for downstream print selection and reports candidate diagnostics rather than silently filtering them; the legacy 380px reference remains available, and the asset label page now presents eligible stock profiles and active templates for selecting the production SVG route. A version-1 structured template definition contract now validates the two fixed-size built-ins, free-form component placement, formatting, safe custom text, limited conditions, school-logo token, asset-field allowlist, code identity/visibility, minimum code dimensions and contrast. A separate additive template table/migration seeds Standard dual-code and Compact QR definitions without mixing them with stock profiles. A repository and transactional/audited create-edit-retire use case with optimistic row-version checks are now present, with MariaDB integration cases added but not run. An `assets:settings`-authorized controller and bilingual designer screen are now wired. The canvas supports mouse/touch dragging, keyboard nudges, millimetre controls, component add/remove, typography/colors, safe custom text, visibility and structured conditions. The preview labels QR/Code 128 marks as schematic; no printable output is generated by this editor. Browser interaction, CSP behavior and MariaDB-backed editing still need runtime verification. A first physical-size SVG output path is now wired separately from the editor: the existing label page lists only eligible active stock profiles and active templates, while `/asset/items/{id}/label.svg` and `/asset/items/{id}/label.pdf` revalidate both selections, enforces exact label-face dimensions (no silent scaling), fills only allowlisted asset fields, emits QR and Code 128 vectors, allows an explicit 1–100 copy count (bounded by sheet grid capacity), places copies into configured sheet cells or along roll feed, and rejects visible unconfigured logos, overlaps, text overflow, and undersized barcodes. The custom Code 128B renderer is standalone and has focused known-symbol/checksum and geometry test sources. This is still a supporting SVG print capability, not complete production print acceptance: code has not been executed because PHP is unavailable; PHP lint/unit/integration tests and MariaDB persistence are unverified; browser print behavior at 100%, runtime PDF rendering and page-box verification, logo configuration, QR scanning, barcode scanner verification, and physical printer/stock QA remain pending. Set browser print scaling to 100%; driver margins can still clip output. The PDF path uses a custom page box in millimetres but has not been executed in this environment.

**Still required before production code:** the visual designer data library is approved (organization name/department/logo; asset number/name/description/category/location/brand/model/serial/condition/acquisition date only); define canonical public URL configuration and validation (HTTPS-only, never derive from an untrusted request Host); obtain Android package/signing details before publishing App Links; complete the PHP-runtime correctness and scanner/physical verification of the platform-owned Code 128 SVG renderer. OS printer dialog is the initial printer integration boundary; no manufacturer-specific behavior is planned.

**Trace/impact verified before edits:** the current asset label is a browser-rendered 380 CSS-pixel card with QR, code, name, category and location, but no physical `@page` size or printer profile. `QrCodeRenderer` emits opaque `QIDUS:ASSET:{code}` QR payloads; QR and label routes require `assets:register:view`. The app globally denies camera permission (`Permissions-Policy: camera=()`), so an in-browser camera scanner needs an explicit route-scoped policy/CSP review. The existing settings catalog/repository persists whitelisted values in generic `platform_settings`, and settings edits already use `assets:settings:edit`, CSRF, and audit. Code 128 enablement should use that path; named stock profiles use the owner-approved additive `asset_stock_profiles` table. The current QR payload is not a URL, so a phone's stock camera cannot open the site directly from it. New URL QR output must remain disabled until a trusted canonical production URL is configured; use a deployment-controlled HTTPS canonical URL, never the request Host, unless later owner direction changes this. Android App Links require app identity/signing metadata not present in this web repository.

**Detailed implementation sequence once the open decisions are locked:**
1. Re-trace label routes, authorization, CSP/Permissions-Policy, `QrCodeRenderer`, settings use case/catalog/repository, asset detail lookup, web tests, existing print CSS, Dompdf integration, and vector/image output headers.
2. Review Code 128 library options for PHP 8.5 compatibility, license/advisories, hosting constraints, and output quality. Reuse a dependency only after review; otherwise scope and test a small platform-owned SVG renderer. Add known-vector/payload tests and ensure the barcode contains only the same validated asset code as the QR.
3. Define editable `standard_dual` and `compact_qr` template contracts, each matched to 100 × 50 mm and 50 × 30 mm starter stocks. Keep template content/layout separate from stock geometry. For sheets, store label-face and sheet/page dimensions separately; validate orientation, per-edge safe margins, rows/columns, and horizontal/vertical gaps. For rolls, use a distinct profile shape for roll width, feed direction, continuous media, individual label size and gaps. Validate physical fit, overlap and configured safe margins; show errors rather than silently adjusting dimensions. Browser preview cannot query a printer driver’s actual printable area, so configured safe margins and physical QA define that boundary. Keep scaling at 100% and reject/flag overflow or barcode minimum-size violations.
4. Add Code 128 enabled-by-default configuration under existing `assets:settings:edit` and audit. Add a backward-compatible migration for the owner-approved `asset_stock_profiles` table; keep each profile an independent record with media-type-specific geometry. Store all measurements in millimetres. Apply server-side validation, transactional create/edit/activate/retire operations, audit each operation, and retire instead of deleting. Seed the two named adhesive profiles as non-printable drafts with label-face dimensions populated; require an administrator to select sheet or roll and complete valid dimensions before activation. Never allow draft, retired, incomplete or geometrically invalid profiles to print. Preserve existing `platform_settings` keys and behavior; keep Code 128 enablement as a simple whitelisted setting. Printer selection remains in the operating-system dialog; any saved preferred-printer value is informational only.
5. Build the approved full visual designer for free-form component placement, typography, colors and custom content. The approved first-release data tokens are org name/department/optional logo and asset number, name, description, category, location, brand, model, serial number, condition and acquisition date; asset number is mandatory. Exclude custodian, financial data, depreciation, internal notes and Finance references. Allow approved tokens to be visible/hidden, positioned, formatted and conditionally displayed as supported. Persist editable templates in dedicated records with a versioned structured definition and audit changes; do not mix template layout definitions into stock-profile rows. Use whitelisted component types and data tokens; do not permit arbitrary HTML, CSS, JavaScript, external URLs or remote assets. The visual editor may use drag/drop controls but must save validated data, not executable markup. Preserve printable minimum size/readability warnings and security boundaries. Provide accurate physical-size preview and vector/PDF outputs; avoid remote assets and embed/trust only reviewed local fonts/resources. Keep existing QR SVG endpoint compatible unless the approved scan resolution requires a versioned payload/route strategy.
6. Implement the approved hybrid scan resolution: accept current `QIDUS:ASSET:<code>` values and trusted HTTPS asset URLs; never follow arbitrary scanned URLs or trust QR contents. Preserve the requested destination through sign-in, then resolve server-side and enforce asset-view authorization before opening detail. Request camera permission only when the scanner is opened; handle HTTPS/browser support, deny gracefully, and provide typed/pasted fallback. Keep URL QR generation disabled until a trusted canonical base URL is configured and validated. Configure Android App Links only after app package/signing metadata are supplied; always retain web fallback.
7. Test unit-level encoding and sizing, PDF/vector dimensions and headers, template field/brand variants, stock profile geometry and CRUD, compact/dual fallback warnings, settings validation/defaults/audit/permissions, legacy and malformed payloads, trusted/untrusted HTTPS URL payloads, destination preservation across sign-in, signed-out and unauthorized access, camera permission timing/denial and typed fallback, Android App Links/web fallback when configured, both locales and CSP. Add screenshots/vector/PDF sample review. Physical scan/print QA remains pending until target printer and stock are supplied and tested.

**Acceptance:** both templates are explicit and physically dimensioned; the full designer persists safe structured definitions, enforces the approved data-token allowlist and requires asset number; Code 128 defaults on in standard dual mode and is never silently omitted; QR/barcode identify the same asset; preview and PDF/vector dimensions match the template; branding and allowed asset fields are configurable; legacy labels remain compatible; new URL labels are emitted only after canonical URL validation; scanned destinations survive sign-in and resolve only after authorization; Android App Links use verified configuration with web fallback; no claim of physical QA without real-device evidence.

## Phase 3 — Other Ethiopic-capable asset/custody PDF documents (decision-gated)

**Depends on:** Phase 0 item 3 and the selected document scope. The asset-label preview/PDF/vector deliverable is covered by Phase 2. Existing `DompdfRenderer` is report-only and forces A4 landscape; custody certificate views are currently HTML print pages.

**Implementation sequence:**
1. Inventory the report renderer interface/template, custody certificate views, CSS, Noto font license/assets, response headers, authorization/audit, storage/cache paths and PDF tests.
2. Select the remaining PDF deliverables (custody certificate, asset record/register report, GRN receipt) and define paper/orientation, localized content, signature blocks, generated-time/date format, page breaks, QR/barcode inclusion, and permissions/audit.
3. Extend the renderer with an explicit paper-format/orientation option only if needed, defaulting current report output to A4 landscape. Add trusted templates only for selected documents.
4. Add authenticated routes with existing per-resource permissions/audit; use private/no-store headers and avoid remote resources.
5. Test PDF signature, font embedding, headers, authorization, date/number/currency output and audit. Visually inspect Ethiopic glyphs, punctuation, wrapping, page breaks, QR/barcode readability and signature space; byte-level assertions alone are insufficient.

**Acceptance:** existing report PDF remains unchanged; each selected document matches its agreed template; Amharic/English samples pass human visual QA on target reader/printer; denied roles cannot export; CI and visual evidence are recorded.

## Phase 4 — Authorized XLSX exports (decision-gated)

**Depends on:** Phase 0 item 4; dependency and host evaluation.

**Implementation sequence:**
1. Select report/register set, size ceilings, data columns, date/money localization rules, formula-safe cell types and hosting limits.
2. Review candidate library version, PHP/extension constraints, licenses/advisories and memory use. Implement behind a Platform export interface only if justified; avoid changing existing CSV behavior.
3. Add export capability to asset register and selected report endpoints, reusing repository filters, report authorization/caps and audit log. Preserve CSV and PDF.
4. Test output workbook opens, formula-like user values remain text, locale/date/numeric data types are correct, max sizes are enforced and unauthorized/partial-permission behavior matches report rules.
5. Measure representative bounded exports in CI/target host; if large data exceeds host budget, use bounded chunks or reject with clear safe error rather than unbounded memory use.

## Phase 5 — Asset and Procurement/Finance references (decision-gated; no Finance module)

**Depends on:** Phase 0 item 5.

**Implementation sequence:**
1. Map existing asset `source_type/source_reference`, maintenance `finance_reference`, procurement request/order finance references/payment statuses, documents and approval records.
2. Define a stable reference contract with the Finance department owner; determine if only text reference, validated lookup, or API/event is intended. Do not fabricate Finance tables/routes.
3. If reference-only is approved, improve formatting/validation and cross-navigation without claiming a transactional link. If lookup/API is approved, define interface and ownership first; do not directly access Finance tables.
4. Test missing/invalid references, permission differences, deleted/archived referenced record, duplicate posting, audit and procurement-to-asset idempotency.

## Phase 6 — Depreciation schedule/report (policy-gated)

**Depends on:** Phase 0 item 6. Not to start until accounting/product policy is approved.

**Implementation sequence:**
1. Reconfirm current persisted cost/accumulated depreciation/residual/useful-life data and formulas in registration/detail/report.
2. Record approved calculation/date/rounding/disposal/correction rules as an acceptance specification.
3. Decide whether requirement is informational schedule only or posted depreciation ledger. If posting is required, design immutable period events, idempotency, permissions, audit, transactions, backdating/close semantics and migrations before implementation.
4. Add unit tests against approved golden calculations and integration tests for posting, reversal/correction, disposal and concurrent/retry behavior.
5. Reconcile displayed report totals to persisted values; report open policy conditions rather than silently recomputing financial facts.

## Phase 7 — REST API and Flutter Android field client (scope-gated; largest phase)

**Depends on:** Phase 0 item 7 and completed shared contracts. This is a distinct product/platform project, not a small web patch.

**Implementation sequence:**
1. Establish API versioning, authentication/token lifecycle, device revocation, per-operation authorization, request/response schema, date/error contracts and integration tests before exposing business actions.
2. Use the same server-side use cases as web; do not duplicate authoritative business logic in Flutter. Identify which current use cases need API input/output adapters.
3. Start with a restricted read/search/detail and QR scan flow; then choose registration/custody/maintenance/approvals only after offline/sync ownership is defined.
4. Flutter layers: secure token storage; role-aware navigation; Amharic/English and Ethiopian calendar parity; accessible approved UI; scan permissions; offline draft queue; conflict/retry/idempotency; clear pending-vs-confirmed states.
5. Test API authorization, invalid/stale tokens, object access, retries and idempotency, local draft lifecycle, app restart, no-connectivity errors, multi-device notification/read state, date golden tests and device scanning.
6. Store app as same repo or separate repo only after ownership/deployment decision. Do not invent Flutter source tree in the current PHP app without agreement.

## Phase 8 — Design/accessibility and end-to-end release acceptance

**Depends on:** relevant phases complete and approved designs available.

1. Compare the current web implementation and each changed screen against approved A-01–A-22 screenshots/specs; log exact deviations and review with design owner. Obtain designs for A-23/A-24 if those report screens are required.
2. Visual test EN/AM, narrow/wide viewport, form validation/success/error/empty/permission states, long Amharic strings, tables, print/PDF output.
3. Accessibility test keyboard-only, focus order/visibility, semantics/labels, contrast, zoom and screen reader on actual supported browsers.
4. Run full lint/unit/MariaDB integration/migration/browser flows plus mobile/API suites where applicable; run dependency audit and target PHP/MariaDB/cPanel proof.
5. Acceptance matrix maps each PRD criterion to test/output evidence, unresolved owner decision, and release status; do not label full completion if any critical gate remains unverified.

## Execution order and stop conditions

1. **Now:** Phase 1 (description capture), because it is independently specified and schema-compatible.
2. Phase 0 decisions can be gathered in parallel; no Phase 2–7 policy-dependent behavior before required decisions are recorded.
3. Phase 2 → Phase 3 → Phase 4 after their respective decisions; phases should remain separate PRs/patches or separately reviewable commits, not one broad patch.
4. Phase 5 only after Finance-reference ownership is explicit; Phase 6 only after depreciation policy is explicit.
5. Phase 7 only after mobile/API scope and operation policy are explicitly confirmed.
6. Phase 8 is the final cross-system verification and sign-off.

**Rollback/stop rules:** stop on undocumented schema assumptions, decision conflicts, dependency/license blockers, failed security/permission analysis, or CI regressions. Do not silently substitute a different format, API, mobile behavior, depreciation convention, label stock or Finance ownership. Each completed phase receives a protocol-style final report with files, tests, regression checks, risks and status.
