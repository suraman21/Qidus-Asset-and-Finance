# Qidus Super Administrator — Capability Definition

**Status:** Owner-directed product capability baseline; not proof of implemented behavior.
**Scope:** Web administration, constrained Flutter companion, identity/security boundary, platform operations.
**Related sources:** [Qidus PRD v1](reference/qidus_finance_asset_management_prd_v1.pdf), [Architecture baseline](../architecture/reference/finance_asset_platform_architecture_baseline.pdf), [Identity & authorization analysis](../architecture/IDENTITY_AUTHORIZATION_REFERENCE_ANALYSIS.md), and the 14 illustrative screen references supplied with this request.

> **Evidence rule:** This document defines desired capabilities. It does not claim that routes, policies, screens, jobs, backups, integrations or security controls exist in the current application. Verify each against source, migrations, configuration and tests before describing it as implemented. Screen values and activity are illustrative only, never production facts.

## 1. Purpose and authority

The Super Administrator (SA) is the technical custodian of a Qidus installation. Its purpose is to keep the software available, secure, configured, recoverable and supportable. It administers technical identity and platform policy; it does **not** run the organization.

The SA is strictly separate from Finance, Asset Management, Inventory, Procurement, approvals, business reporting and organization operations. An SA account must not gain business access by implication, role inheritance, convenience dashboard aggregation, support tooling, API access or emergency shortcuts. Technical authority is not organizational authority.

### Responsibility split

| Concern | Super Administrator | Organization Administrator |
|---|---|---|
| Installation, upgrades, technical configuration, platform security and service health | Owns | No technical control unless separately authorized as a platform operator |
| Provision another SA | Protected recovery/privileged provisioning only; never ordinary role assignment | No |
| Staff accounts, organizational roles, departments and business permissions | No routine administration; may disable a compromised account or reset access without inspecting business activity | Owns, subject to separately granted business permissions |
| Finance/Asset/Inventory/Procurement records, approvals and reports | Prohibited | Only with explicit separate business permissions; no automatic grant |
| Identity incidents | May contain access risk (disable/revoke/reset), with minimal identity metadata | Manages ordinary organizational account lifecycle |

The Organization Administrator does not automatically receive Finance or Asset permissions. Role assignment and business permissions remain explicit and server-authorized. The SA may not inspect an account's transactions, approvals, department activity or attached business files when investigating an identity incident.

### Installation and exceptional account handling

- Establish the initial SA during protected installation/bootstrap; do not ship a default credential.
- Additional SAs can be provisioned only through a protected recovery or privileged-provisioning procedure with re-authentication, justification, strong audit and notification. Do not expose SA as an ordinary selectable role in staff account creation.
- Preserve the record of active administrators; block deletion of an active SA and prevent removal/demotion/deactivation of the last active SA through ordinary operations. Recovery must be explicit and tested.
- No shared SA identities. Each operator has an individually attributable account.
- Compromise response is limited to disabling/locking the account, revoking sessions/tokens and resetting credentials. It must not reveal the target's business records or activity.

## 2. Data isolation is a hard product invariant

The SA application surface, APIs, diagnostics, logs, exports, job payloads and support reports must not expose business records or business activity. This prohibition includes, without limitation:

- income, expenses, receipts, cash/bank transactions, balances and budgets;
- approvals, requests, payments, vouchers or business audit/activity trails;
- assets, valuations, custody, maintenance and disposal records;
- inventory, stock movements, procurement, suppliers and receiving;
- business attachments, document previews, filenames or extracted metadata that reveal business content;
- department operations, business reports/search results and user-linked business activity.

Safe technical information may include aggregate service/account counts, status codes, timestamps, opaque correlation IDs and error categories, provided they cannot reveal business content or be joined to reconstruct it. Identifiers must be opaque where possible. Avoid payload/body capture and redact credentials, tokens, personal content and business values. Logs should identify a technical event, not mirror the request's business data.

Technical backups/restores may necessarily copy application data as a system operation, consistent with the PRD, but the SA receives no business-facing view of the content. Backup artifacts, restore staging, logs and job arguments must not render or serialize record contents. Protect backup access, encryption keys and restore execution; audit who initiated and completed each operation. Restoration is a privileged system operation, not a business-data browsing capability.

Enforce this boundary in backend authorization for routes, APIs, search, exports, downloads, diagnostics, workers and support tooling—not just navigation visibility. Include explicit negative tests proving SA cannot read business endpoints, record identifiers, attachments, search results, reports or business job payloads.

## 3. Account and session security baseline

