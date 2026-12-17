# Qidus Identity & Authorization — Reference Workflow Analysis and Build Plan

**Status:** implementation started; this remains the design and workflow record. Runtime verification is pending because this sandbox does not provide PHP/Composer/MariaDB.

## 1. Scope and decisions established

This work covers web login, account provisioning/lifecycle, server-side authorization, web-session security, the one-time first-admin setup flow, and tests for those paths. It does not introduce MFA, business-module permissions, mobile-token authentication, or business screens in this slice.

Owner decisions:
- MFA is not used at launch or generally.
- The Super Administrator owns account creation, account management, role assignment, deactivation, and password reset.
- A fresh installation uses a one-time web installer to establish the first Super Administrator.
- Authorization is default-deny initially; do not seed or grant business-role permissions before the permission matrix is approved.

The PRD's Organization Administrator user-management wording is interpreted narrowly in light of the later owner decision: operational account/role lifecycle belongs to Super Administrator; organization setup remains a separate responsibility. The Super Administrator remains technical-only and must not get business-record, finance, asset, inventory, procurement, approval, or business-report access.

## 2. Reference system reviewed (workflow only; no source copied)

Repository reviewed: `suraman21/fkss-sunday-school-platform`, made public by the owner. The repository was cloned read-only to `/tmp/fkss-sunday-school-platform`; this analysis describes its observed account workflow, not a recommendation to reproduce its code or all its policies.

### Browser login path observed
1. Login page is served from `admin/index.php`; it creates a CSRF token and presents username/email and password inputs.
2. Form submission reaches a shared POST handler (`admin/backend/login.php`). The handler requires POST, loads the hardened config/session bootstrap, requires valid CSRF, rejects malformed/oversized inputs, and applies separate IP and account-identifier throttles.
3. It checks credentials using PHP password verification, then rejects inactive accounts.
4. On success it clears/rebuilds session state after regenerating the session ID, places the authenticated account identity in server-side session state, initializes CSRF and auth timestamps, logs successful activity, and redirects.
5. A separate session guard periodically re-reads the account and checks active status, password-version changes, and role changes; the source describes a bounded revalidation interval and absolute timeout.

Qidus adaptation: login identifier is **username only**, per Qidus PRD; email, if later stored, is not an alternate login name.

### Super Administrator account-management path observed
1. A protected users page lists existing accounts and presents create/edit fields: name, username, optional email, role, active status, and password/confirmation.
2. The server-side mutation endpoint requires an authenticated privileged administrator, POST and CSRF, validates fields/roles, protects self-deactivation/role changes, and rate-limits administrator password resets.
3. Password reset is a separate service operation from self-service password change. It does not ask for the target user's current password; it validates the new password, locks the target credential row, writes the new hash, revokes the target's mobile refresh sessions, and commits the credential change/account mutation together.
4. The credential service returns safe audit metadata, not passwords or hashes. User/credential changes are intended to produce security audit events.
5. User deactivation is treated as an access lifecycle event; dependent sessions/devices are revoked. The reference has domain-specific account activation flows for members/parents; those are not applicable to Qidus staff accounts and will not be imported.

Qidus adaptation: use a Qidus Identity service and repository contracts, Casbin-backed authorization, MariaDB-owned Qidus accounts, and explicit session revocation. Preserve account/audit history rather than copying any legacy deletion behavior.

## 3. Qidus request and trust-boundary flow

```text
Browser login form
  → POST /login
  → request-size/type validation + CSRF + login throttles
  → Laminas Authentication adapter (candidate, verify compatibility first)
  → Qidus Identity use case (active/locked account check, password verify/rehash)
  → atomic success audit + session establishment/revocation metadata
  → session middleware revalidates account state
  → Casbin policy enforcement (default deny)
  → authorized handler/view
```

The login view is presentation only until routes, CSRF, identity persistence, and the runtime are wired. No client-side role claim is authoritative. Every protected route, API, export, file response, search result, and scheduled job will require server-side authorization appropriate to its entry point.

## 4. Implementation plan

### Phase A — Establish executable foundation
- Confirm PHP 8.3+ and MariaDB target; add Composer manifest/lock only after package resolution and license/security review.
- Use the architecture baseline's Slim 4, PHP-DI, PDO and Laminas Authentication candidates where the resolved stack supports them; isolate package access behind Qidus services.
- Add configuration validation that fails closed, a public front controller, route registration, error handling, and migration/test commands.
- Add CI with PHP plus MariaDB service to run Composer validation, migrations, unit/feature/security tests, and browser/API workflow tests.

