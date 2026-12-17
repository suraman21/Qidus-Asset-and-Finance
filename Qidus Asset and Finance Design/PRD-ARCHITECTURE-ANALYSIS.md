# Qidus PRD and Architecture Baseline — Deep Analysis

**Sources reviewed:** `qidus_finance_asset_management_prd_v1.pdf` (v1.0, 17 Dec 2026), `finance_asset_platform_architecture_baseline.pdf` (v0.1, 16 Dec 2026), repository inventory, and `AUDIT.md` for the design-screen catalogue. This analysis interprets the source documents; it does not assert that any proposed feature is implemented.

## 1. Executive assessment

The documents establish a coherent product direction: standalone-first, one organization per installation, PHP/MariaDB modular monolith, responsive PHP-rendered web UI plus Flutter Android, optional SSMS integration over APIs, shared platform services, Ethiopian-calendar-first user experience, and cPanel/shared-hosting deployment. The strongest architectural theme is separation of business capabilities from replaceable technical adapters; the strongest product theme is preserving transaction history and preventing unauthorized or duplicate effects.

**Readiness judgment:** suitable as a product/architecture baseline, not yet an implementation contract. The PRD itself says in-scope features are not implementation-ready until workflows, permissions, data fields, UI states, tests and open decisions are completed. The architecture explicitly makes package choices candidates pending lock resolution and hosting proof. Many core business policies are intentionally open. Proceeding directly to broad module implementation would convert unresolved policy into accidental product behavior.

**Repository fact:** this checkout contains design images and their audit, not an application codebase (no PHP/Flutter app, dependency manifests, migrations, schema, tests, API spec or deployment implementation were present at review). Therefore product and architecture statements below are requirements/decisions in documents, not verified runtime behavior.

## 2. Scope and product boundary

### Explicit baseline
- Finance: general income, expenses and actual payments, cash/bank accounts, transfers, budgets and management reports. It is basic financial management, **not** double-entry accounting or formal financial statements.
- Assets: register, custody/assignment, movement, maintenance and disposal.
- Inventory: catalogue, receipt, issue, return, adjustments and physical stocktaking; consumable and individually tracked reusable goods are both contemplated.
- Procurement: purchase requests, approvals, ordering/receiving, partial deliveries and links to Finance/Assets/Inventory.
- Shared platform: identity/access, approvals/workflow, files/documents, audit/activity, notifications, search, reporting/export, numbering, calendar, integrations and operational services.
- Standalone operation is mandatory; SSMS and other systems are optional API integrations. Qidus owns finance, asset, procurement, inventory, approval and audit records.
- Student-fee collection and allocation, full accounting, mandatory SaaS multi-tenancy, direct SSMS database coupling, bank connectivity without an approved provider, and VPS-only infrastructure are out of scope.

### Boundary risks to keep visible
1. “One organization per installation” coexists with a data model that should avoid blocking future tenancy. Decide whether `organization_id` is present on business rows now, and how it is enforced, without accidentally implying SaaS support.
2. Procurement includes “purchasing” and purchase orders are an open decision. The actual minimum procurement lifecycle must be defined before its data model and screens are treated as final.
3. “Payment” is a disbursement against an approved expense; purchase receiving and finance payment link together. Define whether procurement creates an expense request, purchase commitment, payable, or another object. Avoid two competing representations of the same obligation.
4. Asset acquisition cost and inventory unit cost are captured, but depreciation, capitalization thresholds, stock costing and valuation are not settled. Do not infer accounting valuation from those fields.
5. “Maintenance repair expenditure linked to Finance” requires an ownership contract: maintenance owns the work order; Finance owns the expense/payment; links and lifecycle must be explicit.

## 3. Architecture reading and implications

### Intended dependency flow
Clients (web and Android) → Slim routes/controllers/middleware → shared application use cases → domain rules/policies → repository/infrastructure adapters → MariaDB and private storage/external APIs. Web and API must use the same use cases. Domain must not depend on HTTP/UI/SQL/packages. Modules must not mutate other modules’ tables directly. Third-party libraries should sit behind platform-owned interfaces where practical.