- Mandatory MFA for every SA; enrollment and recovery are required before privileged use. MFA is a user-directed requirement and **supersedes** older source-document statements that MFA was deferred or out of scope. Select and validate a suitable mechanism, recovery policy and operational support before implementation; do not assume a particular library or factor.
- Strong password handling, secure recovery and rate-limited authentication; do not disclose account existence or secrets in errors/logs.
- Secure web sessions with rotation on authentication/privilege changes, idle and absolute expiration, secure cookie attributes, CSRF protections and explicit logout/revocation.
- Re-authenticate (including MFA step-up as appropriate) before highly sensitive operations: SA provisioning, security-policy changes, credential rotation, backup restore, application upgrade, migration execution and destructive maintenance actions.
- Revoke sessions/tokens after compromise response, password reset, deactivation, relevant policy changes or administrator-requested revocation. Provide controlled expiry and device/session inventory.
- No account sharing, no silent impersonation, no unlogged elevation. Do not implement a support backdoor.
- Record a complete, append-only privileged-action audit: actor, action, target technical identifier, timestamp, result, source/interface, reason where applicable and correlation ID. Capture safe before/after metadata where useful; never store passwords, MFA recovery material, tokens, secret values or business record contents. Audit integrity and retention need explicit operational design.
- Protect recovery so loss of the sole SA is recoverable without leaving a reusable installer route or hidden bypass. Document, test and audit recovery; do not invent a support override.

## 4. Navigation and dashboard

### Web navigation hierarchy

1. **Overview**
2. **System Management** — System Information; Environment & Configuration; System Health; Maintenance Mode.
3. **Identity & Access** — User Accounts; Account Details; Active Sessions & Devices; Platform Roles; Permission Catalogue; Authentication Policies.
4. **Integrations** — Integration Registry; API Clients & Credentials; Webhooks; SSMS Integration; Service Configuration (email, Firebase push, optional cloud storage).
5. **System Operations** — Background Jobs; Scheduled Tasks; Application Logs; System Diagnostics; Database Information; Storage Management.
6. **Backup & Updates** — Backup Management; Restore Management; Application Updates; Database Migrations.
7. **Security** — Security Dashboard; Login History; Security Audit; Access Policies.
8. **Support** — Diagnostic Reports; System Documentation; License & Third-party Notices.
9. **My Account** — personal security settings, MFA, password/recovery controls and own sessions.

Do not place Finance, Asset, Inventory, Procurement, business approvals, business reports or department operations in the SA dashboard or navigation. Do not show a business-data preview in a technical notification, error, job detail or support report.

### Overview dashboard requirements

The dashboard is a technical operations summary, not an organizational performance dashboard. It may show:

- platform/service health and safe system-version/environment facts;
- total account counts and security posture counts (e.g. locked accounts, MFA enrollment coverage), without business activity;
- API/integration availability and safe connection state;
- background-job and scheduled-task state, duration and failure category;
- storage capacity/usage and backup recency/status, not backup contents;
- security alerts and recent technical/privileged activity;
- maintenance/update status and actionable technical alerts.

All values in supplied screenshots are illustrative and must not be copied as live defaults, seed data, operational claims or acceptance-test truth. Dashboard aggregations must be demonstrably free of business metrics.

## 5. Capability catalogue (SA-01–SA-32)

These are capability requirements and screen-level destinations. Each needs permissions, safe states, audit behavior, error handling and acceptance tests before implementation.

