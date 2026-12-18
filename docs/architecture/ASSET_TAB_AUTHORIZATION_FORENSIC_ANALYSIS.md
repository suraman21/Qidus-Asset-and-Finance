# Asset Tab Authorization — Forensic Analysis

**Status:** Repository-level forensic analysis; live deployment source and database policy rows were not available for inspection.  
**Reported endpoints:** `GET /asset/custody` and `GET /asset/maintenance`.  
**Evidence supplied:** three application log entries at `AuthorizationGuard.php:28` with `AccessDeniedException: Permission denied.`; Apache access-log excerpts showing some 500s at earlier times and later 200s for `/admin/users`.  
**Related security requirement:** the Super Administrator is technical-only and must not access Asset, Finance, Inventory, Procurement or their business operations.

## 1. Executive finding

The supplied application entries show **authorization denials**, not a rendering failure or a generic application crash. At `AuthorizationGuard::require()`, a request is denied when `CasbinAuthorizer::allows(userId, resource, action)` returns false. The observed `Permission denied.` message is emitted by that exact branch.

The available checkout contains **no route/controller implementation** for `/asset/custody` or `/asset/maintenance`, and the Asset module folders contain only `.gitkeep` placeholders. It therefore cannot establish the live routes' exact policy resource/action, actor role, role mapping or production `casbin_rule` data. The production routes are either from code not present in this checkout/release or have not been checked in here.

**Most likely diagnosis (high-confidence inference):** the new routes reach the shared authorization guard, but the authenticated account does not have the exact policy required by each route—because the required grants/role mapping were omitted, were not applied to the already-installed database, or the route uses a resource/action spelling that does not match the stored Casbin rule. This is a normal `403` outcome of default-deny authorization.

**Owner clarification received after this analysis:** the requests came from an **Asset Manager account**, not a Super Administrator. The PRD role definition says the Asset Manager manages fixed assets, custody, transfers, maintenance and disposal. Therefore, access to the relevant custody and maintenance screens is expected for this role, subject to the approved action/scope policy. With that clarification, the denial is likely a genuine access-configuration defect for the Asset Manager path—not the intended Super Administrator business-data restriction. The exact failing condition remains unconfirmed because the deployed route arguments and production policy rows are not in this checkout.

## 2. Actual request and authorization flow

Based on the checked-in shared guard and Casbin configuration:

```text
GET /asset/custody (or /asset/maintenance)
  → live route/controller (not present in this checkout)
  → AuthorizationGuard::require(actor user ID, resource, action)
  → SessionManager::currentUser(PDO) revalidates the signed-in account/session
  → CasbinAuthorizer::allows(user ID, exact resource, exact action)
  → Casbin model checks g(user:<id>, role) AND p(role, resource, action)
  → false result throws AccessDeniedException("Permission denied.")
  → application returns 403
```

The model in `config/casbin-model.conf` performs exact object/action comparisons. The role mapping and policy must both match. Being signed in, seeing a navigation link, or having a similarly named role does not grant access.

Relevant checked-in code:
- `app/Platform/Access/AuthorizationGuard.php`: line 28 throws on a failed `allows()` check.
- `app/Platform/Access/CasbinAuthorizer.php`: enforces `user:<id>` against the exact resource and action.
- `config/casbin-model.conf`: requires both role membership and an exact policy triple.
- `app/Platform/Access/PdoCasbinAdapter.php`: loads persisted `p`/`g` rules from `casbin_rule`.
- `app/Platform/Identity/Presentation/Web/InstallerController.php`: bootstrap currently seeds only Super Administrator identity/role policies and the technical overview policy. It intentionally does not seed business-module policies.

## 3. Change attribution: audit of my merged updates

The two merged pull requests associated with my changes were reviewed by their GitHub file lists and the current checked-in tree.

### PR #6 — Super Administrator overview UI and capability plan