### Important architecture consequences
- A modular monolith is appropriate to the hosting constraint, but boundaries need enforcement in code and tests; namespace folders alone do not prevent cross-module SQL coupling.
- Define module contracts and transaction ownership before cross-module workflows. For example, “receive purchase into inventory and create/link fixed assets” must be atomic where possible, or have explicit recoverable states if it cannot be one transaction.
- Keep authoritative balances/stock derivable from immutable or controlled movement records. If cached balance columns exist for performance, make them transactionally consistent and rebuildable; never allow direct edits to become an alternate source of truth.
- Separate technical audit/security logs, business audit trail, and user-facing activity timeline (the documents explicitly require this distinction).
- Keep API representation stable and documented; date-only Ethiopian business dates are not UTC timestamps. Technical instants are UTC. This distinction must apply to persistence, JSON, filtering, exports and synchronization.
- Shared hosting means hard limits are product constraints: Cron frequency/runtime, memory, file quota, PHP web-vs-CLI extension differences, outbound HTTPS, and the absence of shell/daemon services need explicit graceful behavior.

### Proposed stack status
The architecture/PRD list candidates including Slim 4, PHP-DI, Phinx, PDO, Casbin, Laminas Authentication, Symfony Workflow/Validator/Cache/Messenger, Monolog, Flysystem, Dompdf, PhpSpreadsheet, TNTSearch, Brick Money/Math, Kenat PHP/Dart and Flutter packages. These are **not all verified production selections**. The PDFs explicitly require package compatibility, license, advisory, target-host and interoperability checks. In particular:
- Authentication lifecycle is product-owned; verify username-only adapter/session integration and reset process.
- Casbin model/adapter and enforcement across routes, exports, downloads, background jobs and object scope need a proof.
- Messenger is conditional on database transport, bounded Cron execution and host limits.
- TNTSearch SQLite needs `pdo_sqlite` on both web and CLI; MySQL fallback needs a real performance/relevance test. Amharic tokenizer/normalizer must be verified against SSMS source rather than assumed.
- Kenat PHP/Dart parity, date-only representation, Pagume/leap-year boundaries and timezone behavior need shared golden tests.
- Dompdf’s Ethiopic shaping/font embedding and multi-page output must be proven with real documents.
- PhpSpreadsheet may be memory-intensive; define bounded imports/exports and safe invalid-row reporting.
- QR/barcode payloads must contain opaque identifiers, not confidential data. Review Picqer LGPL obligations before distribution.
- Flutter offline local database encryption/retention and device revocation semantics are unresolved.

## 4. Core invariants and risks by domain

### Finance
1. Confirmed income changes exactly one receiving account and creates exactly one receipt; pending income does not change balance. Reversal preserves original record and adds an auditable compensating effect.
2. An approved expense is not a payment and cannot reduce an account balance. Partial payment totals cannot exceed authorized payable amount. Each actual payment changes one account and gets a unique voucher.
3. Transfers debit and credit equal amounts, are neither income nor expense, and must be atomic/idempotent.
4. Bank reconciliation observes differences; it does not silently mutate transactions or force equality. Reconciliation corrections are separate approved records.
5. Budget availability = allocation − paid expense − approved unpaid commitments. The precise commitment release rules (rejection, cancellation, revision, partial payment, period close) need specification.
6. Opening balances, account closure, negative balances/overdrafts, currencies and rounding are high-impact policies still open or underspecified.
7. No formal balance sheet/trial balance/income statement naming; reports must be clear that these are management views, not full accounting statements.

### Assets
- Asset identity, current location/custodian and historical movement are different concerns. Store movement/assignment history; update current state through controlled transitions.
- Define individual-vs-quantity asset tracking, asset code format, QR payload, duplicate serial behavior, acquisition date/cost rules, custody acknowledgment, approval thresholds and disposal effects (including proceeds, if any).
- Maintenance state list is proposed and needs approval; linking actual repair cost to Finance must not duplicate the expense.
- The current design audit identifies A-23/A-24 asset reports as remaining design slots; this is a design catalogue gap, not proof requirements are absent (PRD specifies an asset record report and general reporting).

