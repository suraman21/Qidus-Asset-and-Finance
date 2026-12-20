<?php

declare(strict_types=1);

use App\Modules\Assets\Domain\AssetLabelTemplateDefinition;
use App\Platform\Access\PlatformPolicyUpgrader;
use Phinx\Migration\AbstractMigration;

/** Additive structured label-template store, distinct from physical stock profiles. */
final class CreateAssetLabelTemplates extends AbstractMigration
{
    public function up(): void
    {
        require_once dirname(__DIR__, 2) . '/app/Modules/Assets/Domain/AssetLabelTemplateDefinition.php';
        require_once dirname(__DIR__, 2) . '/app/Platform/Access/PlatformPolicyUpgrader.php';
        /** @var PDO $pdo */
        $pdo = $this->getAdapter()->getConnection();
        PlatformPolicyUpgrader::ensureAssetLabelTemplatesSchema($pdo);

        $seed = $pdo->prepare(
            "INSERT IGNORE INTO asset_label_templates
                (template_key, template_mode, template_name, definition_version, definition_json, row_version, status)
             VALUES (:template_key, :template_mode, :template_name, 1, :definition_json, 1, 'active')"
        );
        foreach ([
            ['standard_dual', AssetLabelTemplateDefinition::standardDualCode()],
            ['compact_qr', AssetLabelTemplateDefinition::compactQr()],
        ] as [$key, $candidate]) {
            $validated = AssetLabelTemplateDefinition::normalize($candidate);
            if ($validated['errors'] !== []) {
                throw new RuntimeException('Built-in label template failed validation: ' . implode('; ', $validated['errors']));
            }
            $definition = $validated['definition'];
            $seed->execute([
                ':template_key' => $key,
                ':template_mode' => $definition['mode'],
                ':template_name' => $definition['name'],
                ':definition_json' => json_encode($definition, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            ]);
        }

        if ($this->hasTable('installation_state')) {
            $pdo->exec("UPDATE installation_state SET schema_version = '1.15.0' WHERE id = 1");
        }
    }

    /** Keep administrator-edited templates on rollback; older code ignores the additive table. */
    public function down(): void
    {
        if ($this->hasTable('installation_state')) {
            $this->getAdapter()->getConnection()->exec("UPDATE installation_state SET schema_version = '1.14.0' WHERE id = 1");
        }
    }
}
