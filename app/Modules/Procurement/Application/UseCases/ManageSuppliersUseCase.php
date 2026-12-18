<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Application\UseCases;

use App\Modules\Procurement\Domain\ProcurementRules;
use App\Modules\Procurement\Domain\ProcurementValidationException;
use App\Modules\Procurement\Infrastructure\Repositories\SupplierRepository;
use App\Platform\Audit\BusinessAuditWriter;
use App\Platform\Numbering\SequenceNumberGenerator;
use PDO;
use Throwable;

/**
 * Creates, updates, and toggles active state for reusable Procurement suppliers (PRD §5.4).
 */
final class ManageSuppliersUseCase
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly SupplierRepository $suppliers,
        private readonly SequenceNumberGenerator $sequences,
        private readonly BusinessAuditWriter $audit,
    ) {
    }

    /**
     * @param array<string, mixed> $input
     * @return array{id:int, supplier_code:string, name:string}
     */
    public function create(array $input, int $actorUserId, string $actorName): array
    {
        $clean = $this->validate($input, null);
        return $this->inTransaction(function () use ($clean, $actorUserId, $actorName): array {
            if ($this->suppliers->nameExists($clean['name'])) {
                throw new ProcurementValidationException(['name' => 'A supplier with this name already exists.']);
            }
            $code = $this->sequences->reserve('SUP', 1)[0];
            $id = $this->suppliers->insert([
                ...$clean,
                'supplier_code' => $code,
                'created_by' => $actorUserId,
            ]);
            $this->audit->record(
                ProcurementRules::MODULE,
                $actorUserId,
                $actorName,
                'procurement.supplier.created',
                'procurement_supplier',
                $id,
                $code,
                sprintf('Created supplier %s (%s)', $clean['name'], $code),
                null,
                ['supplier_code' => $code, 'name' => $clean['name'], 'tin_number' => $clean['tin_number']],
            );
            return ['id' => $id, 'supplier_code' => $code, 'name' => $clean['name']];
        });
    }

    /**
     * @param array<string, mixed> $input
     * @return array{id:int, supplier_code:string, name:string}
     */
    public function update(int $id, array $input, int $actorUserId, string $actorName): array
    {
        if ($id < 1) {
            throw new ProcurementValidationException(['supplier' => 'Supplier was not found.']);
        }
        $clean = $this->validate($input, $id);
        return $this->inTransaction(function () use ($id, $clean, $actorUserId, $actorName): array {
            $existing = $this->suppliers->lockById($id);
            if ($existing === null) {
                throw new ProcurementValidationException(['supplier' => 'Supplier was not found.']);
            }
            if ($this->suppliers->nameExists($clean['name'], $id)) {
                throw new ProcurementValidationException(['name' => 'Another supplier already uses this name.']);
            }
            $this->suppliers->update($id, $clean);
            $code = (string) $existing['supplier_code'];
            $this->audit->record(
                ProcurementRules::MODULE,
                $actorUserId,
                $actorName,
                'procurement.supplier.updated',
                'procurement_supplier',
                $id,
                $code,
                sprintf('Updated supplier %s (%s)', $clean['name'], $code),
                ['name' => $existing['name'], 'phone' => $existing['phone'], 'email' => $existing['email']],
                ['name' => $clean['name'], 'phone' => $clean['phone'], 'email' => $clean['email']],
            );
            return ['id' => $id, 'supplier_code' => $code, 'name' => $clean['name']];
        });
    }

    /** @return array{id:int, supplier_code:string, name:string, is_active:bool} */
    public function setActive(int $id, bool $active, int $actorUserId, string $actorName): array
    {
        return $this->inTransaction(function () use ($id, $active, $actorUserId, $actorName): array {
            $existing = $this->suppliers->lockById($id);
            if ($existing === null) {
                throw new ProcurementValidationException(['supplier' => 'Supplier was not found.']);
            }
            if (!$active && $this->suppliers->hasOpenOrders($id)) {
                throw new ProcurementValidationException([
                    'supplier' => 'Cannot deactivate this supplier while open purchase orders remain active.',
                ]);
            }
            $this->suppliers->setActive($id, $active);
            $code = (string) $existing['supplier_code'];
            $this->audit->record(
                ProcurementRules::MODULE,
                $actorUserId,
                $actorName,
                $active ? 'procurement.supplier.reactivated' : 'procurement.supplier.deactivated',
                'procurement_supplier',
                $id,
                $code,
                sprintf('%s supplier %s (%s)', $active ? 'Reactivated' : 'Deactivated', (string) $existing['name'], $code),
                ['is_active' => (bool) $existing['is_active']],
                ['is_active' => $active],
            );
            return ['id' => $id, 'supplier_code' => $code, 'name' => (string) $existing['name'], 'is_active' => $active];
        });
    }

    /**
     * @param array<string, mixed> $input
     * @return array{name:string, contact_person:?string, phone:?string, email:?string, tin_number:?string, address:?string, notes:?string}
     */
    private function validate(array $input, ?int $ignoreId): array
    {
        $errors = [];
        $name = trim((string) ($input['name'] ?? ''));
        if ($name === '' || mb_strlen($name, 'UTF-8') < 2 || mb_strlen($name, 'UTF-8') > 180) {
            $errors['name'] = 'Supplier name must be between 2 and 180 characters.';
        } elseif ($this->suppliers->nameExists($name, $ignoreId)) {
            $errors['name'] = 'A supplier with this name already exists.';
        }

        $email = ProcurementRules::cleanOptional((string) ($input['email'] ?? ''), 160);
        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Enter a valid email address or leave it blank.';
        }

        if ($errors !== []) {
            throw new ProcurementValidationException($errors);
        }

        return [
            'name' => $name,
            'contact_person' => ProcurementRules::cleanOptional((string) ($input['contact_person'] ?? ''), 160),
            'phone' => ProcurementRules::cleanOptional((string) ($input['phone'] ?? ''), 60),
            'email' => $email,
            'tin_number' => ProcurementRules::cleanOptional((string) ($input['tin_number'] ?? ''), 60),
            'address' => ProcurementRules::cleanOptional((string) ($input['address'] ?? ''), 255),
            'notes' => ProcurementRules::cleanOptional((string) ($input['notes'] ?? ''), 2000),
        ];
    }

    /**
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    private function inTransaction(callable $fn): mixed
    {
        $started = !$this->pdo->inTransaction();
        if ($started) {
            $this->pdo->beginTransaction();
        }
        try {
            $res = $fn();
            if ($started) {
                $this->pdo->commit();
            }
            return $res;
        } catch (Throwable $e) {
            if ($started && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }
}
