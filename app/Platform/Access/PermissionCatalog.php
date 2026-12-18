<?php

declare(strict_types=1);

namespace App\Platform\Access;

/**
 * Authoritative catalog of built-in PRD §4.1 roles, resource/action permissions
 * (PRD §4.4), technical-vs-business domain boundaries, and least-privilege
 * default policy grants for implemented features.
 *
 * Role names alone never grant access; Casbin evaluates explicit (p, role, res, act)
 * rows. This catalog is the single source of truth for validation, migrations,
 * installer seeding, upgrade routines, and the /admin/roles management screen.
 */
final class PermissionCatalog
{
    public const string SUPER_ADMIN_ROLE = 'super_admin';

    /**
     * All 14 built-in PRD §4.1 roles.
     * - scope: 'technical' | 'organization' | 'business'
     * - status: 'active' (has live screens/policies) | 'planned' (default-deny until module ships)
     *
     * @var array<string, array{scope:string, status:string, description:string}>
     */
    public const array BUILT_IN_ROLES = [
        'super_admin' => [
            'scope' => 'technical',
            'status' => 'active',
            'description' => 'Technical account, role-policy, and platform identity administration only',
        ],
        'org_admin' => [
            'scope' => 'organization',
            'status' => 'active',
            'description' => 'Organization administrator — manages organization setup once enabled; receives no automatic business permissions',
        ],
        'asset_manager' => [
            'scope' => 'business',
            'status' => 'active',
            'description' => 'Asset & Inventory department manager — dedicated Asset workspace only (no Finance or System Administration access)',
        ],
        'inventory_manager' => [
            'scope' => 'business',
            'status' => 'active',
            'description' => 'Controls inventory catalogue, unit conversions, stock movements, adjustments, and stocktaking',
        ],
        'storekeeper' => [
            'scope' => 'business',
            'status' => 'active',
            'description' => 'Receives, stores, issues, and returns inventory stock, records custody handovers, and counts stocktakes',
        ],
        'department_head' => [
            'scope' => 'business',
            'status' => 'active',
            'description' => 'Leads a department — reviews, approves, rejects, or cancels maintenance and disposal requests',
        ],
        'department_staff' => [
            'scope' => 'business',
            'status' => 'active',
            'description' => 'Department requester — views active assets and locations, and submits maintenance requests',
        ],
        'auditor' => [
            'scope' => 'business',
            'status' => 'active',
            'description' => 'Read-only reviewer of operational records, approvals, exports, and append-only audit trails',
        ],
        'management_viewer' => [
            'scope' => 'business',
            'status' => 'active',
            'description' => 'Read-only viewer of authorized dashboards, asset register, custody, maintenance, and approvals',
        ],
        'finance_manager' => [
            'scope' => 'business',
            'status' => 'planned',
            'description' => 'Leads Finance operations and supervises financial records (default-deny until Finance module ships)',
        ],
        'finance_officer' => [
            'scope' => 'business',
            'status' => 'planned',
            'description' => 'Records and manages income, expenses, and payments (default-deny until Finance module ships)',
        ],
        'cashier' => [
            'scope' => 'business',
            'status' => 'planned',
            'description' => 'Receives and pays funds and issues receipts or vouchers (default-deny until Finance module ships)',
        ],
        'finance_approver' => [
            'scope' => 'business',
            'status' => 'planned',
            'description' => 'Reviews, approves, or rejects financial requests within assigned limits (default-deny until Finance module ships)',
        ],
        'procurement_officer' => [
            'scope' => 'business',
            'status' => 'active',
            'description' => 'Coordinates suppliers, purchase requests, quotations, purchase orders, and goods receiving',
        ],
    ];

