# RBAC Roles & Permission Matrix (Schema v1.6.0)

This document records the authoritative role catalog, permission boundaries, and default Casbin policies implemented in `App\Platform\Access\PermissionCatalog` and seeded by `PlatformPolicyUpgrader` / migrations `20261217000006_expand_rbac_roles_and_permissions.php` and `20261217000007_create_inventory_module.php`.

## 1. Core Authorization Invariants

1. **Default-deny:** Casbin (`config/casbin-model.conf`) is strictly allow-only (`some(where (p.eft == allow))`). Role names never grant access by themselves; an explicit `(p, role, resource, action)` row is required.
2. **Backend enforcement:** Every controller endpoint enforces authorization server-side via `AuthorizationGuard` / `AssetWorkspaceContext::requireAccess()`. UI hiding is strictly UX hygiene.
3. **Strict `super_admin` technical isolation:**
   - `super_admin` is locked to `platform:*` technical policies and cannot be granted business policies via `/admin/roles` or migrations.
   - `AccountManagementService` rejects combining `super_admin` with any non-technical built-in role or any custom role holding a business (`!platform:*`) policy.
   - `RolePermissionService` rejects adding a business policy to a role currently assigned to any `super_admin` user, and rejects granting `platform:*` policies to built-in business roles.
   - `AssetWorkspaceContext` and `AssetDashboardController` block `super_admin` (and any holder of `platform:system:overview:view`) from every `/asset/*` route even if a rogue policy row existed.
4. **Privilege-escalation protection:** Non-`super_admin` actors cannot assign/remove `super_admin`, edit/deactivate/reset a `super_admin` account, or grant/revoke `platform:*` policies.
5. **Session/version invalidation:** Every role-policy update increments `users.authz_version` (and `users.session_version` whenever a permission is revoked). `SessionManager::currentUser()` validates both versions on every request.
6. **Self-approval policy (`OD-08`):** Allowed with an explicit UI warning badge and `self_approved: true` recorded in the append-only audit trail. Approving, rejecting, and cancelling are separate Casbin actions.

## 2. Built-in PRD §4.1 Roles (14)

| Role Key | Scope | Status | Default Policies |
| --- | --- | --- | --- |
| `super_admin` | Technical (locked) | Active | `platform:system:overview:view`, `platform:identity:accounts:{view,create,update,deactivate,reset}`, `platform:identity:roles:{view,create,assign}` |
| `org_admin` | Organization | Active | None (`0`, default-deny until explicitly granted) |
| `asset_manager` | Business | Active | Full Fixed Assets (29) + Inventory & Consumables (21) operational set (50 policies; zero `platform:*`) |
| `inventory_manager` | Business | Active | `assets:locations:view` + all 21 `inventory:*` policies (catalogue, movements, adjustments, stocktakes) |
| `storekeeper` | Business | Active | Assets: `register:view`, `locations:view`, `custody:{view,create,acknowledge}`, `maintenance:{view,create}`. Inventory: `items:{view,create,edit}`, `movements:{view,receive,issue,return,acknowledge}`, `adjustments:{view,create}`, `stocktakes:{view,create,count,submit}` (cannot approve/reject/cancel or deactivate/export) |
| `department_head` | Business | Active | Assets: `dashboard:view`, `register:view`, `custody:view`, `maintenance:{view,create,approve,cancel}`, `approvals:{view,approve,reject,cancel}`. Inventory: `items:view`, `movements:view`, `adjustments:{view,approve,reject,cancel}`, `stocktakes:{view,approve,cancel}` |
| `department_staff` | Business | Active | `assets:register:view`, `assets:locations:view`, `assets:maintenance:{view,create}`, `inventory:items:view` |
| `auditor` | Business | Active | Read-only across all implemented asset & inventory resources + `assets:register:export` + `inventory:items:export` + `assets:audit:view` (zero writes) |
| `management_viewer` | Business | Active | Read-only across implemented asset dashboards/lists + `inventory:{items,movements,adjustments,stocktakes}:view` (zero writes) |
| `finance_manager` | Business | Planned | None (`0`, default-deny until Finance module ships) |
| `finance_officer` | Business | Planned | None (`0`, default-deny) |
| `cashier` | Business | Planned | None (`0`, default-deny) |
| `finance_approver` | Business | Planned | None (`0`, default-deny) |
| `procurement_officer` | Business | Planned | None (`0`, default-deny until Procurement module ships) |

## 3. Granular Action Splits (v1.4.0 → v1.5.0)

- `assets:approvals:decide` → split into `assets:approvals:approve`, `assets:approvals:reject`, and `assets:approvals:cancel` (requesters may also cancel their own pending request when they can view `/asset/approvals`). Existing grants are migrated automatically; revoked `decide` stays revoked.
- `assets:maintenance:approve` and `assets:maintenance:cancel` → split out from `assets:maintenance:update` so repair technicians cannot approve or cancel work orders without explicit authority.
- `assets:audit:view` → separated from `assets:register:view` to gate the append-only audit trail tab on `/asset/items/{id}?tab=audit`.

## 4. Inventory & Consumables Resources (v1.5.0 → v1.6.0, PRD §5.3)

- `inventory:items` → `view`, `create`, `edit`, `export`, `deactivate`
- `inventory:movements` → `view`, `receive`, `issue`, `return`, `acknowledge`
- `inventory:adjustments` → `view`, `create`, `approve`, `reject`, `cancel` (requesters may cancel their own pending adjustment when they hold `view`; self-approval is audited with `self_approved: true`)
- `inventory:stocktakes` → `view`, `create`, `count`, `submit`, `approve`, `cancel`

