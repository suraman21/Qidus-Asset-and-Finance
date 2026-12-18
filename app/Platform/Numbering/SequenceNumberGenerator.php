<?php

declare(strict_types=1);

namespace App\Platform\Numbering;

use InvalidArgumentException;
use PDO;
use RuntimeException;
use Throwable;

/**
 * Concurrency-safe, permanent, gap-free document and asset number generator.
 * Uses SELECT ... FOR UPDATE on asset_sequences inside the caller's InnoDB transaction.
 */
final class SequenceNumberGenerator
{
    public const array SERIES_METADATA = [
        'AST' => ['label' => 'Fixed Asset', 'module' => 'Fixed Assets', 'description' => 'Permanent asset register codes assigned on registration save.'],
        'CST' => ['label' => 'Custody Handover', 'module' => 'Fixed Assets', 'description' => 'Custody assignment and return handover certificates.'],
        'DSP' => ['label' => 'Asset Disposal Request', 'module' => 'Fixed Assets', 'description' => 'Disposal approval requests linked to fixed assets.'],
        'MNT' => ['label' => 'Maintenance Record', 'module' => 'Fixed Assets', 'description' => 'Preventive service and repair work records.'],
        'ITM' => ['label' => 'Inventory Item', 'module' => 'Inventory', 'description' => 'Permanent catalogue codes for consumable and reusable stock items.'],
        'RCV' => ['label' => 'Stock Receipt', 'module' => 'Inventory', 'description' => 'Goods receipt records adding stock into store locations.'],
        'ISS' => ['label' => 'Stock Issue', 'module' => 'Inventory', 'description' => 'Stock issue records allocating consumables or reusable items.'],
        'RTN' => ['label' => 'Stock Return', 'module' => 'Inventory', 'description' => 'Return records linked to previously issued reusable items.'],
        'ADJ' => ['label' => 'Stock Adjustment', 'module' => 'Inventory', 'description' => 'Controlled adjustment requests for loss, damage, expiry, or corrections.'],
        'STK' => ['label' => 'Physical Stocktake', 'module' => 'Inventory', 'description' => 'Location-based physical count sheets and discrepancy reconciliations.'],
        'SUP' => ['label' => 'Supplier', 'module' => 'Procurement', 'description' => 'Permanent codes for approved vendors and suppliers.'],
        'PR' => ['label' => 'Purchase Request', 'module' => 'Procurement', 'description' => 'Requisitions for fixed assets, inventory stock, or services awaiting approval.'],
        'PO' => ['label' => 'Purchase Order', 'module' => 'Procurement', 'description' => 'Formal purchase orders issued to suppliers from approved purchase requests.'],
        'GRN' => ['label' => 'Goods Received Note', 'module' => 'Procurement', 'description' => 'Receiving notes recording accepted, damaged, and missing deliveries against purchase orders.'],
        'DOC' => ['label' => 'Document Attachment', 'module' => 'Shared Platform', 'description' => 'Private uploaded attachments and supporting files stored in the Document Centre.'],
    ];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Reserves and returns $count consecutive formatted codes (e.g. ["AST-000001", "AST-000002"]).
     * Must be called inside a transaction when pairing with business inserts so rollback leaves no gaps.
     *
     * @return list<string>
     */
    public function reserve(string $seriesKey, int $count = 1): array
    {
        if ($count < 1 || $count > 500) {
            throw new InvalidArgumentException('Sequence reservation count must be between 1 and 500.');
        }
        $key = strtoupper(trim($seriesKey));
        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $stmt = $this->pdo->prepare(
                'SELECT prefix, digits, next_number FROM asset_sequences WHERE series_key = :series_key FOR UPDATE'
            );
            $stmt->execute([':series_key' => $key]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                throw new RuntimeException(sprintf('Numbering series "%s" is not configured.', $key));
            }

            $prefix = (string) $row['prefix'];
            $digits = max(4, min(12, (int) $row['digits']));
            $start = max(1, (int) $row['next_number']);
            $codes = [];
            for ($i = 0; $i < $count; $i++) {
                $codes[] = self::formatCode($prefix, $digits, $start + $i);
            }

            $nextNumber = $start + $count;
            $lastCode = $codes[$count - 1];
            $update = $this->pdo->prepare(
                'UPDATE asset_sequences
                    SET next_number = :next_number,
                        last_issued_code = :last_code,
                        last_issued_at = UTC_TIMESTAMP(6)
                  WHERE series_key = :series_key'
            );
            $update->execute([
                ':next_number' => $nextNumber,
                ':last_code' => $lastCode,
                ':series_key' => $key,
            ]);

            if ($startedTx) {
                $this->pdo->commit();
            }
            return $codes;
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Returns the next preview code without locking or advancing the counter. */
    public function peekNext(string $seriesKey): string
    {
        $stmt = $this->pdo->prepare(
            'SELECT prefix, digits, next_number FROM asset_sequences WHERE series_key = :series_key'
        );
        $stmt->execute([':series_key' => strtoupper(trim($seriesKey))]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return strtoupper(trim($seriesKey)) . '-000001';
        }
        return self::formatCode((string) $row['prefix'], (int) $row['digits'], (int) $row['next_number']);
    }

    /** @return list<string> */
    public function peekRange(string $seriesKey, int $count): array
    {
        $count = max(0, min(100, $count));
        if ($count === 0) {
            return [];
        }
        $stmt = $this->pdo->prepare(
            'SELECT prefix, digits, next_number FROM asset_sequences WHERE series_key = :series_key'
        );
        $stmt->execute([':series_key' => strtoupper(trim($seriesKey))]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $prefix = is_array($row) ? (string) $row['prefix'] : strtoupper(trim($seriesKey));
        $digits = is_array($row) ? (int) $row['digits'] : 6;
        $start = is_array($row) ? max(1, (int) $row['next_number']) : 1;
        $out = [];
        for ($i = 0; $i < $count; $i++) {
            $out[] = self::formatCode($prefix, $digits, $start + $i);
        }
        return $out;
    }

    /**
     * @return list<array{
     *     series_key: string,
     *     prefix: string,
     *     digits: int,
     *     next_number: int,
     *     next_code: string,
     *     last_issued_code: ?string,
     *     last_issued_at: ?string,
     *     updated_at: ?string,
     *     label: string,
     *     module: string,
     *     description: string
     * }>
     */
    public function listAll(): array
    {
        $rows = $this->pdo->query(
            'SELECT series_key, prefix, digits, next_number, last_issued_code, last_issued_at, updated_at
               FROM asset_sequences
              ORDER BY series_key ASC'
        )->fetchAll(PDO::FETCH_ASSOC);

        $out = [];
        foreach ($rows as $row) {
            $key = (string) $row['series_key'];
            $meta = self::SERIES_METADATA[$key] ?? [
                'label' => $key,
                'module' => 'Assets',
                'description' => 'Permanent sequential document series.',
            ];
            $prefix = (string) $row['prefix'];
            $digits = (int) $row['digits'];
            $next = (int) $row['next_number'];
            $out[] = [
                'series_key' => $key,
                'prefix' => $prefix,
                'digits' => $digits,
                'next_number' => $next,
                'next_code' => self::formatCode($prefix, $digits, $next),
                'last_issued_code' => $row['last_issued_code'] !== null ? (string) $row['last_issued_code'] : null,
                'last_issued_at' => $row['last_issued_at'] !== null ? (string) $row['last_issued_at'] : null,
                'updated_at' => $row['updated_at'] !== null ? (string) $row['updated_at'] : null,
                'label' => $meta['label'],
                'module' => $meta['module'],
                'description' => $meta['description'],
            ];
        }
        return $out;
    }

    public static function formatCode(string $prefix, int $digits, int $number): string
    {
        return sprintf('%s-%0' . max(4, min(12, $digits)) . 'd', $prefix, max(1, $number));
    }
}