    /**
     * Canonical permission catalog grouped by module.
     *
     * @var array<string, array{domain:string, label_key:string, actions:list<string>}>
     */
    public const array RESOURCES = [
        // Technical / Platform Identity
        'platform:system:overview' => [
            'domain' => 'technical',
            'label_key' => 'admin.perm_res_overview',
            'actions' => ['view'],
        ],
        'platform:identity:accounts' => [
            'domain' => 'technical',
            'label_key' => 'admin.perm_res_accounts',
            'actions' => ['view', 'create', 'update', 'deactivate', 'reset'],
        ],
        'platform:identity:roles' => [
            'domain' => 'technical',
            'label_key' => 'admin.perm_res_roles',
            'actions' => ['view', 'create', 'assign'],
        ],

        // Fixed Assets & Operations (Business)
        'assets:dashboard' => [
            'domain' => 'business',
            'label_key' => 'admin.perm_res_assets_dashboard',
            'actions' => ['view'],
        ],
        'assets:register' => [
            'domain' => 'business',
            'label_key' => 'admin.perm_res_assets_register',
            'actions' => ['view', 'create', 'edit', 'export', 'transition', 'dispose_request'],
        ],
        'assets:audit' => [
            'domain' => 'business',
            'label_key' => 'admin.perm_res_assets_audit',
            'actions' => ['view'],
        ],
        'assets:locations' => [
            'domain' => 'business',
            'label_key' => 'admin.perm_res_assets_locations',
            'actions' => ['view', 'create', 'edit', 'deactivate'],
        ],
        'assets:categories' => [
            'domain' => 'business',
            'label_key' => 'admin.perm_res_assets_categories',
            'actions' => ['view', 'create', 'edit', 'deactivate'],
        ],
        'assets:custody' => [
            'domain' => 'business',
            'label_key' => 'admin.perm_res_assets_custody',
            'actions' => ['view', 'create', 'acknowledge'],
        ],
        'assets:maintenance' => [
            'domain' => 'business',
            'label_key' => 'admin.perm_res_assets_maintenance',
            'actions' => ['view', 'create', 'update', 'approve', 'cancel'],
        ],
        'assets:approvals' => [
            'domain' => 'business',
            'label_key' => 'admin.perm_res_assets_approvals',
            'actions' => ['view', 'approve', 'reject', 'cancel'],
        ],
        'assets:numbering' => [
            'domain' => 'business',
            'label_key' => 'admin.perm_res_assets_numbering',
            'actions' => ['view', 'edit'],
        ],
        'assets:settings' => [
            'domain' => 'business',
            'label_key' => 'admin.perm_res_assets_settings',
            'actions' => ['view', 'edit'],
        ],

        // Inventory & Consumables (Business — PRD §5.3)
        'inventory:items' => [
            'domain' => 'business',
            'label_key' => 'admin.perm_res_inventory_items',
            'actions' => ['view', 'create', 'edit', 'export', 'deactivate'],
        ],
        'inventory:movements' => [
            'domain' => 'business',
            'label_key' => 'admin.perm_res_inventory_movements',
            'actions' => ['view', 'receive', 'issue', 'return', 'acknowledge'],
        ],
        'inventory:adjustments' => [
            'domain' => 'business',
            'label_key' => 'admin.perm_res_inventory_adjustments',
            'actions' => ['view', 'create', 'approve', 'reject', 'cancel'],
        ],
        'inventory:stocktakes' => [
            'domain' => 'business',
            'label_key' => 'admin.perm_res_inventory_stocktakes',
            'actions' => ['view', 'create', 'count', 'submit', 'approve', 'cancel'],
        ],

        // Procurement (Business — PRD §5.4)
        'procurement:suppliers' => [
            'domain' => 'business',
            'label_key' => 'admin.perm_res_procurement_suppliers',
            'actions' => ['view', 'create', 'edit', 'deactivate'],
        ],
        'procurement:requests' => [
            'domain' => 'business',
            'label_key' => 'admin.perm_res_procurement_requests',
            'actions' => ['view', 'create', 'edit', 'submit', 'approve', 'reject', 'return', 'cancel', 'export'],
        ],
        'procurement:orders' => [
            'domain' => 'business',
            'label_key' => 'admin.perm_res_procurement_orders',
            'actions' => ['view', 'create', 'edit', 'cancel', 'close'],
        ],
        'procurement:receipts' => [
            'domain' => 'business',
            'label_key' => 'admin.perm_res_procurement_receipts',
            'actions' => ['view', 'create', 'post'],
        ],

        // Shared Documents & Document Centre (Business — PRD §5.6, §9.2, AC-19)
        'documents:files' => [
            'domain' => 'business',
            'label_key' => 'admin.perm_res_documents_files',
            'actions' => ['view', 'upload', 'delete'],
        ],
    ];