Changed files relevant to runtime:
- `InstallerController.php`: adds exactly one `super_admin → platform:system:overview → view` policy. This is an additive technical overview permission; it does not remove, rename or change Asset permissions.
- `LoginController.php`: changes the post-login destination to `/admin/overview`. It does not modify Asset routes or Casbin policy evaluation.
- `SystemOverviewController.php`: uses the shared authorization guard for `platform:system:overview:view` and reads only identity account aggregates plus a database ping. It does not call Asset or Maintenance services.
- `public/index.php`: registers the overview route and redirect; it has no `/asset/custody` or `/asset/maintenance` routes in the checked-in tree.
- `resources/views/platform/users.php`, `public/assets/css/admin-users.css`, `public/assets/icons/system.svg`: changes only Super Administrator navigation and presentation. The template contains no `/asset/custody` or `/asset/maintenance` link and makes no policy write.
- `tests/e2e/auth_flow.py`: updates login landing-page assertions and tests the overview. It does not alter Asset authorization behavior.
- Capability/plan documents and reference PDFs: documentation only.

### PR #7 — defer overview controller loading

Changed `public/index.php` so the overview controller is loaded only when `/admin/overview` is requested. This has no Asset route, role, policy or business-permission effect.

### Attribution conclusion

**Verified:** neither PR adds, removes or edits the two reported Asset routes, Asset permissions, role assignments, or business-policy seed data. No direct code change in those PRs explains why only these two live routes are denied while other Asset tabs reportedly work.

**Important nuance:** the product's default-deny policy design existed before these UI updates. It means any newly added protected route needs an explicit owner-approved policy and a rollout path for existing installations. The reported behavior is consistent with new route handlers being introduced without corresponding rules. That omission could be in the live feature work, but the responsible route/policy code is not in this checkout, so attribution to a specific developer/commit is **unknown**.

## 4. Evidence matrix for the reported screens

| Evidence / screen | What it establishes | What it does not establish |
|---|---|---|
| `/asset/custody`, `AuthorizationGuard.php:28`, `Permission denied.` | A live request reached authorization and its policy evaluation returned false. | Which role made the request, which resource/action string the route supplied, or which `p`/`g` rows exist. |
| `/asset/maintenance`, same exception | Same failed authorization pattern for a second route. | Whether the route has a unique policy typo or shares a missing grant. |
| Existing tabs reportedly work | Some routes are accessible for the current account/session. | Their full route coverage, whether access is correct for every role, or whether those screens accidentally expose business data to SA. |
| Repository Asset design references, including custody screens | The intended product/design includes asset custody concepts. | Any runtime route, policy, role grant, implementation, or authorization decision. |
| Current repository Asset module directories | The current source tree does not contain the route/controller code. | Contents of the live server or a deployment artifact that differs from this checkout. |

## 5. Other-tab audit

A code-level audit of **all live Asset tabs cannot be completed** from this checkout because no Asset routes, handlers, policies, or role-permission matrix are present. The checked-in route registration contains only installation, authentication, `/admin/overview`, `/admin`, and `/admin/users`; `routes/` is empty apart from `.gitkeep`. Asset, Inventory, Finance and Procurement application layers are placeholders.

This is not evidence that every other production tab is correct. It means:
- the only route-specific authorization evidence supplied is for the two denied screens;
- no code-backed comparison can be made to “working” Asset tabs;
- no role can safely be granted additional access on the basis of tab names alone;
- every new business route should be audited for both positive grants to the appropriate business role and explicit denial to Super Administrator.

The earlier Apache access log shows `/admin/users` responding with both `200` and `500` at different times, but those entries are separate from the supplied `QIDUS-403` authorization records. They do not diagnose Asset permissions and do not identify the earlier `/admin/overview` `QIDUS-APP-...` exception.

## 6. Likely causes to distinguish in the live code/database

For each denied route, inspect the route/controller call to `AuthorizationGuard::require()` and compare its exact tuple to production policy data:

1. **No policy row:** no `p` rule grants the relevant role the exact resource/action.
2. **No role mapping:** the user lacks the role intended to receive the grant (`g` rule or account-role assignment missing).
3. **String mismatch:** route asks for e.g. a different resource spelling or action (`view` versus `read`) than the policy row. Casbin's checked-in matcher uses exact equality.
4. **Unprovisioned existing installation:** policy changes made only in the first-run installer do not retroactively add rows to a database that has already completed installation. If policies are approved, add a controlled idempotent migration/seed/administrative provisioning path; do not ask users to reinstall or directly edit live data without a reviewed procedure.
5. **Wrong session/actor:** the active browser account may be Super Administrator or another role; logs intentionally do not currently identify the account/role. Reconfirm the account in the browser before changing grants.
6. **Deployment drift:** the live controller, role matrix, migrations or menu may not correspond to the Git commit being reviewed. The route absence from this repository makes this a material possibility.
7. **Intentional SA deny:** if the actor is SA, the result is correct under the owner's security boundary. Existing business tabs accessible to that same SA would require an urgent review as possible over-grant, not a grant to the two denied screens.

## 7. Safe remediation decision tree

- **If the actor is Super Administrator:** keep both denials. Do not add Super Administrator to any Asset role/policy. Review why other business tabs work for that account and correct any unintended access server-side.
- **If the actor is an Asset Manager or another business operator:** confirm the approved permission matrix first. If authorization is intended, add narrow resource/action policies to only the approved role(s), including a safe rollout for already-installed databases. Do not use a wildcard grant or give all staff/admin roles access.
- **If actor role is unknown or the policy matrix is unresolved:** do not alter `casbin_rule`. Collect the deployed route tuple, role mapping and intended actor role; default deny is safer than guessing.

## 8. Required checks for all Asset tabs before closing this issue

For each live Asset tab/route, create a row in a matrix containing:

`URL + HTTP method → controller → resource/action tuple → permitted role(s) → denied role(s) (especially Super Administrator) → supporting use case/data → test`

Then verify:
1. The route and sidebar link are registered in the same release; direct URL and method behavior match the UI.
2. Intended Asset roles pass positive tests for read and each mutating action; unassigned roles fail.
3. Super Administrator is denied from custody, maintenance, asset register/details, disposal, valuation, inventory/procurement business screens and all corresponding APIs, exports, searches and attachments.
4. Organization Administrator receives no implicit business permission; any allowed setup permission is narrowly separated from Asset transactions.
5. The deployed `g` and `p` rules match the approved matrix for existing as well as newly installed databases; policy rollout is idempotent and preserves unrelated rules.
6. Test the current working tabs with Asset Manager, Organization Administrator, Finance roles, ordinary staff, and Super Administrator; a 200 response alone is not proof of correct least privilege.
7. Verify 403 responses are not logged as application `ERROR` incidents unless operationally intended; keep security-denial audit separate from actual unhandled 500 failures.

## 9. Root cause confirmed from merged implementation history

A later source-history review found the Asset feature and RBAC fix already merged to remote `main` after this working branch was created. The exact issue is now traceable:

1. PR #16 introduced the custody and maintenance controllers. Their GET paths require `assets:custody:view` and `assets:maintenance:view` respectively.
2. PR #16 also added `PlatformPolicyUpgrader::ASSET_MANAGER_V140_POLICIES`, which contains both view grants (plus narrowly scoped mutation rules) for `asset_manager` when upgrading an older installation.
3. The PR #16 version upgrader listed `1.3.0` as upgradeable, but its `public/index.php` caller invoked the upgrader only for `1.0.0`, `1.1.0` and `1.2.0`. An installation already at schema version `1.3.0` therefore skipped the policy upgrade. Existing register/location permissions could continue to work while the new custody/maintenance views returned exactly the observed 403.
4. PR #17 fixed the caller to use `PlatformPolicyUpgrader::needsUpgrade($schemaVersion)` and expanded the upgrader's supported source versions to include `1.3.0` and later upgrade paths. Its upgrade then inserts the Asset Manager's lifecycle policy rows idempotently and updates the installation schema version.
5. PR #17 also added role-matrix and integration coverage for upgrading from `1.3.0`, and end-to-end coverage that signs in as Asset Manager and reaches both `/asset/custody` and `/asset/maintenance`, while Super Administrator and default-deny staff receive 403 for business routes.

