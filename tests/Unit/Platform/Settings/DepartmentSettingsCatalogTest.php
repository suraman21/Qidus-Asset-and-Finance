<?php

declare(strict_types=1);

namespace App\Tests\Unit\Platform\Settings;

use App\Modules\Assets\Domain\MaintenanceWorkflow;
use App\Platform\Settings\Domain\DepartmentSettingsCatalog;
use App\Platform\Settings\Domain\SettingsSnapshot;
use PHPUnit\Framework\TestCase;

final class DepartmentSettingsCatalogTest extends TestCase
{
    public function testDefaultsAndConditionsMatchDomainContracts(): void
    {
        self::assertSame(MaintenanceWorkflow::CONDITIONS, DepartmentSettingsCatalog::CONDITIONS);
        $snap = SettingsSnapshot::defaults();

        self::assertSame('', $snap->orgName());
        self::assertSame('', $snap->departmentName());
        self::assertFalse($snap->requireTransferApproval());
        self::assertTrue($snap->defaultMaintenanceApproval());
        self::assertFalse($snap->enforceMaintenanceApproval());
        self::assertSame('Good', $snap->defaultCondition());
        self::assertSame(60, $snap->defaultUsefulLifeMonths());
        self::assertSame('straight_line', $snap->defaultDepreciationMethod());
        self::assertTrue($snap->lowStockAlertEnabled());
    }

    public function testValidateFormInputNormalizesValidValuesAndIgnoresUnknownKeys(): void
    {
        $res = DepartmentSettingsCatalog::validateFormInput([
            'org_name' => "  Qidus\tHoldings\nPLC  ",
            'org_department_name' => ' Asset & Inventory ',
            'org_address' => 'Bole Sub-City, Addis Ababa',
            'org_phone' => '+251 11 555 0100',
            'org_email' => 'assets@qidus.example',
            'require_transfer_approval' => '1',
            'default_maintenance_approval' => '0',
            'enforce_maintenance_approval' => '1',
            'default_condition' => 'Fair',
            'default_useful_life_months' => '84',
            'default_depreciation_method' => 'none',
            'low_stock_alert_enabled' => '0',
            'injected_secret_key' => 'evil',
        ]);

        self::assertSame([], $res['errors']);
        self::assertCount(count(DepartmentSettingsCatalog::DEFINITIONS), $res['values']);
        self::assertArrayNotHasKey('injected_secret_key', $res['values']);
        self::assertSame('Qidus Holdings PLC', $res['values'][DepartmentSettingsCatalog::KEY_ORG_NAME]);
        self::assertTrue($res['values'][DepartmentSettingsCatalog::KEY_REQUIRE_TRANSFER_APPROVAL]);
        // Enforcing maintenance approval forces default_maintenance_approval on for consistency.
        self::assertTrue($res['values'][DepartmentSettingsCatalog::KEY_DEFAULT_MAINTENANCE_APPROVAL]);
        self::assertTrue($res['values'][DepartmentSettingsCatalog::KEY_ENFORCE_MAINTENANCE_APPROVAL]);
        self::assertSame('Fair', $res['values'][DepartmentSettingsCatalog::KEY_DEFAULT_CONDITION]);
        self::assertSame(84, $res['values'][DepartmentSettingsCatalog::KEY_DEFAULT_USEFUL_LIFE_MONTHS]);
        self::assertSame('none', $res['values'][DepartmentSettingsCatalog::KEY_DEFAULT_DEPRECIATION_METHOD]);
        self::assertFalse($res['values'][DepartmentSettingsCatalog::KEY_LOW_STOCK_ALERT_ENABLED]);

        $form = DepartmentSettingsCatalog::toFormInput($res['values']);
        self::assertSame('1', $form['require_transfer_approval']);
        self::assertSame('0', $form['low_stock_alert_enabled']);
        self::assertSame('84', $form['default_useful_life_months']);
    }

    public function testDepartmentSettingsSubsetExcludesOrganizationIdentityFields(): void
    {
        $res = DepartmentSettingsCatalog::validateFormInput([
            'org_name' => 'Unauthorized Change',
            'org_department_name' => 'Unauthorized Department',
            'require_transfer_approval' => '1',
            'default_condition' => 'Good',
            'default_useful_life_months' => '60',
            'default_depreciation_method' => 'straight_line',
        ], DepartmentSettingsCatalog::departmentKeys());

        self::assertSame([], $res['errors']);
        self::assertArrayNotHasKey(DepartmentSettingsCatalog::KEY_ORG_NAME, $res['values']);
        self::assertArrayNotHasKey(DepartmentSettingsCatalog::KEY_ORG_DEPARTMENT, $res['values']);
        self::assertSame('1', DepartmentSettingsCatalog::toFormInput(
            $res['values'],
            DepartmentSettingsCatalog::departmentKeys(),
        )['require_transfer_approval']);
    }

    public function testValidateFormInputRejectsInvalidInputs(): void
    {
        $res = DepartmentSettingsCatalog::validateFormInput([
            'org_name' => str_repeat('A', 161),
            'org_phone' => '12',
            'org_email' => 'not-an-email',
            'default_condition' => 'Poor',
            'default_useful_life_months' => '0',
            'default_depreciation_method' => 'declining',
        ]);

        self::assertArrayHasKey('org_name', $res['errors']);
        self::assertArrayHasKey('org_phone', $res['errors']);
        self::assertArrayHasKey('org_email', $res['errors']);
        self::assertArrayHasKey('default_condition', $res['errors']);
        self::assertArrayHasKey('default_useful_life_months', $res['errors']);
        self::assertArrayHasKey('default_depreciation_method', $res['errors']);
    }

    public function testDeserializeFallsBackSafelyOnCorruptDatabaseValues(): void
    {
        self::assertSame(60, DepartmentSettingsCatalog::deserialize(DepartmentSettingsCatalog::KEY_DEFAULT_USEFUL_LIFE_MONTHS, '99999'));
        self::assertSame(60, DepartmentSettingsCatalog::deserialize(DepartmentSettingsCatalog::KEY_DEFAULT_USEFUL_LIFE_MONTHS, 'abc'));
        self::assertSame('Good', DepartmentSettingsCatalog::deserialize(DepartmentSettingsCatalog::KEY_DEFAULT_CONDITION, 'Broken'));
        self::assertSame('straight_line', DepartmentSettingsCatalog::deserialize(DepartmentSettingsCatalog::KEY_DEFAULT_DEPRECIATION_METHOD, 'invalid'));
        self::assertTrue(DepartmentSettingsCatalog::deserialize(DepartmentSettingsCatalog::KEY_REQUIRE_TRANSFER_APPROVAL, '1'));
        self::assertFalse(DepartmentSettingsCatalog::deserialize(DepartmentSettingsCatalog::KEY_REQUIRE_TRANSFER_APPROVAL, '0'));
        self::assertNull(DepartmentSettingsCatalog::serialize(DepartmentSettingsCatalog::KEY_ORG_NAME, '   '));
        self::assertSame('1', DepartmentSettingsCatalog::serialize(DepartmentSettingsCatalog::KEY_REQUIRE_TRANSFER_APPROVAL, true));
    }
}