### Inventory
- Use movement ledger plus concurrency-safe availability checks; do not edit quantity directly. A check followed by an unconstrained insert is unsafe under concurrent issue requests.
- Distinguish on-hand, available, reserved and issued quantities and define what counts as available for reusable tracked items.
- Unit conversions must be explicit and dimension-safe. Define quantity scale, rounding and conversion versioning so historical movements retain meaning after configuration changes.
- Define costing/valuation, lot/batch/expiry tracking, returns to original issue, damaged/lost return disposition, reservation behavior, adjustment approvals and stocktake posting semantics.
- Count snapshots need a clear “as-of” boundary and concurrency policy; movement during a count must not create ambiguous variance.

### Procurement / cross-module workflow
- Define lifecycle states and transitions from request → approvals → order/commitment → partial receiving → discrepancy resolution → asset/stock creation → payment/closure/cancellation.
- Partial deliveries, damaged/missing goods, supplier changes, price/quantity variance and split receiving need explicit actions and audit history.
- Avoid duplicate entry by preserving source links and idempotency identifiers between purchase request, receiving, inventory movements/assets and Finance payments.
- Clarify whether purchase orders are in v1, whether quotes are mandatory, and how a request’s estimated amount becomes an approved payable amount.

## 5. Identity, authorization, workflow and audit

### Roles are labels, not grants
The 14 listed roles are a starting vocabulary. The PRD correctly says role names alone do not grant access and calls for a detailed permission matrix. Need define role combinations, scopes (organization/department/record/amount), delegation, approval levels, self-approval and maker-checker rules. Organization Administrator and Super Administrator explicitly do not automatically get business permissions; enforce this in backend policy and tests, not just navigation.

### Auth/session gaps to resolve
Username policy/case normalization, password reset without required email, lockout/rate-limit thresholds, session expiry/rotation, CSRF/session fixation controls, API token expiry/refresh rotation/reuse detection, device identity, privileged-account enforcement, and emergency access lifecycle. **Owner decision (17 Dec 2026): MFA is not used at launch or generally; treat MFA as out of scope unless the owner explicitly revises this decision.** No ambiguous “admin bypass” should be created for support.

### Workflow contract
Symfony Workflow (candidate) handles state transitions, but it does not alone define approval routing/business policy. The platform approval service needs explicit approver resolution, sequential/parallel semantics, amount thresholds, delegation, quorum, returns vs rejection, cancellation, resubmission, immutable decisions and notification failure handling. A transition should authorize actor, state, scope and version atomically.

### Audit integrity
Specify event schema, retention, access, redaction, clock source, correlation IDs, before/after capture, and integrity verification. Hash chaining/tamper evidence requires key management and rotation/recovery strategy; a hash field without protected keys/verification is not a complete control. Ensure audit write failure behavior for critical money/stock operations (usually transactionally coupled or fail-closed).

## 6. Mobile, offline, API and integration

- Offline is draft-first; confirmed financial operations and stock movements remain server-authoritative. Define exactly which reference/read data may be cached, expiration, encryption, logout wipe, backup behavior, per-record conflict rules and retention.
- Idempotency needs a server contract: key scope, payload hash, retention window, response replay, concurrent duplicate handling and behavior when a key is reused with a different payload. Apply to mobile retries, payments, movements, transfers and webhook deliveries.
- API needs a consistent envelope/error model, pagination/sorting/filter grammar, validation shape, authorization semantics, versioning/deprecation, rate limits, upload controls, request-size limits, correlation IDs and OpenAPI completeness.
- SSMS synchronization requires per-field system-of-record, external-ID uniqueness, mapping lifecycle, conflict resolution, retry/backoff, replay protection, stale/deleted source behavior, observability and privacy rules. Integration must remain optional and must never overwrite Qidus-owned financial/asset records.
- Connectivity state is only a hint; every operation must handle timeout, duplicate response, partial upload and expired credentials.

## 7. Ethiopian calendar, language, money and documents

### Dates and localization
The UI is Ethiopian-calendar-only. Establish a canonical date-only storage/API representation (the documents give alternatives/examples rather than a final contract), UTC for instants, and explicit conversion rules. Build a shared test corpus covering every month boundary, Pagume lengths, leap years, range endpoints, sorting, DST/timezone assumptions, invalid dates, import/export and PHP/Dart parity. Amharic/English coverage includes validation, notifications, PDFs, accessibility labels, pluralization and search, not only menus.

