<?php

declare(strict_types=1);

namespace App\Platform\Settings\Domain;

/**
 * Immutable typed snapshot of Asset & Inventory department settings.
 */
final readonly class SettingsSnapshot
{
    /**
     * @param array<string, string|int|bool> $values
     * @param array<string, array{updated_at:?string, updated_by_name:?string}> $meta
     */
    public function __construct(
        public array $values,
        public array $meta = [],
        public ?string $lastUpdatedAt = null,
        public ?string $lastUpdatedBy = null,
    ) {
    }

    public static function defaults(): self
    {
        return new self(DepartmentSettingsCatalog::defaults());
    }

    public function orgName(): string
    {
        return (string) ($this->values[DepartmentSettingsCatalog::KEY_ORG_NAME] ?? '');
    }

    public function departmentName(): string
    {
        return (string) ($this->values[DepartmentSettingsCatalog::KEY_ORG_DEPARTMENT] ?? '');
    }

    public function orgAddress(): string
    {
        return (string) ($this->values[DepartmentSettingsCatalog::KEY_ORG_ADDRESS] ?? '');
    }

    public function orgPhone(): string
    {
        return (string) ($this->values[DepartmentSettingsCatalog::KEY_ORG_PHONE] ?? '');
    }

    public function orgEmail(): string
    {
        return (string) ($this->values[DepartmentSettingsCatalog::KEY_ORG_EMAIL] ?? '');
    }

    /** @return array{name:string, department:string, address:string, phone:string, email:string} */
    public function organizationIdentity(): array
    {
        return [
            'name' => $this->orgName(),
            'department' => $this->departmentName(),
            'address' => $this->orgAddress(),
            'phone' => $this->orgPhone(),
            'email' => $this->orgEmail(),
        ];
    }

    public function requireTransferApproval(): bool
    {
        return (bool) ($this->values[DepartmentSettingsCatalog::KEY_REQUIRE_TRANSFER_APPROVAL] ?? false);
    }

    public function defaultMaintenanceApproval(): bool
    {
        return (bool) ($this->values[DepartmentSettingsCatalog::KEY_DEFAULT_MAINTENANCE_APPROVAL] ?? true);
    }

    public function enforceMaintenanceApproval(): bool
    {
        return (bool) ($this->values[DepartmentSettingsCatalog::KEY_ENFORCE_MAINTENANCE_APPROVAL] ?? false);
    }

    public function defaultCondition(): string
    {
        return (string) ($this->values[DepartmentSettingsCatalog::KEY_DEFAULT_CONDITION] ?? 'Good');
    }

    public function defaultUsefulLifeMonths(): int
    {
        return (int) ($this->values[DepartmentSettingsCatalog::KEY_DEFAULT_USEFUL_LIFE_MONTHS] ?? 60);
    }

    public function defaultDepreciationMethod(): string
    {
        return (string) ($this->values[DepartmentSettingsCatalog::KEY_DEFAULT_DEPRECIATION_METHOD] ?? 'straight_line');
    }

    public function lowStockAlertEnabled(): bool
    {
        return (bool) ($this->values[DepartmentSettingsCatalog::KEY_LOW_STOCK_ALERT_ENABLED] ?? true);
    }
}