    /**
     * Least-privilege default Casbin policy pairs for each built-in role.
     *
     * @var array<string, list<array{0:string, 1:string}>>
     */
    public const array DEFAULT_POLICIES = [
        'super_admin' => [
            ['platform:system:overview', 'view'],
            ['platform:identity:accounts', 'view'],
            ['platform:identity:accounts', 'create'],
            ['platform:identity:accounts', 'update'],
            ['platform:identity:accounts', 'deactivate'],
            ['platform:identity:accounts', 'reset'],
            ['platform:identity:roles', 'view'],
            ['platform:identity:roles', 'create'],
            ['platform:identity:roles', 'assign'],
        ],
        'org_admin' => [],
        'asset_manager' => [
            ['assets:dashboard', 'view'],
            ['assets:register', 'view'],
            ['assets:register', 'create'],
            ['assets:register', 'edit'],
            ['assets:register', 'export'],
            ['assets:register', 'transition'],
            ['assets:register', 'dispose_request'],
            ['assets:audit', 'view'],
            ['assets:locations', 'view'],
            ['assets:locations', 'create'],
            ['assets:locations', 'edit'],
            ['assets:locations', 'deactivate'],
            ['assets:categories', 'view'],
            ['assets:categories', 'create'],
            ['assets:categories', 'edit'],
            ['assets:categories', 'deactivate'],
            ['assets:custody', 'view'],
            ['assets:custody', 'create'],
            ['assets:custody', 'acknowledge'],
            ['assets:maintenance', 'view'],
            ['assets:maintenance', 'create'],
            ['assets:maintenance', 'update'],
            ['assets:maintenance', 'approve'],
            ['assets:maintenance', 'cancel'],
            ['assets:approvals', 'view'],
            ['assets:approvals', 'approve'],
            ['assets:approvals', 'reject'],
            ['assets:approvals', 'cancel'],
            ['assets:numbering', 'view'],
            ['assets:numbering', 'edit'],
            ['assets:settings', 'view'],
            ['assets:settings', 'edit'],
            ['inventory:items', 'view'],
            ['inventory:items', 'create'],
            ['inventory:items', 'edit'],
            ['inventory:items', 'export'],
            ['inventory:items', 'deactivate'],
            ['inventory:movements', 'view'],
            ['inventory:movements', 'receive'],
            ['inventory:movements', 'issue'],
            ['inventory:movements', 'return'],
            ['inventory:movements', 'acknowledge'],
            ['inventory:adjustments', 'view'],
            ['inventory:adjustments', 'create'],
            ['inventory:adjustments', 'approve'],
            ['inventory:adjustments', 'reject'],
            ['inventory:adjustments', 'cancel'],
            ['inventory:stocktakes', 'view'],
            ['inventory:stocktakes', 'create'],
            ['inventory:stocktakes', 'count'],
            ['inventory:stocktakes', 'submit'],
            ['inventory:stocktakes', 'approve'],
            ['inventory:stocktakes', 'cancel'],
            ['procurement:suppliers', 'view'],
            ['procurement:suppliers', 'create'],
            ['procurement:suppliers', 'edit'],
            ['procurement:suppliers', 'deactivate'],
            ['procurement:requests', 'view'],
            ['procurement:requests', 'create'],
            ['procurement:requests', 'edit'],
            ['procurement:requests', 'submit'],
            ['procurement:requests', 'approve'],
            ['procurement:requests', 'reject'],
            ['procurement:requests', 'return'],
            ['procurement:requests', 'cancel'],
            ['procurement:requests', 'export'],
            ['procurement:orders', 'view'],
            ['procurement:orders', 'create'],
            ['procurement:orders', 'edit'],
            ['procurement:orders', 'cancel'],
            ['procurement:orders', 'close'],
            ['procurement:receipts', 'view'],
            ['procurement:receipts', 'create'],
            ['procurement:receipts', 'post'],
            ['documents:files', 'view'],
            ['documents:files', 'upload'],
            ['documents:files', 'delete'],
        ],
        'inventory_manager' => [
            ['assets:locations', 'view'],
            ['inventory:items', 'view'],
            ['inventory:items', 'create'],
            ['inventory:items', 'edit'],
            ['inventory:items', 'export'],
            ['inventory:items', 'deactivate'],
            ['inventory:movements', 'view'],
            ['inventory:movements', 'receive'],
            ['inventory:movements', 'issue'],
            ['inventory:movements', 'return'],
            ['inventory:movements', 'acknowledge'],
            ['inventory:adjustments', 'view'],
            ['inventory:adjustments', 'create'],
            ['inventory:adjustments', 'approve'],
            ['inventory:adjustments', 'reject'],
            ['inventory:adjustments', 'cancel'],
            ['inventory:stocktakes', 'view'],
            ['inventory:stocktakes', 'create'],
            ['inventory:stocktakes', 'count'],
            ['inventory:stocktakes', 'submit'],
            ['inventory:stocktakes', 'approve'],
            ['inventory:stocktakes', 'cancel'],
            ['procurement:suppliers', 'view'],
            ['procurement:requests', 'view'],
            ['procurement:requests', 'create'],
            ['procurement:requests', 'edit'],
            ['procurement:requests', 'submit'],
            ['procurement:orders', 'view'],
            ['procurement:receipts', 'view'],
            ['procurement:receipts', 'create'],
            ['procurement:receipts', 'post'],
            ['documents:files', 'view'],
            ['documents:files', 'upload'],
            ['documents:files', 'delete'],
            ['assets:settings', 'view'],
        ],
        'storekeeper' => [
            ['assets:register', 'view'],
            ['assets:locations', 'view'],
            ['assets:custody', 'view'],
            ['assets:custody', 'create'],
            ['assets:custody', 'acknowledge'],
            ['assets:maintenance', 'view'],
            ['assets:maintenance', 'create'],
            ['inventory:items', 'view'],
            ['inventory:items', 'create'],
            ['inventory:items', 'edit'],
            ['inventory:movements', 'view'],
            ['inventory:movements', 'receive'],
            ['inventory:movements', 'issue'],
            ['inventory:movements', 'return'],
            ['inventory:movements', 'acknowledge'],
            ['inventory:adjustments', 'view'],
            ['inventory:adjustments', 'create'],
            ['inventory:stocktakes', 'view'],
            ['inventory:stocktakes', 'create'],
            ['inventory:stocktakes', 'count'],
            ['inventory:stocktakes', 'submit'],
            ['procurement:requests', 'view'],
            ['procurement:requests', 'create'],
            ['procurement:requests', 'edit'],
            ['procurement:requests', 'submit'],
            ['procurement:orders', 'view'],
            ['procurement:receipts', 'view'],
            ['procurement:receipts', 'create'],
            ['procurement:receipts', 'post'],
            ['documents:files', 'view'],
            ['documents:files', 'upload'],
        ],
        'department_head' => [
            ['assets:dashboard', 'view'],
            ['assets:register', 'view'],
            ['assets:custody', 'view'],
            ['assets:maintenance', 'view'],
            ['assets:maintenance', 'create'],
            ['assets:maintenance', 'approve'],
            ['assets:maintenance', 'cancel'],
            ['assets:approvals', 'view'],
            ['assets:approvals', 'approve'],
            ['assets:approvals', 'reject'],
            ['assets:approvals', 'cancel'],
            ['inventory:items', 'view'],
            ['inventory:movements', 'view'],
            ['inventory:adjustments', 'view'],
            ['inventory:adjustments', 'approve'],
            ['inventory:adjustments', 'reject'],
            ['inventory:adjustments', 'cancel'],
            ['inventory:stocktakes', 'view'],
            ['inventory:stocktakes', 'approve'],
            ['inventory:stocktakes', 'cancel'],
            ['procurement:requests', 'view'],
            ['procurement:requests', 'create'],
            ['procurement:requests', 'edit'],
            ['procurement:requests', 'submit'],
            ['procurement:requests', 'approve'],
            ['procurement:requests', 'reject'],
            ['procurement:requests', 'return'],
            ['procurement:requests', 'cancel'],
            ['procurement:orders', 'view'],
            ['procurement:receipts', 'view'],
            ['documents:files', 'view'],
            ['documents:files', 'upload'],
            ['assets:settings', 'view'],
        ],
        'department_staff' => [
            ['assets:register', 'view'],
            ['assets:locations', 'view'],
            ['assets:maintenance', 'view'],
            ['assets:maintenance', 'create'],
            ['inventory:items', 'view'],
            ['procurement:requests', 'view'],
            ['procurement:requests', 'create'],
            ['procurement:requests', 'edit'],
            ['procurement:requests', 'submit'],
            ['documents:files', 'view'],
            ['documents:files', 'upload'],
        ],
        'auditor' => [
            ['assets:dashboard', 'view'],
            ['assets:register', 'view'],
            ['assets:register', 'export'],
            ['assets:audit', 'view'],
            ['assets:locations', 'view'],
            ['assets:categories', 'view'],
            ['assets:custody', 'view'],
            ['assets:maintenance', 'view'],
            ['assets:approvals', 'view'],
            ['assets:numbering', 'view'],
            ['inventory:items', 'view'],
            ['inventory:items', 'export'],
            ['inventory:movements', 'view'],
            ['inventory:adjustments', 'view'],
            ['inventory:stocktakes', 'view'],
            ['procurement:suppliers', 'view'],
            ['procurement:requests', 'view'],
            ['procurement:requests', 'export'],
            ['procurement:orders', 'view'],
            ['procurement:receipts', 'view'],
            ['documents:files', 'view'],
            ['assets:settings', 'view'],
        ],
        'management_viewer' => [
            ['assets:dashboard', 'view'],
            ['assets:register', 'view'],
            ['assets:locations', 'view'],
            ['assets:categories', 'view'],
            ['assets:custody', 'view'],
            ['assets:maintenance', 'view'],
            ['assets:approvals', 'view'],
            ['inventory:items', 'view'],
            ['inventory:movements', 'view'],
            ['inventory:adjustments', 'view'],
            ['inventory:stocktakes', 'view'],
            ['procurement:suppliers', 'view'],
            ['procurement:requests', 'view'],
            ['procurement:orders', 'view'],
            ['procurement:receipts', 'view'],
            ['documents:files', 'view'],
            ['assets:settings', 'view'],
        ],
        'finance_manager' => [],
        'finance_officer' => [],
        'cashier' => [],
        'finance_approver' => [],
        'procurement_officer' => [
            ['assets:locations', 'view'],
            ['assets:categories', 'view'],
            ['assets:numbering', 'view'],
            ['inventory:items', 'view'],
            ['procurement:suppliers', 'view'],
            ['procurement:suppliers', 'create'],
            ['procurement:suppliers', 'edit'],
            ['procurement:suppliers', 'deactivate'],
            ['procurement:requests', 'view'],
            ['procurement:requests', 'create'],
            ['procurement:requests', 'edit'],
            ['procurement:requests', 'submit'],
            ['procurement:requests', 'cancel'],
            ['procurement:requests', 'export'],
            ['procurement:orders', 'view'],
            ['procurement:orders', 'create'],
            ['procurement:orders', 'edit'],
            ['procurement:orders', 'cancel'],
            ['procurement:orders', 'close'],
            ['procurement:receipts', 'view'],
            ['procurement:receipts', 'create'],
            ['procurement:receipts', 'post'],
            ['documents:files', 'view'],
            ['documents:files', 'upload'],
            ['documents:files', 'delete'],
        ],
    ];

