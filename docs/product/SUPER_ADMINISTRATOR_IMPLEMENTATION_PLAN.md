# Super Administrator UI Redesign & Implementation Plan

**Status:** Proposed delivery plan; no Super Administrator UI redesign or platform capability implementation is claimed by this document.
**Requirements baseline:** [`SUPER_ADMINISTRATOR_CAPABILITIES.md`](SUPER_ADMINISTRATOR_CAPABILITIES.md).
**Branch:** `arena/9f46f759-qidus-asset-and-finance` (active at planning time).

## 1. Objective and outcome

Deliver a coherent, responsive web administration console and a narrowly scoped Flutter companion for the full Super Administrator capability set SA-01–SA-32. The console is a technical control plane, never a Finance & Asset Management workspace. Each implemented screen must be backed by a verified capability, server-side permission, safe data contract, audit rule and tests.

The 14 supplied images are design references for the first portions of the console, especially the overview through webhooks. They are not production data, complete requirements for every screen, or evidence of runtime functionality. Use their layout and visual direction as a starting point; replace illustrative values with empty/loading/error/real safe technical states. Obtain approved design coverage for SA-15–SA-32 and responsive/mobile flows before treating visual work as final.

## 2. Repository reconnaissance (verified baseline)

- The repository is a PHP modular-monolith foundation with Composer, Slim entry point, identity/account-management services, login, installer and user-management pages. Finance, Asset, Inventory and Procurement presentation folders are currently placeholders; their existence does not prove those modules are implemented.
- The existing `resources/views/platform/users.php` is a working identity-administration interface, not the proposed full SA console. It currently exposes account creation, role assignment, password reset and activate/deactivate controls. The newer owner-directed boundary says the Organization Administrator owns routine staff account/organizational role lifecycle; SA intervention is limited to compromised-account containment and access recovery without viewing business activity. Rework this screen and its use cases accordingly before enabling broader SA account actions.
- Existing identity notes and source PRD material contain older MFA-deferred guidance. Mandatory MFA for every SA in the capability document is the controlling owner direction. Existing identity implementation and automated tests must be inspected and changed before claiming compliance.
- Existing global navigation in the user-management template includes business-facing labels (including Finance, Assets & Inventory, Approvals and Reports). The redesigned SA shell must remove those entries entirely; hiding them cosmetically is insufficient if routes remain accessible.
- Current PHP/MariaDB runtime test execution is not assumed. Establish actual CI and supported-runtime evidence before release claims.

## 3. Design principles and console information architecture

### Visual and interaction principles

1. Preserve the reference's restrained technical-console character: persistent navigation, clear page title/context, concise status summaries, dense but readable data tables, strong severity/status cues and responsive layouts.
2. Use an explicit **Technical administration** identity and scope notice. Never use business KPIs, financial totals, asset valuation, department activity, or user business-activity widgets as sample or live dashboard content.
3. Label sample/demo content visibly and use non-sensitive synthetic data. Production dashboard data must come from approved technical-only read models.
4. Provide loading, empty, partial failure, permission denied, stale data and degraded-service states. Avoid false “healthy” defaults when a check has not run.
5. Use confirmation and re-authentication flows for privileged/destructive actions. Make target, consequences, environment and recovery path explicit. Respect keyboard navigation, contrast and screen-reader semantics.
6. Follow project localization direction for Amharic and English, with Ethiopian-calendar presentation where dates are shown; timestamps remain clear technical instants. Do not embed screenshot dates or values as defaults.
7. Reuse shared components and tokens rather than building 32 unrelated screens. Keep the control plane visually and technically separate from business-module navigation.

### Proposed web shell

- Overview
- System Management
- Identity & Access
- Integrations
- System Operations
- Backup & Updates
- Security
- Support
- My Account

This is a navigation taxonomy, not a promise that every destination is ready at initial rollout. Unimplemented destinations should not appear as active controls. Full groups and screens are specified in the capability definition.

## 4. Delivery sequence and work packages

### Phase 0 — Requirements, inventory and decision lock

**Work**
- Review SA-01–SA-32 against routes, templates, services, schema, policies, logs, API and tests; label each Verified / Inference / Unknown.
- Inventory the supplied designs. Map each image to screen IDs; record gaps for SA-15–SA-32 and responsive/mobile variants.
- Resolve account lifecycle ownership, privileged provisioning/recovery, MFA mechanism/recovery, session timeouts, audit retention/integrity, secrets storage, technical log policy, backup encryption/key recovery, restore safeguards and update/migration rollback.
- Confirm supported PHP/MariaDB/hosting profile, dependencies and security controls in CI.

**Exit gate**: owner-approved policy decisions; capability-to-screen traceability; data classification/redaction rules; no ambiguous SA-vs-Organization Administrator authority.