### Phase B — Identity persistence and first-admin bootstrap
- Design migrations for users, credentials/account status, role assignments, Casbin policies, login throttles, web sessions/revocation/versioning, and append-only security audit events.
- Create a one-time installer that cannot create a predictable default account. Require an operator-supplied deployment secret or equivalent protected setup proof, validate environment prerequisites, create exactly one initial Super Administrator, atomically mark installation complete, and reject all later setup attempts.
- Prevent deactivation/demotion/deletion of the last active Super Administrator. Preserve audit provenance; make deactivation/recovery explicit.
- Document how the sole Super Administrator can be recovered without email/MFA or a support backdoor. The installer must not remain an alternate login path after setup.

### Phase C — Login and session lifecycle
- Wire the existing login view to GET/POST routes; add localized validation/error states and generic credential-failure messaging.
- Enforce username-only sign-in; secure password hashing/verification and rehash; account active/locked checks; atomic per-account and per-IP throttles; no account-existence disclosure.
- On success, regenerate session ID, clear prior identity-bound state, issue CSRF material, update login metadata, and record an audit event.
- Revalidate current account status and authorization version on protected requests; expire/revoke sessions after password reset, deactivation, role/policy change, and logout. Use secure cookie attributes, idle/absolute timeout, CSRF on mutations, and no-store headers on authentication responses.

### Phase D — Super Administrator account management
- Build a restricted account-management screen and use cases for create, edit, activate/deactivate, role assignment, password reset, and session revocation.
- Require explicit confirmation for sensitive actions; rate-limit resets; validate account/role state server-side; prevent self-lockout and last-admin lockout.
- Commit credential update, account status/role update, session revocation and audit event atomically where possible. Passwords and session/token values never enter logs or audit details.
- Do not allow this technical role to query or view business records; enforce this with default-deny policies and negative tests.

### Phase E — Authorization framework (no business grants yet)
- Add Casbin model and tested MariaDB policy adapter behind an `Authorizer` service.
- Seed only the minimum explicit technical policy needed for the Super Administrator to manage identities and installation/platform settings; deny all business resource access.
- Do not invent Finance/Asset/Inventory/Procurement permissions. Add role-permission matrix later as an owner-reviewed change.
- Cover route middleware, object/department/amount scope extension points, exports, documents, search, APIs, and background jobs in the enforcement design.

### Phase F — Verification and security review
- Unit: identity rules, username normalization, password policy, policy evaluation, session version/revocation and lockout behavior.
- Integration: MariaDB constraints, transaction rollback, concurrent login attempts, one-time installer race, reset/deactivation and audit coupling.
- E2E: install → bootstrap first Super Administrator → sign in → create account → sign out → sign in as new account → deny unauthorized technical/business access → admin reset → invalidate sessions → sign in with updated credentials → deactivate and deny subsequent requests.
- Negative security cases: invalid CSRF, malformed fields/arrays, username enumeration, brute-force throttling, session fixation, inactive/locked account, replayed installer setup, direct protected URL/API, self/last-admin lockout, leaked session after password reset, and audit/database failure.
- Run full test suite on a supported PHP runtime and MariaDB; inspect logs and diff. Do not label production-ready without target-host Composer/PHP compatibility, deployment, backup/recovery, and independent security review.

## 5. Constraints and outstanding implementation gates

- **Verified current checkout:** no Composer manifest/lock, PHP runtime, DB schema/migrations, routes, authorization service, or test harness exists yet. The login view/CSS are presentation-only.
- **Verified sandbox limitation:** PHP, Composer, Docker, and MariaDB client/server are absent. This sandbox cannot currently execute PHP syntax checks or a real PHP+MariaDB end-to-end test. A CI job can be added, but it must actually run in GitHub Actions before test evidence is claimed.
- **Dependency gate:** Laminas Authentication and Casbin are candidates in Qidus documents; actual versions, adapter behavior, license and interoperability must be resolved before production approval.
- **Account recovery gate:** the owner confirmed Super Administrator account management. A safe recovery procedure for the *only* Super Administrator must be documented and tested; the one-time installer cannot become a reusable backdoor.
- **Password reset policy (resolved by owner):** the Super Administrator sets the new password; all existing sessions for the target are invalidated, and the user must authenticate again with the new password. No email reset or MFA is used in this flow.
- **Role-policy gate:** framework/default deny can be built, but business role grants remain deliberately empty pending an approved role-permission matrix.

## 6. Non-goals / no code reuse

Do not copy the reference application's code, database schema, role names, UI, password policy, token formats, member/parent activation state machine, impersonation behavior, or legacy-specific security behavior. Use only the general workflow concepts above as design input, then implement Qidus requirements in Qidus architecture.
