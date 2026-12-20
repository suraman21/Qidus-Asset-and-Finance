<?php

declare(strict_types=1);

namespace App\Platform\Settings\Domain;

/**
 * Strict domain whitelist, types, defaults, and validation rules for Asset & Inventory
 * department settings (`/asset/settings`, PRD §5.6, §7.2, §14, AST-03).
 *
 * Every declared key is actively wired into live application behavior (organization
 * identity on reports/printouts, AST-03 transfer approval routing, maintenance approval
 * policy, registration/custody defaults, and dashboard low-stock alerting).
 * Locked platform decisions (OD-08 audited self-approval, OD-15 PO-required receiving,
 * Ethiopian-only calendar, ETB currency) are intentionally read-only and NOT exposed here.
 */
final class DepartmentSettingsCatalog
{
    public const string KEY_ORG_NAME = 'org.name';
    public const string KEY_ORG_DEPARTMENT = 'org.department_name';
    public const string KEY_ORG_ADDRESS = 'org.address';
    public const string KEY_ORG_PHONE = 'org.phone';
    public const string KEY_ORG_EMAIL = 'org.email';

    public const string KEY_REQUIRE_TRANSFER_APPROVAL = 'assets.require_transfer_approval';
    public const string KEY_DEFAULT_MAINTENANCE_APPROVAL = 'assets.default_maintenance_approval';
    public const string KEY_ENFORCE_MAINTENANCE_APPROVAL = 'assets.enforce_maintenance_approval';

    public const string KEY_DEFAULT_CONDITION = 'assets.default_condition';
    public const string KEY_DEFAULT_USEFUL_LIFE_MONTHS = 'assets.default_useful_life_months';
    public const string KEY_DEFAULT_DEPRECIATION_METHOD = 'assets.default_depreciation_method';
    public const string KEY_LOW_STOCK_ALERT_ENABLED = 'inventory.low_stock_alert_enabled';

    /** @var list<string> Mirrors MaintenanceWorkflow::CONDITIONS without cross-layer import. */
    public const array CONDITIONS = ['New', 'Good', 'Fair', 'Worn', 'Damaged'];

    /** @var list<string> Mirrors assets.depreciation_method ENUM. */
    public const array DEPRECIATION_METHODS = ['straight_line', 'none'];