### Phase 1 — Security boundary and identity remediation (must precede broad UI)

**Work**
- Review the current account-management routes and handlers end-to-end; preserve only justified technical security responses for SA and move routine staff/role lifecycle to Organization Administrator workflows.
- Implement mandatory SA MFA, enrollment gate, recovery and re-authentication step-up according to approved factor/recovery decisions.
- Implement protected one-time bootstrap, protected additional-SA provisioning/recovery, no shared identities and last-active-SA safeguards.
- Tighten default-deny authorization so SA has no business grants. Add explicit deny policies and tests across web/API/search/export/download/background-job entry points.
- Add session expiry/revocation and complete privileged-action audit without secrets or business payloads.

**Exit gate**: security test suite proves MFA enforcement, protected provisioning/recovery, least privilege, session invalidation, audit coverage and business-data denial. No UI may be used to imply these controls before enforcement exists.

### Phase 2 — Design system and responsive administration shell

**Work**
- Define page grid, typography, spacing/color/status tokens, icon usage, table/filter/pagination patterns, cards, banners, dialogs, forms, toast/inline errors and accessible focus states.
- Replace the mixed business/system navigation in the platform template with the approved SA-only shell and top context strip.
- Build shared responsive navigation (desktop sidebar, tablet collapse, mobile navigation appropriate for limited monitoring), breadcrumbs, account/security menu, global technical search only if data sources and redaction are approved.
- Add a persistent scope indicator and security state/MFA status. Do not show business shortcuts.

**Exit gate**: responsive shell prototypes reviewed at desktop/tablet/mobile widths; accessibility and localization review; no business labels/actions; assets compile and CSP remains satisfied.

### Phase 3 — Overview and read-only technical monitoring (first UI slice)

**Work**
- Implement System Overview using only safe aggregates: platform/service health, account/security posture, API/integration availability, jobs/tasks, storage, backup recency and recent technical/security events.
- Implement SA-01 System Information, SA-03 System Health and initial SA-26 Security Dashboard/read-only alert drill-down.
- Use typed, bounded read models; no ad hoc queries from templates. Define freshness timestamps, unavailable states and alert severity semantics.
- Add tests asserting prohibited business fields/metrics are absent from DTOs, rendered HTML and endpoints.

**Exit gate**: all dashboard values have an approved source and data classification; fixtures are clearly synthetic; empty/error/stale states reviewed; automated negative leakage tests pass.

### Phase 4 — Identity, sessions and security operations

**Work**
- Implement the revised SA-05–10 and SA-27–29 flows: minimal safe account-security metadata, account compromise containment, own/authorized session revocation, technical policy catalogue and security history.
- Design separate Organization Administrator workflows for routine staff accounts and business role assignment; role names are not grants. No sensitive business access in SA account detail.
- Add confirmation, re-authentication, reason capture where appropriate, atomic audit and notification for privileged actions.

**Exit gate**: positive/negative authorization matrix, account lockout/self-lockout tests, last-SA protections and proof the account UI cannot pivot into business activity.

### Phase 5 — Integrations and technical operations

**Work**
- Implement SA-11–21 and SA-30: safe integration health/configuration, scoped client credentials, redacted webhook metadata, bounded jobs/schedules, privacy-safe technical logs/diagnostics, database metadata and opaque storage metrics.
- Create allowlisted diagnostic collection and structured-log redaction at source. Forbid raw request/response bodies and record contents. Never provide unrestricted SQL or file browsing.
- Establish operational retention, access logging, rate limits, safe retry, idempotency and health-check timeouts.

**Exit gate**: seeded canary secrets/business-content tests prove redaction across logs, errors, jobs, webhook views, diagnostic packages and reports; integration tests verify least-privilege credentials and retries.

### Phase 6 — Backup, recovery, updates and migrations (high-risk web-only)

**Work**
- Implement SA-22–25 as separate protected workflows: backup configuration/status, staged restore, signed/integrity-checked application update and controlled schema migration.
- Define encryption/key ownership and recovery, off-account storage where available, retention, RPO/RTO, locking, preflight, concurrency behavior, rollback/forward-recovery and operator notifications.
- Restore only to an explicit validated target; protect artifacts and staging; never offer content preview or record-level access. Require re-authentication and audited confirmation.
- Keep full backups/restores, upgrades, sensitive configuration and migrations out of Flutter.

**Exit gate**: rehearsed clean-environment restore and upgrade/migration recovery on supported hosting; backup confidentiality verified; interruption/failure handling and audit evidence reviewed.

### Phase 7 — Flutter limited technical companion

**Work**
- Implement only approved safe monitoring, health/security alerts, account-security state, safe job/error summaries and session revocation.
- Use server-side authorization parity, secure platform storage, short-lived/revocable credentials and offline-safe behavior that does not cache business data.
- Do not implement backup/restore, updates, sensitive configuration, migrations, Finance/Asset access or business data views.

