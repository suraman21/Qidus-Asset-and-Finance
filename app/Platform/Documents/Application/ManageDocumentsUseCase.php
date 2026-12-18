<?php

declare(strict_types=1);

namespace App\Platform\Documents\Application;

use App\Platform\Audit\BusinessAuditWriter;
use App\Platform\Documents\Domain\DocumentCatalog;
use App\Platform\Documents\Domain\DocumentFileValidator;
use App\Platform\Documents\Domain\DocumentValidationException;
use App\Platform\Documents\Infrastructure\DocumentRepository;
use App\Platform\Numbering\SequenceNumberGenerator;
use App\Platform\Storage\FileStorageInterface;
use PDO;
use Throwable;

/**
 * Coordinates validated private document uploads, atomic storage + DB writes,
 * retention-guarded soft deletions, and append-only business audit events.
 */
final class ManageDocumentsUseCase
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly DocumentRepository $repository,
        private readonly FileStorageInterface $storage,
        private readonly DocumentFileValidator $validator,
        private readonly SequenceNumberGenerator $sequences,
        private readonly BusinessAuditWriter $audit,
    ) {
    }

    /**
     * Validates, stores privately, numbers (`DOC-000001`), and audits an uploaded file.
     *
     * @param array<string, mixed> $meta  Keys: entity_type, entity_id?, entity_code?, category?, title?, notes?
     * @return array<string, mixed> Hydrated stored document record
     */
    public function upload(
        string $tmpPath,
        string $clientFilename,
        array $meta,
        int $actorUserId,
        string $actorName,
    ): array {
        $errors = [];

        $entityType = trim((string) ($meta['entity_type'] ?? DocumentCatalog::TYPE_GENERAL));
        if (!DocumentCatalog::isValidEntityType($entityType)) {
            $errors['entity_type'] = 'Select a valid record type.';
        }

        $category = trim((string) ($meta['category'] ?? ''));
        if ($category === '') {
            $category = DocumentCatalog::defaultCategoryForType($entityType);
        } elseif (!DocumentCatalog::isValidCategory($category)) {
            $errors['category'] = 'Select a valid document category.';
        }

        $notes = trim((string) ($meta['notes'] ?? ''));
        if (mb_strlen($notes, 'UTF-8') > 500) {
            $errors['notes'] = 'Notes must be 500 characters or fewer.';
        }

        $rawTitle = trim((string) ($meta['title'] ?? ''));
        if (mb_strlen($rawTitle, 'UTF-8') > 180) {
            $errors['title'] = 'Document title must be 180 characters or fewer.';
        }

        $entityId = null;
        $entityCode = null;
        $module = DocumentCatalog::moduleForType($entityType);

        if (!isset($errors['entity_type']) && (DocumentCatalog::ENTITY_TYPES[$entityType]['requires_id'] ?? false)) {
            $rawId = isset($meta['entity_id']) ? (int) $meta['entity_id'] : 0;
            $rawCode = is_string($meta['entity_code'] ?? null) ? trim($meta['entity_code']) : '';
            if ($rawId < 1 && $rawCode === '') {
                $errors['entity_code'] = 'Enter the reference code of the linked record.';
            } else {
                $resolved = $this->repository->resolveEntity($entityType, $rawId > 0 ? $rawId : null, $rawCode !== '' ? $rawCode : null);
                if ($resolved === null) {
                    $errors['entity_code'] = 'Linked record was not found. Check the record type and reference code.';
                } else {
                    $entityId = $resolved['id'];
                    $entityCode = $resolved['code'];
                    $module = $resolved['module'];
                }
            }
        }

        if ($errors !== []) {
            throw new DocumentValidationException($errors);
        }

        $prepared = $this->validator->validateAndPrepare($tmpPath, $clientFilename);
        $storageKey = DocumentFileValidator::generateStorageKey($prepared['canonical_ext']);
        $title = $rawTitle !== '' ? $rawTitle : self::defaultTitle($prepared['original_filename']);
        $storedOnDisk = false;

        try {
            $storedBytes = $this->storage->putFromPath($prepared['source_path'], $storageKey);
            $storedOnDisk = true;

            $ownsTx = !$this->pdo->inTransaction();
            if ($ownsTx) {
                $this->pdo->beginTransaction();
            }
            try {
                [$docNumber] = $this->sequences->reserve('DOC', 1);
                $id = $this->repository->insert([
                    'document_number' => $docNumber,
                    'module' => $module,
                    'entity_type' => $entityType,
                    'entity_id' => $entityId,
                    'entity_code' => $entityCode,
                    'category' => $category,
                    'title' => $title,
                    'notes' => $notes !== '' ? $notes : null,
                    'original_filename' => $prepared['original_filename'],
                    'storage_disk' => $this->storage->diskName(),
                    'storage_key' => $storageKey,
                    'mime_type' => $prepared['mime_type'],
                    'extension' => $prepared['canonical_ext'],
                    'size_bytes' => $storedBytes,
                    'sha256' => $prepared['sha256'],
                    'is_image' => $prepared['is_image'],
                    'is_reencoded' => $prepared['is_reencoded'],
                    'uploaded_by_user_id' => $actorUserId > 0 ? $actorUserId : null,
                    'uploaded_by_name' => trim($actorName) !== '' ? trim($actorName) : 'System',
                ]);

                $targetLabel = $entityCode !== null ? $entityType . ' ' . $entityCode : 'Document Centre';
                $this->audit->record(
                    'documents',
                    $actorUserId > 0 ? $actorUserId : null,
                    $actorName,
                    'document.uploaded',
                    'document',
                    $id,
                    $docNumber,
                    sprintf('Uploaded "%s" (%s) to %s.', $title, DocumentCatalog::formatBytes($storedBytes), $targetLabel),
                    null,
                    [
                        'document_number' => $docNumber,
                        'module' => $module,
                        'entity_type' => $entityType,
                        'entity_id' => $entityId,
                        'entity_code' => $entityCode,
                        'category' => $category,
                        'original_filename' => $prepared['original_filename'],
                        'extension' => $prepared['canonical_ext'],
                        'size_bytes' => $storedBytes,
                        'sha256' => $prepared['sha256'],
                        'is_reencoded' => $prepared['is_reencoded'],
                    ],
                );

                if ($ownsTx) {
                    $this->pdo->commit();
                }
            } catch (Throwable $e) {
                if ($ownsTx && $this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                if ($storedOnDisk) {
                    $this->storage->delete($storageKey);
                }
                throw $e;
            }
        } finally {
            if ($prepared['cleanup_temp']) {
                @unlink($prepared['source_path']);
            }
        }

        $record = $this->repository->findById($id);
        if ($record === null) {
            throw new DocumentValidationException(['file' => 'Document was saved but could not be reloaded.']);
        }
        return $record;
    }

    /**
     * Soft-deletes a document (preserving DB metadata & audit trail) and removes
     * the private file bytes from disk unless PRD retention rules lock the parent record.
     *
     * @param array<string, mixed> $document
     */
    public function delete(array $document, ?string $reason, int $actorUserId, string $actorName): void
    {
        $id = (int) $document['id'];
        $entityType = (string) $document['entity_type'];
        $entityId = $document['entity_id'] !== null ? (int) $document['entity_id'] : null;

        if ($entityId !== null && $entityId > 0) {
            $resolved = $this->repository->resolveEntity($entityType, $entityId);
            if ($resolved !== null && $resolved['locked']) {
                throw new DocumentValidationException([
                    'document' => $resolved['lock_reason'] ?? 'This document is retained for audit history and cannot be deleted.',
                ]);
            }
        }

        $cleanReason = $reason !== null ? trim($reason) : '';
        if (mb_strlen($cleanReason, 'UTF-8') > 255) {
            throw new DocumentValidationException(['reason' => 'Deletion reason must be 255 characters or fewer.']);
        }

        $ownsTx = !$this->pdo->inTransaction();
        if ($ownsTx) {
            $this->pdo->beginTransaction();
        }
        try {
            $deleted = $this->repository->softDelete($id, $actorUserId, $actorName, $cleanReason !== '' ? $cleanReason : null);
            if (!$deleted) {
                throw new DocumentValidationException(['document' => 'Document was already deleted or not found.']);
            }

            $this->audit->record(
                'documents',
                $actorUserId > 0 ? $actorUserId : null,
                $actorName,
                'document.deleted',
                'document',
                $id,
                (string) $document['document_number'],
                sprintf('Deleted document "%s" (%s).', (string) $document['title'], (string) $document['document_number']),
                [
                    'document_number' => (string) $document['document_number'],
                    'entity_type' => $entityType,
                    'entity_id' => $entityId,
                    'entity_code' => $document['entity_code'],
                    'original_filename' => (string) $document['original_filename'],
                    'size_bytes' => (int) $document['size_bytes'],
                    'sha256' => (string) $document['sha256'],
                ],
                [
                    'deleted' => true,
                    'reason' => $cleanReason !== '' ? $cleanReason : null,
                ],
            );

            if ($ownsTx) {
                $this->pdo->commit();
            }
        } catch (Throwable $e) {
            if ($ownsTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }

        // Remove the stored file blob after commit to reclaim shared-hosting disk space.
        $storageKey = (string) ($document['storage_key'] ?? '');
        if ($storageKey !== '') {
            $this->storage->delete($storageKey);
        }
    }

    /**
     * Records an explicit (non-inline-preview) download in the append-only audit trail.
     *
     * @param array<string, mixed> $document
     */
    public function recordDownload(array $document, int $actorUserId, string $actorName): void
    {
        $this->audit->record(
            'documents',
            $actorUserId > 0 ? $actorUserId : null,
            $actorName,
            'document.downloaded',
            'document',
            (int) $document['id'],
            (string) $document['document_number'],
            sprintf('Downloaded "%s" (%s).', (string) $document['title'], (string) $document['original_filename']),
        );
    }

    private static function defaultTitle(string $originalFilename): string
    {
        $dot = mb_strrpos($originalFilename, '.', 0, 'UTF-8');
        $stem = ($dot !== false && $dot > 0) ? mb_substr($originalFilename, 0, $dot, 'UTF-8') : $originalFilename;
        $stem = trim(str_replace(['_', '-'], ' ', $stem));
        $stem = preg_replace('/\s+/u', ' ', $stem) ?? $stem;
        return mb_substr($stem !== '' ? $stem : $originalFilename, 0, 180, 'UTF-8');
    }
}