    /**
     * Whitelisted department settings definitions.
     *
     * @var array<string, array{
     *     field:string,
     *     module:string,
     *     type:string,
     *     default:string|int|bool,
     *     max_length?:int,
     *     min?:int,
     *     max?:int,
     *     options?:list<string>
     * }>
     */
    public const array DEFINITIONS = [
        self::KEY_ORG_NAME => [
            'field' => 'org_name',
            'module' => 'platform',
            'type' => 'string',
            'default' => '',
            'max_length' => 160,
        ],
        self::KEY_ORG_DEPARTMENT => [
            'field' => 'org_department_name',
            'module' => 'platform',
            'type' => 'string',
            'default' => '',
            'max_length' => 160,
        ],
        self::KEY_ORG_ADDRESS => [
            'field' => 'org_address',
            'module' => 'platform',
            'type' => 'string',
            'default' => '',
            'max_length' => 200,
        ],
        self::KEY_ORG_PHONE => [
            'field' => 'org_phone',
            'module' => 'platform',
            'type' => 'string',
            'default' => '',
            'max_length' => 60,
        ],
        self::KEY_ORG_EMAIL => [
            'field' => 'org_email',
            'module' => 'platform',
            'type' => 'email',
            'default' => '',
            'max_length' => 160,
        ],
        self::KEY_REQUIRE_TRANSFER_APPROVAL => [
            'field' => 'require_transfer_approval',
            'module' => 'assets',
            'type' => 'bool',
            'default' => false,
        ],
        self::KEY_DEFAULT_MAINTENANCE_APPROVAL => [
            'field' => 'default_maintenance_approval',
            'module' => 'assets',
            'type' => 'bool',
            'default' => true,
        ],
        self::KEY_ENFORCE_MAINTENANCE_APPROVAL => [
            'field' => 'enforce_maintenance_approval',
            'module' => 'assets',
            'type' => 'bool',
            'default' => false,
        ],
        self::KEY_DEFAULT_CONDITION => [
            'field' => 'default_condition',
            'module' => 'assets',
            'type' => 'enum',
            'default' => 'Good',
            'options' => self::CONDITIONS,
        ],
        self::KEY_DEFAULT_USEFUL_LIFE_MONTHS => [
            'field' => 'default_useful_life_months',
            'module' => 'assets',
            'type' => 'int',
            'default' => 60,
            'min' => 1,
            'max' => 1200,
        ],
        self::KEY_DEFAULT_DEPRECIATION_METHOD => [
            'field' => 'default_depreciation_method',
            'module' => 'assets',
            'type' => 'enum',
            'default' => 'straight_line',
            'options' => self::DEPRECIATION_METHODS,
        ],
        self::KEY_LOW_STOCK_ALERT_ENABLED => [
            'field' => 'low_stock_alert_enabled',
            'module' => 'inventory',
            'type' => 'bool',
            'default' => true,
        ],
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::DEFINITIONS);
    }

    /** @return list<string> Settings managed only from Super Administrator system settings. */
    public static function organizationIdentityKeys(): array
    {
        return [
            self::KEY_ORG_NAME,
            self::KEY_ORG_DEPARTMENT,
            self::KEY_ORG_ADDRESS,
            self::KEY_ORG_PHONE,
            self::KEY_ORG_EMAIL,
        ];
    }

    /** @return list<string> Operational asset/inventory settings; excludes organization identity. */
    public static function departmentKeys(): array
    {
        return array_values(array_diff(self::keys(), self::organizationIdentityKeys()));
    }

    /** @return array<string, string|int|bool> */
    public static function defaults(): array
    {
        $out = [];
        foreach (self::DEFINITIONS as $key => $def) {
            $out[$key] = $def['default'];
        }
        return $out;
    }

    public static function moduleFor(string $key): string
    {
        return self::DEFINITIONS[$key]['module'] ?? 'assets';
    }

    public static function serialize(string $key, mixed $value): ?string
    {
        $def = self::DEFINITIONS[$key] ?? null;
        if ($def === null) {
            return null;
        }
        return match ($def['type']) {
            'bool' => $value ? '1' : '0',
            'int' => (string) (int) $value,
            default => is_string($value) && trim($value) !== '' ? trim($value) : null,
        };
    }

    public static function deserialize(string $key, ?string $raw): string|int|bool
    {
        $def = self::DEFINITIONS[$key];
        if ($raw === null) {
            return $def['default'];
        }
        $trimmed = trim($raw);
        return match ($def['type']) {
            'bool' => $trimmed === '1' || strtolower($trimmed) === 'true',
            'int' => (preg_match('/\A\d+\z/', $trimmed) === 1
                && (int) $trimmed >= ($def['min'] ?? 0)
                && (int) $trimmed <= ($def['max'] ?? PHP_INT_MAX))
                ? (int) $trimmed
                : (int) $def['default'],
            'enum' => in_array($trimmed, $def['options'] ?? [], true) ? $trimmed : (string) $def['default'],
            default => mb_substr($trimmed, 0, $def['max_length'] ?? 200, 'UTF-8'),
        };
    }

    /**
     * Validates and normalizes submitted HTML POST form input (using `field` names).
     *
     * @param array<string, mixed> $input
     * @param ?list<string> $onlyKeys When supplied, ignores fields outside this settings boundary.
     * @return array{values:array<string, string|int|bool>, errors:array<string, string>}
     */
    public static function validateFormInput(array $input, ?array $onlyKeys = null): array
    {
        $keys = $onlyKeys ?? self::keys();
        $values = [];
        foreach ($keys as $key) {
            if (isset(self::DEFINITIONS[$key])) {
                $values[$key] = self::DEFINITIONS[$key]['default'];
            }
        }
        $errors = [];

        foreach ($keys as $key) {
            $def = self::DEFINITIONS[$key] ?? null;
            if ($def === null) {
                continue;
            }
            $field = $def['field'];
            $raw = $input[$field] ?? null;

            if ($def['type'] === 'bool') {
                $values[$key] = is_string($raw)
                    ? in_array(strtolower(trim($raw)), ['1', 'true', 'on', 'yes'], true)
                    : (is_bool($raw) ? $raw : (is_int($raw) && $raw === 1));
                continue;
            }

            if ($def['type'] === 'int') {
                $str = is_scalar($raw) ? trim((string) $raw) : '';
                $min = $def['min'] ?? 1;
                $max = $def['max'] ?? 1200;
                if ($str === '' || preg_match('/\A\d+\z/', $str) !== 1) {
                    $errors[$field] = 'Enter a whole number of months between 1 and 1,200.';
                    continue;
                }
                $num = (int) $str;
                if ($num < $min || $num > $max) {
                    $errors[$field] = 'Enter a whole number of months between 1 and 1,200.';
                    continue;
                }
                $values[$key] = $num;
                continue;
            }

            if ($def['type'] === 'enum') {
                $str = is_string($raw) ? trim($raw) : '';
                if (!in_array($str, $def['options'] ?? [], true)) {
                    $errors[$field] = $key === self::KEY_DEFAULT_CONDITION
                        ? 'Select a valid default asset condition.'
                        : 'Select a valid default depreciation method.';
                    continue;
                }
                $values[$key] = $str;
                continue;
            }

            $str = is_string($raw) ? trim((string) preg_replace('/[\r\n\t]+/u', ' ', $raw)) : '';
            $maxLen = $def['max_length'] ?? 160;
            if ($str !== '' && mb_strlen($str, 'UTF-8') > $maxLen) {
                $errors[$field] = self::lengthErrorFor($field);
                continue;
            }

            if ($def['type'] === 'email' && $str !== '' && filter_var($str, FILTER_VALIDATE_EMAIL) === false) {
                $errors[$field] = 'Enter a valid contact email address.';
                continue;
            }

            if ($key === self::KEY_ORG_PHONE && $str !== '' && preg_match('/\A[0-9+\-\s().\/]{5,60}\z/', $str) !== 1) {
                $errors[$field] = 'Enter a valid contact phone number (digits, spaces, +, -, or parentheses).';
                continue;
            }

            $values[$key] = $str;
        }

        // If maintenance approval is strictly enforced, keep the checkbox default checked for consistency.
        if (isset($values[self::KEY_ENFORCE_MAINTENANCE_APPROVAL])
            && !empty($values[self::KEY_ENFORCE_MAINTENANCE_APPROVAL])) {
            $values[self::KEY_DEFAULT_MAINTENANCE_APPROVAL] = true;
        }

        return ['values' => $values, 'errors' => $errors];
    }

    /**
     * Converts typed settings values into flat HTML form input keyed by `field`.
     *
     * @param array<string, string|int|bool> $values
     * @param ?list<string> $onlyKeys When supplied, returns only fields in that settings boundary.
     * @return array<string, string>
     */
    public static function toFormInput(array $values, ?array $onlyKeys = null): array
    {
        $out = [];
        foreach ($onlyKeys ?? self::keys() as $key) {
            $def = self::DEFINITIONS[$key] ?? null;
            if ($def === null) {
                continue;
            }
            $val = $values[$key] ?? $def['default'];
            $out[$def['field']] = match ($def['type']) {
                'bool' => $val ? '1' : '0',
                default => (string) $val,
            };
        }
        return $out;
    }

    private static function lengthErrorFor(string $field): string
    {
        return match ($field) {
            'org_name' => 'Organization name must be 160 characters or fewer.',
            'org_department_name' => 'Department name must be 160 characters or fewer.',
            'org_address' => 'Address must be 200 characters or fewer.',
            'org_phone' => 'Contact phone must be 60 characters or fewer.',
            'org_email' => 'Contact email must be 160 characters or fewer.',
            default => 'Value exceeds the allowed maximum length.',
        };
    }
}