    /** @return list<string> */
    public static function reservedRoleNames(): array
    {
        return array_keys(self::BUILT_IN_ROLES);
    }

    public static function isReservedRole(string $name): bool
    {
        return isset(self::BUILT_IN_ROLES[$name]);
    }

    public static function isTechnicalRole(string $name): bool
    {
        return $name === self::SUPER_ADMIN_ROLE
            || (self::BUILT_IN_ROLES[$name]['scope'] ?? null) === 'technical';
    }

    public static function roleScope(string $name): string
    {
        return self::BUILT_IN_ROLES[$name]['scope'] ?? 'custom';
    }

    public static function roleStatus(string $name): string
    {
        return self::BUILT_IN_ROLES[$name]['status'] ?? 'active';
    }

    public static function isKnownPermission(string $resource, string $action): bool
    {
        $def = self::RESOURCES[$resource] ?? null;
        return $def !== null && in_array($action, $def['actions'], true);
    }

    public static function isTechnicalResource(string $resource): bool
    {
        if (isset(self::RESOURCES[$resource])) {
            return self::RESOURCES[$resource]['domain'] === 'technical';
        }
        return str_starts_with($resource, 'platform:');
    }

    public static function isBusinessResource(string $resource): bool
    {
        return !self::isTechnicalResource($resource);
    }

