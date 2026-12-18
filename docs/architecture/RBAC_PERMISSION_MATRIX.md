# RBAC Roles & Permission Matrix (Schema v1.11.0)

This document records the authoritative role catalog, permission boundaries, and default Casbin policies implemented in `App\Platform\Access\PermissionCatalog` and seeded by `PlatformPolicyUpgrader` / migrations `20261217000006_expand_rbac_roles_and_permissions.php`, `20261217000007_create_inventory_module.php`, `20261217000009_create_procurement_module.php`, `20261217000010_add_location_hierarchy.php`, and `20261217000011_create_documents_module.php`.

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
| `asset_manager` | Business | Active | Full Fixed Assets (29) + Inventory & Consumables (21) + Procurement (21) operational set (71 policies; zero `platform:*`) |
| `inventory_manager` | Business | Active | `assets:locations:view` + all 21 `inventory:*` policies + Procurement: `suppliers:view`, `requests:{view,create,edit,submit}`, `orders:view`, `receipts:{view,create,post}` (31 policies) |
| `storekeeper` | Business | Active | Assets (7) + Inventory (14) + Procurement: `requests:{view,create,edit,submit}`, `orders:view`, `receipts:{view,create,post}` (29 policies; cannot approve/reject/cancel, issue POs, or manage suppliers) |
| `department_head` | Business | Active | Assets (11) + Inventory (9) + Procurement: `requests:{view,create,edit,submit,approve,reject,return,cancel}`, `orders:view`, `receipts:view` (30 policies) |
| `department_staff` | Business | Active | `assets:register:view`, `assets:locations:view`, `assets:maintenance:{view,create}`, `inventory:items:view`, `procurement:requests:{view,create,edit,submit}` (9 policies) |
| `auditor` | Business | Active | Read-only across all implemented asset, inventory & procurement resources + `assets:register:export` + `inventory:items:export` + `procurement:requests:export` + `assets:audit:view` (20 policies; zero writes) |
| `management_viewer` | Business | Active | Read-only across implemented asset dashboards/lists + `inventory:*:view` + `procurement:{suppliers,requests,orders,receipts}:view` (15 policies; zero writes) |
| `finance_manager` | Business | Planned | None (`0`, default-deny until Finance module ships) |
| `finance_officer` | Business | Planned | None (`0`, default-deny) |
| `cashier` | Business | Planned | None (`0`, default-deny) |
| `finance_approver` | Business | Planned | None (`0`, default-deny) |
| `procurement_officer` | Business | Active | Read references (`assets:{locations,categories,numbering}:view`, `inventory:items:view`) + `procurement:suppliers:{view,create,edit,deactivate}`, `requests:{view,create,edit,submit,cancel,export}`, `orders:{view,create,edit,cancel,close}`, `receipts:{view,create,post}` (22 policies; cannot approve/reject/return purchase requests) |

## 3. Granular Action Splits (v1.4.0 → v1.5.0)

- `assets:approvals:decide` → split into `assets:approvals:approve`, `assets:approvals:reject`, and `assets:approvals:cancel` (requesters may also cancel their own pending request when they can view `/asset/approvals`). Existing grants are migrated automatically; revoked `decide` stays revoked.
- `assets:maintenance:approve` and `assets:maintenance:cancel` → split out from `assets:maintenance:update` so repair technicians cannot approve or cancel work orders without explicit authority.
- `assets:audit:view` → separated from `assets:register:view` to gate the append-only audit trail tab on `/asset/items/{id}?tab=audit`.

## 4. Inventory & Consumables Resources (v1.5.0 → v1.6.0, PRD §5.3)

- `inventory:items` → `view`, `create`, `edit`, `export`, `deactivate`
- `inventory:movements` → `view`, `receive`, `issue`, `return`, `acknowledge`
- `inventory:adjustments` → `view`, `create`, `approve`, `reject`, `cancel` (requesters may cancel their own pending adjustment when they hold `view`; self-approval is audited with `self_approved: true`)
- `inventory:stocktakes` → `view`, `create`, `count`, `submit`, `approve`, `cancel`

## 5. Procurement Resources (v1.6.0 → v1.7.0, PRD §5.4, OD-15 PO Required)

