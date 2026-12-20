<?php

declare(strict_types=1);

namespace App\Modules\Assets\Application\UseCases;

use App\Modules\Assets\Domain\AssetLabelTemplateDefinition;
use App\Modules\Assets\Domain\AssetValidationException;
use App\Modules\Assets\Infrastructure\Repositories\AssetLabelTemplateRepository;
use App\Platform\Audit\BusinessAuditWriter;
use PDO;
use PDOException;
use Throwable;

/** Transactional and audited editor operations for structured label templates. */
final class ManageAssetLabelTemplatesUseCase
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly AssetLabelTemplateRepository $templates,
        private readonly BusinessAuditWriter $audit,
    ) {
    }

    /** @param array<string,mixed> $definition */
    public function create(string $templateKey, array $definition, int $actorId, string $actorName): int
    {
        $key = trim($templateKey);
        if (preg_match('/\A[a-z][a-z0-9_]{2,63}\z/', $key) !== 1) {
            throw new AssetValidationException(['template_key' => 'Use a lowercase template key with letters, numbers and underscores.']);
        }
        if (in_array($key, ['standard_dual', 'compact_qr'], true)) {
            throw new AssetValidationException(['template_key' => 'This key is reserved for a built-in label template.']);
        }
        $validated = AssetLabelTemplateDefinition::normalize($definition);
        if ($validated['errors'] !== []) {
            throw new AssetValidationException($validated['errors']);
        }
        $definition = $validated['definition'];
        if ($this->templates->keyExists($key)) {
            throw new AssetValidationException(['template_key' => 'A template with this key already exists.']);
        }
        if ($this->templates->nameExists($definition['name'])) {
            throw new AssetValidationException(['name' => 'A template with this name already exists.']);
        }

        return $this->transaction(function () use ($key, $definition, $actorId, $actorName): int {
            try {
                $id = $this->templates->create($key, $definition['name'], $definition, $actorId);
            } catch (PDOException $e) {
                if ((string) $e->getCode() === '23000') {
                    throw new AssetValidationException(['template_key' => 'A template with this key or name already exists.']);
                }
                throw $e;
            }
            $this->audit->record(
                'assets', $actorId, $actorName, 'asset.label_template.created', 'asset_label_template', $id,
                $key, sprintf('Created label template %s.', $definition['name']), null,
                ['template_key' => $key, 'definition' => $definition],
            );
            return $id;
        });
    }

    /** @param array<string,mixed> $definition */
    public function update(int $id, int $expectedVersion, array $definition, int $actorId, string $actorName): int
    {
        return $this->transaction(function () use ($id, $expectedVersion, $definition, $actorId, $actorName): int {
            $before = $this->templates->find($id, true);
            if ($before === null || $before['status'] !== 'active') {
                throw new AssetValidationException(['template' => 'An active template was not found.']);
            }
            if ($expectedVersion < 1 || $expectedVersion !== $before['row_version']) {
                throw new AssetValidationException(['version' => 'This template changed in another session. Reload it before saving.']);
            }

            $validated = AssetLabelTemplateDefinition::normalize($definition);
            if ($validated['errors'] !== []) {
                throw new AssetValidationException($validated['errors']);
            }
            $after = $validated['definition'];
            if ($after['mode'] !== $before['template_mode']) {
                throw new AssetValidationException(['mode' => 'A saved template cannot change between Standard dual-code and Compact QR. Create a separate template instead.']);
            }
            if ($this->templates->nameExists($after['name'], $id)) {
                throw new AssetValidationException(['name' => 'A template with this name already exists.']);
            }

            try {
                $updated = $this->templates->update($id, $expectedVersion, $after['name'], $after, $actorId);
            } catch (PDOException $e) {
                if ((string) $e->getCode() === '23000') {
                    throw new AssetValidationException(['name' => 'A template with this name already exists.']);
                }
                throw $e;
            }
            if (!$updated) {
                throw new AssetValidationException(['version' => 'This template changed in another session. Reload it before saving.']);
            }
            $this->audit->record(
                'assets', $actorId, $actorName, 'asset.label_template.updated', 'asset_label_template', $id,
                (string) $before['template_key'], sprintf('Updated label template %s.', $after['name']),
                ['row_version' => $before['row_version'], 'definition' => $before['definition']],
                ['row_version' => $expectedVersion + 1, 'definition' => $after],
            );
            return $expectedVersion + 1;
        });
    }

    public function retire(int $id, int $actorId, string $actorName): void
    {
        $this->transaction(function () use ($id, $actorId, $actorName): void {
            $before = $this->templates->find($id, true);
            if ($before === null || $before['status'] !== 'active') {
                throw new AssetValidationException(['template' => 'An active template was not found.']);
            }
            if (in_array($before['template_key'], ['standard_dual', 'compact_qr'], true)) {
                throw new AssetValidationException(['template' => 'The built-in Standard dual-code and Compact QR templates must remain available.']);
            }
            if ($this->templates->activeCountForMode((string) $before['template_mode']) <= 1) {
                throw new AssetValidationException(['template' => 'Keep at least one active template for each template mode.']);
            }

            $this->templates->retire($id, $actorId);
            $this->audit->record(
                'assets', $actorId, $actorName, 'asset.label_template.retired', 'asset_label_template', $id,
                (string) $before['template_key'], sprintf('Retired label template %s.', $before['template_name']),
                ['status' => 'active', 'row_version' => $before['row_version']],
                ['status' => 'retired', 'row_version' => $before['row_version'] + 1],
            );
        });
    }

    private function transaction(callable $operation): mixed
    {
        $started = !$this->pdo->inTransaction();
        if ($started) {
            $this->pdo->beginTransaction();
        }
        try {
            $result = $operation();
            if ($started) {
                $this->pdo->commit();
            }
            return $result;
        } catch (Throwable $e) {
            if ($started && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}