| ID | Capability | Required behavior and boundary |
|---|---|---|
| SA-01 | System Information | Show product/build version, installation status, runtime and platform identifiers needed for support. Exclude secrets and business data. |
| SA-02 | Environment & Configuration | Inspect and change approved technical settings with validation, secret masking, change history and re-authentication for sensitive changes. Do not expose raw secrets in the UI. |
| SA-03 | System Health | Report component availability, resource pressure and technical failures using privacy-safe metrics and redacted errors. |
| SA-04 | Maintenance Mode | Enable/disable controlled maintenance state, show impact and audit operator/reason; avoid disrupting protected recovery paths. |
| SA-05 | User Accounts | Technical account-security administration only. Minimal identity/status metadata; disable compromised accounts, unlock/reset access and revoke sessions. No business activity. Organization Administrator owns ordinary staff lifecycle. |
| SA-06 | Account Details | Show safe account identity, authentication/security state and technical timestamps. Never show business records, role-derived business activity or attached business files. |
| SA-07 | Active Sessions & Devices | List safe session/device metadata for security management; allow targeted or bulk revocation with confirmation and audit. Never reveal session/token secrets. |
| SA-08 | Platform Roles | Define platform-level technical roles and protected SA provisioning boundary. Do not use this as a route to assign business permissions or casually grant SA. |
| SA-09 | Permission Catalogue | Document and inspect technical permission definitions and policy effects. Business permissions are governed separately; SA has no business grants. |
| SA-10 | Authentication Policies | Configure approved password, MFA, lockout, recovery and session policies. MFA is mandatory for all SA accounts. Sensitive changes require re-authentication and audit. |
| SA-11 | Integration Registry | Register and monitor technical adapters and integration state; display safe metadata only. Do not display synchronized business records or payloads. |
| SA-12 | API Clients & Credentials | Create/rotate/revoke scoped technical credentials, reveal secrets once only, redact thereafter, enforce expiry/scope and audit actions. No business data access by virtue of SA role. |
| SA-13 | Webhooks | Configure endpoint, event class, signing/secret rotation, delivery status and retry controls. Payload previews must not expose business content; use redacted metadata and safe test events. |
| SA-14 | SSMS Integration | Manage technical connection, credential status, health and sync control. Do not expose SSMS business records, identity-linked business activity or raw payloads. |
| SA-15 | Service Configuration | Configure email, Firebase push and optional cloud storage adapters. Validate connectivity without showing secrets or business message/document content. |
| SA-16 | Background Jobs | Inspect job type, safe state, timing, retry and opaque correlation ID. Job payloads/results shown to SA must be business-data-free. |
| SA-17 | Scheduled Tasks | Configure/monitor schedules and last/next run, with bounded execution and audit. Do not reveal business-specific workload parameters. |
| SA-18 | Application Logs | Search technical logs with access controls, redaction and retention. Exclude business records/activity, credentials, tokens, attachments and request bodies containing sensitive content. |
| SA-19 | System Diagnostics | Run allowlisted health checks and produce redacted findings. No diagnostic query or dump may expose business data or files. |
| SA-20 | Database Information | Show safe engine/version/connectivity/health metadata, not business table contents, row previews, queries or records. Do not provide an unrestricted SQL console. |
| SA-21 | Storage Management | Show technical capacity, health and opaque object counts. No business file browsing, preview, download, filename disclosure or content inspection. |
| SA-22 | Backup Management | Configure and monitor protected, encrypted backups; show safe metadata/status/retention. No content preview. Audit initiation and completion. |
| SA-23 | Restore Management | Restore only via protected, re-authenticated, staged and auditable system workflow with explicit target/environment checks and recovery plan. No business-facing access to restored content. |
| SA-24 | Application Updates | Verify package/version/integrity and execute controlled, recoverable updates with preflight, backup and audit. Web administration only. |
| SA-25 | Database Migrations | Show migration versions/status and execute approved, locked, recoverable migration process with preflight and audit. No ad hoc data browsing/editing. |
| SA-26 | Security Dashboard | Summarize technical threats, authentication posture, policy status and security events without business activity. |
| SA-27 | Login History | Show safe authentication events (actor account, time, result, coarse source metadata as policy permits). Exclude business actions and secrets. |
| SA-28 | Security Audit | Search privileged/security events with integrity controls, redaction and restricted retention. Keep separate from business audit trails. |
| SA-29 | Access Policies | Manage technical access policies with validation, change review/re-authentication and effective-policy audit. Preserve explicit deny of business resources for SA. |
| SA-30 | Diagnostic Reports | Generate shareable, time-bounded, redacted technical reports. Preview/download must be permission-checked and report content must contain no business data. |
| SA-31 | System Documentation | Provide version-aligned operator and recovery documentation. Do not expose deployment secrets or private business documentation. |
| SA-32 | License & Third-party Notices | Display dependency/license notices and version metadata. No unrelated business data. |

## 6. Integrations, operations and audit rules

- Treat integrations as replaceable technical adapters. Keep credentials encrypted/protected, masked in all views, rotated/revoked and scoped to the minimum required access.
- Health checks should establish reachability and protocol/authentication validity, not enumerate business data. Never store payload samples from real events for debugging.
- Webhook retries and background jobs must be bounded and idempotent. User-visible diagnostics may report a redacted error class and correlation ID, not a business payload or secret.
- Logs, diagnostics and security audit are separate from business audit/history. SA access to the former does not imply access to the latter.
- Use least privilege, default deny and server-side authorization for every route, API, export, file handler and worker. Record both successful and denied privileged actions where appropriate without logging sensitive submitted values.
- Technical configuration changes need validation, safe rollback where possible, operator attribution and a clear result. Secret values are write-only or masked after entry.