**Exit gate**: API security tests and device review confirm only approved capabilities; no business data in local storage, notifications, crash reports or diagnostics.

### Phase 8 — Release assurance and operational handover

- Complete SA-01–SA-32 traceability and residual Unknown list.
- Run PHP unit/integration/feature tests on supported PHP + MariaDB; run browser/responsive/accessibility checks and Flutter tests where applicable.
- Run authorization fuzz/negative tests, redaction canaries, session/MFA recovery tests, audit integrity verification, backup/restore drill, update/migration rehearsal and dependency/security checks.
- Document operations, failure modes, lockout/recovery, key custody, monitoring, retention and support escalation. No production-ready claim until target-host validation and owner sign-off.

## 5. Cross-cutting implementation contracts

| Contract | Required before corresponding UI ships |
|---|---|
| Authorization | Default deny; server-side control on every route, API, object, export, search, file handler and job. SA business access explicitly denied. |
| Data model | Screen-specific allowlisted DTOs; no ORM entities or raw rows passed into templates; aggregates must be classified and reviewed. |
| Audit | Actor/action/target/result/time/source/correlation; safe before/after; no secret or business payload; protected, append-only behavior and retention defined. |
| Logging | Structured technical events, allowlist fields, redaction at source, no raw bodies, business attachments or sensitive query values. |
| Secrets | Encrypted/protected at rest, masked/write-only in UI, one-time reveal only where justified, rotation/revocation and access audit. |
| Error handling | Safe user message + opaque reference; no SQL, stack trace, payload, secret or business data rendered to SA. |
| UI data states | Loading, empty, stale, partial outage, failure, denied and success states; never synthesize production-like values as fallback. |
| API parity | Same policy and use cases across web/mobile; mobile cannot expand authority. |

## 6. Definition of done per screen/capability

A screen is complete only when all apply:

1. Requirement IDs and approved reference/design are linked; uncovered design decisions are recorded.
2. Technical-only data contract and field-level classification are reviewed; prohibited business content has no code path into the view.
3. Server authorization and sensitive-action re-authentication are tested independently of UI visibility.
4. Success, empty, loading, stale, validation, denied and service-failure states are implemented accessibly and responsively.
5. Mutations are validated, CSRF-protected, replay-safe as needed, attributable and audited; secrets never enter telemetry.
6. Automated unit/integration/browser/API negative tests pass on supported runtime; no feature is marked complete solely from a screenshot.
7. Localization, keyboard/screen-reader behavior and appropriate Ethiopian date/UTC timestamp handling are reviewed.

## 7. Risks, dependencies and sequencing constraints

- **Account authority mismatch:** current account UI and identity notes give SA broad lifecycle controls; latest capability definition narrows them. Reconcile before UI reuse or expanding routes.
- **MFA gap:** older analysis says MFA is absent/out of scope. Mandatory MFA requires authentication changes, account recovery and tests before the SA console becomes an operational surface.
- **Data leakage:** logs, support bundles, job arguments, webhook delivery views and file metadata are high-risk joins around otherwise safe dashboards. Redaction must be designed at source and tested with canaries.
- **Backup trust boundary:** restore controls have system-level access to the entire database/files. Isolation depends on constrained workflows, infrastructure/key controls and audit—not hiding a button.
- **Design incompleteness:** supplied screens cover only 14 of 32 capability areas and may show sample identities/values. Complete responsive and remaining-screen design before claiming a full approved visual specification.
- **Hosting constraints:** cron limits, storage, encryption/key recovery and update execution vary across shared hosts. Validate target environment before selecting mechanisms.
- **No overclaiming:** existing placeholder module directories and screen references do not establish implemented runtime features.

## 8. Initial backlog and recommended first increment

1. Reconcile MFA and account-responsibility decisions in identity documentation and create an owner decision record for factor/recovery, timeout and SA provisioning.
2. Trace current `/admin/users` route, middleware, service, schema and tests; define its safe reduced SA scope and the distinct Organization Administrator workflow.
3. Produce design-system tokens and a clickable/implemented SA-only shell using the overview reference; remove business navigation from the SA surface.
4. Define dashboard technical read-model contract and test fixture with deliberately synthetic, non-business data; add leakage-negative tests before connecting real metrics.
5. Implement the read-only Overview + System Information/Health vertical slice, with safe service status, empty/degraded states and access audit.
6. Proceed to MFA/session/security workflows, then integrations/operations, and only after operational controls are proven, backup/update/migration workflows.

**Recommended first release boundary:** secure SA sign-in/MFA, protected account containment, sessions/security overview and read-only technical dashboard. Defer restore, migration, update execution and broad secret-changing configuration until recovery and operational proofs pass.