**Conclusion:** this was a real upgrade-path bug, not a mistaken UI link and not a Super Administrator policy issue. The missing v1.4 Asset Manager policies on a v1.3 installation caused the two new tabs to fail. The observed logs at 18:20 UTC predate PR #17's merge at 18:52 UTC, which explains why they still show the denial.

**Fix status:** the code fix and regression tests are already present in merged PR #17 on `main` (current RBAC baseline v1.5.0), with subsequent policy upgrades continuing on later main commits. They are **not present in this branch's starting checkout** (`f614ce1`), which predates the Asset feature and RBAC work. No new grant has been invented here, and no direct database edit is recommended.

## 10. Safe deployment and verification

To apply the already-merged fix to the installation that produced the logs:

1. Deploy a reviewed `main` release containing PR #17 (or a later release that includes it), not the older `f614ce1` snapshot.
2. Back up the database, then let the application’s versioned `PlatformPolicyUpgrader` run through its normal request path. It uses a database advisory lock, updates schema/policies transactionally where possible, records an upgrade audit event, and advances the installed schema version. Do not hand-insert Casbin rows or reinstall the product.
3. Confirm the deployed release includes the v1.3 upgrade path and that Asset Manager's role has the `assets:custody:view` and `assets:maintenance:view` policies as well as the `g(user:<id>, asset_manager)` role mapping. Do not give these policies to `super_admin`.
4. Sign in as an Asset Manager and verify both pages return 200; verify a Super Administrator and a default-deny user still receive 403. Run the fixed-asset lifecycle E2E test against staging before production.
5. If the deployment is already on a schema version newer than 1.3 but still lacks these policy rows, stop before editing data. Check deployment/version logs and inspect the installed schema/policy state; use the approved role-permission repair path from the deployed release because an already-advanced schema may not replay an earlier upgrade automatically.

Other tabs: PR #17's E2E suite confirms the Asset Manager flow through the Asset dashboard/register and custody/maintenance/approval lifecycle and separately checks Super Administrator/default-deny denial across protected Asset endpoints. Its permission matrix defines least privilege for `asset_manager`, `storekeeper`, `department_head`, `department_staff`, `auditor` and `management_viewer`. These source tests are evidence of intended and tested behavior in the merged code, but they do not prove the production server has deployed that commit or successfully run its upgrade.

## 11. Branch patch applied and verification status

This active branch now contains `database/migrations/202612170002_grant_asset_manager_lifecycle_views.php`. It is an additive, Phinx-managed repair that inserts exactly the two missing read policies (`asset_manager` → `assets:custody:view` and `asset_manager` → `assets:maintenance:view`) using the same six-field normalization and SHA-256 rule hash convention as `PdoCasbinAdapter`. `INSERT IGNORE` makes reapplication safe for already-present rules. It does not create role assignments, grant mutation actions, or add any `super_admin` policy.

Static verification passed: the migration source contains exactly those two role/resource/action tuples, uses an idempotent insert, and follows the adapter's hash shape. `git diff --check` passed. PHP/Composer are unavailable in this workspace, so PHP syntax validation, Phinx execution, database integration tests, and live HTTP verification could not be run. This branch snapshot also predates the Asset route/controller implementation, so the migration requires deployment alongside the release that contains those routes; on its own this checkout cannot serve the Asset pages.

## 12. Earlier checkout limitations and remaining deployment evidence

The active coding branch for this analysis is based on `f614ce1`, before PRs #12–#17; it has only placeholder Asset module directories and no Asset routes. The deployment, installed schema version, active database policies and whether the later fix has been deployed remain **UNKNOWN**. The original Apache access log and three `QIDUS-403` events alone cannot prove a successful upgrade.

The owner's confirmation that the affected account is Asset Manager, plus the merged source history, confirms the defect class and the code fix. If access still fails after deploying the fixed release, the remaining diagnostics are the deployed release commit/tag, `installation_state.schema_version`, the two Asset Manager `p` rules, and the matching `g` rule. Avoid sending passwords, session IDs, or other credentials.