    /** @return list<array{0:string, 1:string}> */
    public static function defaultPoliciesForRole(string $role): array
    {
        return self::DEFAULT_POLICIES[$role] ?? [];
    }

    /** @return list<string> */
    public static function v150AddedRoleNames(): array
    {
        return array_values(array_filter(
            array_keys(self::BUILT_IN_ROLES),
            static fn (string $name): bool => $name !== 'super_admin' && $name !== 'asset_manager',
        ));
    }

    /** @return array<string, list<array{0:string, 1:string}>> */
    public static function v160InventoryPoliciesByRole(): array
    {
        $out = [];
        foreach (self::DEFAULT_POLICIES as $role => $policies) {
            if ($role === 'procurement_officer') {
                continue;
            }
            $inv = array_values(array_filter(
                $policies,
                static fn (array $pair): bool => str_starts_with($pair[0], 'inventory:'),
            ));
            if ($inv !== []) {
                $out[$role] = $inv;
            }
        }
        return $out;
    }

    /** @return array<string, list<array{0:string, 1:string}>> */
    public static function v170ProcurementPoliciesByRole(): array
    {
        $out = [];
        foreach (self::DEFAULT_POLICIES as $role => $policies) {
            if ($role === 'procurement_officer') {
                $out[$role] = array_values(array_filter(
                    $policies,
                    static fn (array $pair): bool => !str_starts_with($pair[0], 'documents:'),
                ));
                continue;
            }
            $proc = array_values(array_filter(
                $policies,
                static fn (array $pair): bool => str_starts_with($pair[0], 'procurement:'),
            ));
            if ($proc !== []) {
                $out[$role] = $proc;
            }
        }
        return $out;
    }