### Money and precision
ETB default; Brick Money/Math candidates; MariaDB DECIMAL. Still decide supported currencies (OD-24), precision/scale, rounding mode per operation, whether amounts are strictly positive, treatment of zero/negative adjustments, exchange-rate policy if multi-currency is later allowed, and rendering of amount-in-words in Amharic/English. Never pass money through binary float.

### Documents and exports
Private storage and authorization on every preview/download are foundational. Specify maximum size, MIME/signature allowlist, active-content rejection, image re-encoding, filename generation, versioning, retention, ownership links, deletion/retention policy and upload scanning strategy. PDF and XLSX exports must be permission-scoped and logged; CSV formula injection needs mitigation. Reports should identify filters/time and preserve output reproducibility. Test fonts, shaping, numerals, line wrapping and page breaks with actual Ethiopic content.

## 8. UI/design traceability

**Repository fact:** 57 screens were inventoried and audited, now consolidated under `Qidus Asset and Finance Design/`. The audit records Finance F-01…F-31, System S-01…S-04, Assets A-01…A-08, Inventory A-09…A-17, Procurement A-18…A-20 and Locations A-21…A-22; it lists A-23/A-24 asset reports as planned. The images are visual evidence, not executable feature proof.

The PRD enumerates additional destinations not fully evidenced by those screens (e.g. login/password reset, user/role management, organization setup, maintenance, disposal, returns/stocktake, receiving, mobile catalogue, sync and device sessions). For each planned feature, map: requirement ID → web/mobile screen → fields/states/actions → permission → API use case → persistence → acceptance test. Mark absent design coverage as UNKNOWN/needs design, not as an implementation assumption. The audit’s reconciliation anchors are useful fixture targets (income 125,000; expenses 78,000; cash 850,000; inventory 153,170.00 across 31 items; asset NBV 1,620,000 across 97 assets; approval queue 8 items totaling 140,190.00), but their arithmetic/business definitions should be verified before treating them as canonical system seed data.

## 9. Open decisions prioritized by implementation dependency

### Gate 0 — before technical foundation/dependency lock
- OD-01 final brand/name; OD-02 target cPanel/PHP/MariaDB; OD-03 extensions and web/CLI parity; OD-04 package versions/license/advisories.
- Hosting plan facts: Cron frequency/timeout, memory/upload limits, disk/private path, outbound HTTPS, backup destination, database limits and supported TLS.
- Decide production support policy and minimum PHP runtime; run the environment checker on the actual target.

### Gate 1 — before identity/platform screens and API authorization
- OD-05 auth adapter/reset; OD-07 role/permission matrix; OD-08 approval semantics; OD-22 organization-admin user visibility. MFA is explicitly out of scope per owner decision.
- Specify session/token lifecycle, privilege boundaries, maker-checker and audit invariants.

### Gate 2 — before Finance implementation
- OD-09 income approval/reversal; OD-10 expense categories/payee/direct expense/evidence; OD-11 financial periods; OD-12 opening balance evidence; OD-24 currency support.
- Also define negative-balance policy, budget commitments/release, reconciliation completion/correction, payment allocation and account closure.

### Gate 3 — before asset/inventory/procurement implementation
- OD-13 asset coding/QR/tracking; OD-14 costing/valuation; OD-15 procurement lifecycle/PO scope.
- Also define maintenance/disposal accounting links, units/precision, stocktake concurrency, reservations, lot/expiry and partial receiving exceptions.

### Gate 4 — before calendar/search/mobile/operations release
- OD-16 PHP/Dart calendar parity; OD-17 Amharic TNTSearch behavior/extension; OD-18 offline operations/data protection; OD-19 FCM behavior; OD-20 backup policy/restore; OD-21 approved design source; OD-23 migration/import scope.
- Establish test fixtures, migration rehearsal and recovery objectives (RPO/RTO) before release.

## 10. Contradictions, ambiguities and underspecified requirements