## 7. Flutter/mobile scope

The Flutter SA companion is limited to safe technical monitoring and account-security response. It may provide:

- system status and health alerts;
- account-security state and security alerts;
- safe job/task status and technical error summaries;
- revocation of the operator's own sessions and authorized compromised sessions;
- acknowledgement/escalation of technical alerts.

Mobile is not a full administration client. Prohibited on Flutter: full backup or restore workflows, application upgrades, sensitive configuration changes, database/migration execution, unrestricted credentials management, business-module access, business records/reports/files, and any diagnostic view that includes business data. Full administration remains on the web. Use secure device storage, short-lived/revocable sessions and appropriate re-authentication for permitted sensitive actions.

## 8. Acceptance criteria

A release implementing this capability is not acceptable unless tests and review demonstrate all of the following:

1. SA navigation and dashboard contain only technical/platform information; no finance, asset, inventory, procurement, approval, department or business-report content is present.
2. Server-side authorization denies SA access to business records, APIs, search, exports, attachments, previews, logs, diagnostics and business job payloads, including direct-ID and alternate-client attempts.
3. The Organization Administrator's staff/organizational responsibilities remain distinct; neither role automatically receives business permissions. SA compromise actions reveal only minimum identity/security metadata.
4. Initial SA provisioning is protected and one-time; additional SA provisioning is not available through ordinary role assignment. Recovery is protected, tested and audited.
5. MFA is mandatory for each SA. Sensitive actions require re-authentication; shared accounts and silent impersonation are not supported.
6. Sessions expire and can be revoked; reset/deactivation/compromise response invalidates relevant sessions. Active SA records cannot be deleted, and ordinary actions cannot eliminate the last active SA.
7. Privileged actions are fully attributable and audited, with secrets and business contents excluded. Audit access is protected and integrity/retention behavior documented.
8. Technical logs, errors, diagnostics, webhooks, job views and reports are redacted and cannot expose business data or secret material.
9. Backups/restores are protected system operations with encrypted/protected artifacts, explicit recovery controls and no business-content browsing; restoration is verified on a clean environment.
10. Flutter exposes only the approved monitoring and safe account-security actions; prohibited administration and all business modules are absent and denied server-side.
11. Screenshot sample numbers, statuses and activity are never represented as actual production facts or seeded implementation data.
12. Each SA-01–SA-32 capability has traceability to approved design, permission policy, use case/API, audit behavior and positive/negative acceptance tests before it is marked implemented.

## 9. Design references and traceability

The 14 supplied images are illustrative screen references: `01-system-overview.png`, `02-system-information.png`, `03-environment-configuration.png`, `04-system-health.png`, `05-maintenance-mode.png`, `06-user-accounts.png`, `07-account-details.png`, `08-sessions-devices.png`, `09-platform-roles.png`, `10-permission-catalogue.png`, `11-authentication-policies.png`, `12-integration-registry.png`, `13-api-clients-credentials.png`, and `14-webhooks.png`. They evidence intended visual concepts only; they do not prove a screen, value, policy or capability is implemented. The images cover the first 14 destinations and are not a complete visual specification for SA-15–SA-32.

For implementation, maintain a traceability record per capability: requirement ID → approved screen/design and states → permission and scope → use case/API → persistence/configuration → audit/redaction behavior → positive and negative tests. Mark absent design, unresolved policy or runtime verification as **UNKNOWN/needs decision**, never fill the gap with screenshot inference.

## 10. Source alignment and change notes

The PRD's technical-only SA boundary, business-data separation, technical backup/recovery allowance and requirement to audit technical actions are retained. This owner-directed specification adds explicit no-business-content rules across logs, diagnostics, file previews and job payloads; detailed SA-01–SA-32 coverage; limited mobile scope; protected SA provisioning; and mandatory MFA.

There are existing repository analyses that state MFA is out of scope and that SA owns routine staff account/role lifecycle. Those statements conflict with this later owner-directed capability definition. For this capability, mandatory SA MFA and the responsibility split in this document supersede those older interpretations. Reconcile/update those analyses and implementation plans before implementing authentication or account administration; do not silently claim the older decision still governs.

The attached `UNIVERSAL AI SOFTWARE CHANGE, PATCH & UPDATE PROTOCOL.md` was inspected. This deliverable is a documentation/specification change, not an implementation claim. Future implementation must follow its investigation, source-of-truth, fact/inference/unknown, impact analysis, verification and regression-check requirements.