    /** @return array<string, list<array{0:string, 1:string}>> */
    public static function v190DocumentPoliciesByRole(): array
    {
        $out = [];
        foreach (self::DEFAULT_POLICIES as $role => $policies) {
            $docs = array_values(array_filter(
                $policies,
                static fn (array $pair): bool => str_starts_with($pair[0], 'documents:'),
            ));
            if ($docs !== []) {
                $out[$role] = $docs;
            }
        }
        return $out;
    }

    /** @return array<string, list<array{0:string, 1:string}>> */
    public static function v1100SettingsPoliciesByRole(): array
    {
        $out = [];
        foreach (self::DEFAULT_POLICIES as $role => $policies) {
            $settings = array_values(array_filter(
                $policies,
                static fn (array $pair): bool => $pair[0] === 'assets:settings',
            ));
            if ($settings !== []) {
                $out[$role] = $settings;
            }
        }
        return $out;
    }

    /** @return array<string, list<array{0:string, 1:string}>> */
    public static function v1110NumberingPoliciesByRole(): array
    {
        $out = [];
        foreach (self::DEFAULT_POLICIES as $role => $policies) {
            $numbering = array_values(array_filter(
                $policies,
                static fn (array $pair): bool => $pair[0] === 'assets:numbering' && $pair[1] === 'edit',
            ));
            if ($numbering !== []) {
                $out[$role] = $numbering;
            }
        }
        return $out;
    }

    /** @return array<string, array{domain:string, label_key:string, actions:list<string>}> */
    public static function resourcesByDomain(string $domain): array
    {
        return array_filter(
            self::RESOURCES,
            static fn (array $def): bool => $def['domain'] === $domain,
        );
    }
}