1. **MFA (resolved by owner):** although the PRD recommends MFA for privileged accounts and the architecture defers it, the owner has decided MFA is not used at launch or generally. Do not implement or plan an MFA flow unless this decision is explicitly changed.
2. **Target PHP:** PRD says 8.3 or later subject to validation; architecture text prefers 8.5 and requires supported branch at launch. Clarify minimum supported runtime vs preferred build/test runtime. Version dates in the PDF must be rechecked at release, not copied as evergreen truth.
3. **Date persistence/API:** architecture says explicit Ethiopian Y/M/D (or equivalent); PRD demands canonical strategy but leaves it open. Choose one schema and wire contract; avoid mixed Gregorian ISO business dates and Ethiopian display dates.
4. **Workflow engine vs approval service:** boundaries are described but contract and ownership of state guards, approval decisions and transition transaction are not specified.
5. **Audit append-only vs corrections:** “append-only” application behavior needs DB permission/operational protections and explicit correction events; administrators with DB access remain a threat model issue.
6. **Super Administrator account administration:** allowed to administer users/roles technically while forbidden from business screens/APIs. The mapping between global technical accounts and organization-scoped business identities must be specified.
7. **Current balance vs activity ledger:** the screen audit supplies total balances, while architecture requires controlled transactions and concurrency protection; exact source-of-truth and reconciliation method are unstated.
8. **“Cash and bank balances for all active accounts” vs scoped permissions:** dashboard aggregation must avoid leakage of accounts/users outside a manager’s authorized scope.
9. **Asset NBV/depreciation:** audit speaks of NBV and planned depreciation schedule reports; PRD does not define depreciation method/useful life/residual value. Do not implement “NBV” as a financial fact without an approved depreciation policy.
10. **Shared hosting and backups:** off-account encrypted backups are required, yet remote provider, secrets/key recovery, and no-SSH backup methods are unresolved. This is a release blocker, not a later enhancement.
11. **“No SSH for routine installation/maintenance” vs migration tooling:** Phinx is selected, but protected web migration/upgrade execution, rollback, locking and failure recovery need a defined operator process.
12. **“Amharic search matches SSMS behavior” vs optional SSMS:** the product must still work standalone. Search implementation and test fixtures must be portable and legally cleared.

## 11. Recommended staged validation plan (not implementation performed)

1. **Requirements lock:** approve design source and screen coverage matrix; close policy decisions in dependency order; define glossary/state diagrams and invariants.
2. **Host/environment proof:** capture target host profile; test PHP web and CLI separately, MariaDB, PDO, GD, ZIP/XML, SQLite, writable private storage, Cron and outbound HTTPS.
3. **Dependency spike:** resolve all candidates together in isolated proof-of-concept; produce dependency/license/advisory register; keep conditional packages out until justified.
4. **Critical technical spikes:** Amharic tokenizer/index parity; PHP/Dart calendar corpus; Ethiopic PDF sample; XLSX memory/invalid rows; transaction/concurrency tests; backup/restore without shell assumptions.
5. **Platform contracts:** define auth/session/token; permissions; audit; document storage; workflow/approval; idempotency; numbering; calendar; search; report/export; job interfaces.
6. **Foundation exit:** install/upgrade smoke test, health diagnostics, migrations, structured logs, error handling, public/private boundary and automated test harness.
7. **Vertical slices:** implement one complete workflow at a time, beginning with a cross-cutting simple slice and then income confirmation/reversal, expense-to-partial-payment, stock receive/issue, and procurement receiving. Each slice includes web/API parity, permissions, audit, idempotency and reports.
8. **Release assurance:** security matrix across UI/API/search/export/download/background jobs, concurrency tests, offline conflict tests, backup restore drill, upgrade rehearsal and visual fidelity review.

## 12. Evidence classification and final conclusion

- **FACT — source verified:** the two PDFs define the baseline, candidate dependencies, explicit open decisions and acceptance criteria; the repository has 57 PNG design screens plus `AUDIT.md` and no application implementation files at review; image relocation places all 57 PNGs in the design folder.
- **INFERENCE — requires owner/engineering validation:** the listed ambiguities are likely to affect schema, APIs or workflow implementation, but the final intended policy cannot be determined from the PDFs/screens alone.
- **UNKNOWN — not verified from source:** actual hosting capabilities, package compatibility, SSMS tokenizer source/license, final web/mobile design specifications, approved roles/limits, depreciation/costing rules, complete API/schema, data migration needs and operational recovery objectives.

**Conclusion:** the PRD and architecture reinforce each other and provide a strong north star. Their central constraints are mutually compatible, but the implementation surface is large and several decisions are genuine blockers. The safe next deliverable should be a requirements/design traceability matrix plus an owner decision register and hosting/dependency proof-of-concept—not immediate broad feature coding.