- `procurement:suppliers` → `view`, `create`, `edit`, `deactivate`
- `procurement:requests` → `view`, `create`, `edit`, `submit`, `approve`, `reject`, `return`, `cancel`, `export` (draft/returned edits are scoped to the requester, buyer, or approver; submissions mirror into `asset_requests` and keep `/asset/approvals` synchronized; self-approval is audited with `self_approved: true`)
- `procurement:orders` → `view`, `create`, `edit`, `cancel`, `close` (PO issuance requires an approved PR; `edit` updates the nullable Finance reference & payment status; cancelling is blocked once any GRN exists)
- `procurement:receipts` → `view`, `create`, `post` (`post` posts accepted GRN lines directly into Fixed Assets or Inventory with row-level `FOR UPDATE` idempotency)

## 6. Shared Documents & Document Centre (v1.8.0 → v1.9.0, PRD §5.6, §9.2, §12.4, AC-19)

- `documents:files` → `view`, `upload`, `delete`
- **17 default policies across 8 active roles:**
  - `asset_manager`, `inventory_manager`, `procurement_officer`: `view`, `upload`, `delete` (3 each)
  - `storekeeper`, `department_head`, `department_staff`: `view`, `upload` (2 each)
  - `auditor`, `management_viewer`: `view` (1 each)
  - `super_admin`, `org_admin`, `finance_manager`, `accountant`, `finance_officer`, `cashier`, `finance_approver`: none (`0`, default-deny)
- **Object-level parent-entity authorization (AC-19):** Holding `documents:files:view` alone does not expose attachments from modules the user cannot access. Every hub query, download, upload, and delete also checks the linked record type's parent permission (`DocumentCatalog::ENTITY_VIEW_PERMISSIONS` / `ENTITY_WRITE_PERMISSIONS`). General (`unlinked`) files are accessible to any user with `documents:files:*`.
- **Audit retention lock:** Deleting an attachment linked to a `disposed` asset, an `approved` disposal request, or a `posted` goods receipt (GRN) is blocked server-side so historical evidence cannot be removed.
- **Totals:** `22` registered resources; `asset_manager` has `77` default policies; `procurement_officer` has `25` default policies.

## 7. Department Settings (v1.9.0 → v1.10.0, PRD §5.6, §7.2, §14, AST-03)

- `assets:settings` → `view`, `edit`
- **6 default policies across 5 active roles:**
  - `asset_manager`: `view`, `edit` (2)
  - `inventory_manager`, `department_head`, `auditor`, `management_viewer`: `view` (1 each, read-only)
  - `storekeeper`, `department_staff`, `procurement_officer`, `super_admin`, `org_admin`, `finance_*`: none (`0`)
- Persists strictly whitelisted organization identity, AST-03 transfer approval policy, maintenance approval defaults/enforcement, registration defaults, and dashboard low-stock alert flag in the shared `platform_settings` table. Locked platform governance rules (`OD-08`, `OD-15`, Ethiopian-only calendar, `ETB`) remain read-only. Every change writes an append-only `settings.updated` (`entity_type = 'setting'`) diff to `business_audit_events`.
- **Unified approvals inbox (`/asset/approvals`):** Accessible to callers holding `assets:approvals:view` or any module decision right (`inventory:adjustments:approve`, `inventory:stocktakes:approve`, `procurement:requests:approve`). Each queue and the sidebar badge only display items permitted for the signed-in caller; `storekeeper` and `procurement_officer` remain excluded (`403`).

## 8. Editable Numbering Configuration & Custody Certificates (v1.10.0 → v1.11.0, S-04, A-08)

- `assets:numbering` → `view`, `edit`
- **1 default policy added (`asset_manager` only):**
  - `asset_manager`: `assets:numbering:edit` (matches `assets:settings:edit`)
  - `auditor`, `procurement_officer`: retain `assets:numbering:view` (read-only)
  - All other roles (`storekeeper`, `department_head`, `department_staff`, `inventory_manager`, `management_viewer`, `super_admin`, `org_admin`, `finance_*`): none (`0`)
- Numbering updates run atomically inside an InnoDB `SELECT ... FOR UPDATE` transaction, allow only forward-only `next_number` changes, lock `prefix` permanently once a series has issued its first code (`last_issued_code IS NOT NULL` or `next_number > 1`), enforce case-insensitive prefix uniqueness across all series, and write diff-only `business_audit_events` rows (`entity_type = 'numbering_series'`).
- Printable Custody Handover Certificates (`/asset/custody/{id}/certificate`, `?format=label`, and `/asset/custody/{id}/qr.svg`) are gated by `assets:custody:view` and emit only completed `asset_custody_records` rows with opaque `QIDUS:CUSTODY:{reference_code}` QR payloads.


