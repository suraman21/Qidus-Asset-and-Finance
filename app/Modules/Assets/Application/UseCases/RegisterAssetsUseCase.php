<?php

declare(strict_types=1);

namespace App\Modules\Assets\Application\UseCases;

use App\Modules\Assets\Domain\AssetStatusWorkflow;
use App\Modules\Assets\Domain\AssetValidationException;
use App\Modules\Assets\Infrastructure\Repositories\AssetCategoryRepository;
use App\Modules\Assets\Infrastructure\Repositories\AssetLocationRepository;
use App\Platform\Audit\BusinessAuditWriter;
use App\Platform\Calendar\EthiopianDate;
use App\Platform\Money\EtbMoney;
use App\Platform\Numbering\SequenceNumberGenerator;
use InvalidArgumentException;
use PDO;
use Throwable;

/**
 * Registers one or more fixed assets in a single atomic transaction (A-03).
 * Expands quantity lines into individual serialized assets with gap-free AST-XXXXXX numbers.
 */
final class RegisterAssetsUseCase
{
    public const int MAX_LINES = 15;
    public const int MAX_QTY_PER_LINE = 50;
    public const int MAX_TOTAL_ASSETS = 100;

    public function __construct(
        private readonly PDO $pdo,
        private readonly AssetCategoryRepository $categories,
        private readonly AssetLocationRepository $locations,
        private readonly SequenceNumberGenerator $sequences,
        private readonly BusinessAuditWriter $audit,
    ) {
    }

    /**
     * @param array<string, mixed> $input
     * @return list<array{id:int, asset_number:string, name:string}>
     */
    public function execute(array $input, int $actorUserId, string $actorName): array
    {
        $errors = [];

        $categoryId = (int) ($input['category_id'] ?? 0);
        $category = $categoryId > 0 ? $this->categories->find($categoryId) : null;
        if ($category === null || !$category['is_active']) {
            $errors['category_id'] = 'Select an active asset category.';
        }

        $defaultLocationId = (int) ($input['default_location_id'] ?? 0);
        $validLocationIds = [];
        foreach ($this->locations->listAll(true) as $loc) {
            $validLocationIds[$loc['id']] = true;
        }
        if ($defaultLocationId > 0 && !isset($validLocationIds[$defaultLocationId])) {
            $errors['default_location_id'] = 'Selected default location is invalid or inactive.';
        }

        $sourceType = (string) ($input['source_type'] ?? 'manual');
        if (!in_array($sourceType, ['manual', 'expense', 'purchase'], true)) {
            $sourceType = 'manual';
        }
        $sourceReference = self::cleanOptional((string) ($input['source_reference'] ?? ''), 40);
        $supplierName = self::cleanOptional((string) ($input['supplier_name'] ?? ''), 160);
        $conditionLabel = self::cleanOptional((string) ($input['condition_label'] ?? 'Good'), 60) ?? 'Good';
        $notes = self::cleanOptional((string) ($input['notes'] ?? ''), 2000);
        $isLegacy = !empty($input['is_legacy']);

        $acqDateRaw = trim((string) ($input['acquisition_date_ec'] ?? ''));
        $acqDate = null;
        if ($acqDateRaw === '') {
            $errors['acquisition_date_ec'] = 'Acquisition date (Ethiopian calendar, DD/MM/YYYY) is required.';
        } else {
            try {
                $acqDate = EthiopianDate::parse($acqDateRaw);
            } catch (InvalidArgumentException $e) {
                $errors['acquisition_date_ec'] = $e->getMessage();
            }
        }

        $warrantyRaw = trim((string) ($input['warranty_expiry_ec'] ?? ''));
        $warrantyStored = null;
        if ($warrantyRaw !== '') {
            try {
                $warrantyStored = EthiopianDate::parse($warrantyRaw)->formatStorage();
            } catch (InvalidArgumentException $e) {
                $errors['warranty_expiry_ec'] = 'Warranty expiry: ' . $e->getMessage();
            }
        }

        $depMethod = (string) ($input['depreciation_method'] ?? 'straight_line');
        if (!in_array($depMethod, ['straight_line', 'none'], true)) {
            $depMethod = 'straight_line';
        }

        $usefulLifeMonths = null;
        $lifeRaw = trim((string) ($input['useful_life_months'] ?? ''));
        if ($depMethod === 'straight_line') {
            if ($lifeRaw === '') {
                $usefulLifeMonths = $category['default_useful_life_months'] ?? null;
                if ($usefulLifeMonths === null || $usefulLifeMonths < 1) {
                    $errors['useful_life_months'] = 'Enter useful life in months (e.g. 60 for 5 years), or choose "No depreciation".';
                }
            } elseif (preg_match('/^\d+$/', $lifeRaw) !== 1 || (int) $lifeRaw < 1 || (int) $lifeRaw > 1200) {
                $errors['useful_life_months'] = 'Useful life must be between 1 and 1,200 months.';
            } else {
                $usefulLifeMonths = (int) $lifeRaw;
            }
        }

        $residualCents = 0;
        $residualRaw = trim((string) ($input['residual_value'] ?? ''));
        if ($residualRaw !== '') {
            try {
                $residualCents = EtbMoney::parse($residualRaw)->minorUnits();
            } catch (InvalidArgumentException $e) {
                $errors['residual_value'] = 'Residual value: ' . $e->getMessage();
            }
        }

        $openingAccCents = 0;
        $openingRaw = trim((string) ($input['opening_accumulated_depreciation'] ?? ''));
        if ($openingRaw !== '') {
            try {
                $openingAccCents = EtbMoney::parse($openingRaw)->minorUnits();
            } catch (InvalidArgumentException $e) {
                $errors['opening_accumulated_depreciation'] = 'Opening accumulated depreciation: ' . $e->getMessage();
            }
        }

        // Parse lines array
        $rawLines = is_array($input['lines'] ?? null) ? array_values($input['lines']) : [];
        if ($rawLines === []) {
            $errors['lines'] = 'Add at least one asset line.';
        } elseif (count($rawLines) > self::MAX_LINES) {
            $errors['lines'] = sprintf('You can register up to %d lines per submission.', self::MAX_LINES);
        }

        $parsedLines = [];
        $totalAssets = 0;
        foreach ($rawLines as $idx => $line) {
            if (!is_array($line)) {
                continue;
            }
            $n = $idx + 1;
            $name = trim((string) ($line['name'] ?? ''));
            if ($name === '' || mb_strlen($name, 'UTF-8') > 180) {
                $errors["line_{$idx}_name"] = "Line {$n}: Asset name is required (max 180 characters).";
            }

            $qtyRaw = trim((string) ($line['qty'] ?? '1'));
            if (preg_match('/^\d+$/', $qtyRaw) !== 1 || (int) $qtyRaw < 1 || (int) $qtyRaw > self::MAX_QTY_PER_LINE) {
                $errors["line_{$idx}_qty"] = sprintf('Line %d: Quantity must be between 1 and %d.', $n, self::MAX_QTY_PER_LINE);
                $qty = 1;
            } else {
                $qty = (int) $qtyRaw;
            }
            $totalAssets += $qty;

            $costRaw = trim((string) ($line['unit_cost'] ?? ''));
            $costCents = 0;
            try {
                $costCents = EtbMoney::parse($costRaw)->minorUnits();
            } catch (InvalidArgumentException $e) {
                $errors["line_{$idx}_unit_cost"] = "Line {$n}: Unit cost — " . $e->getMessage();
            }

            if ($residualCents > $costCents && $costCents >= 0) {
                $errors["line_{$idx}_unit_cost"] = "Line {$n}: Unit cost cannot be lower than the residual value.";
            }
            if ($openingAccCents > $costCents && $costCents >= 0) {
                $errors['opening_accumulated_depreciation'] = "Opening accumulated depreciation cannot exceed Line {$n}'s unit cost.";
            }

            $lineLocId = (int) ($line['location_id'] ?? 0);
            if ($lineLocId <= 0) {
                $lineLocId = $defaultLocationId > 0 ? $defaultLocationId : 0;
            } elseif (!isset($validLocationIds[$lineLocId])) {
                $errors["line_{$idx}_location"] = "Line {$n}: Selected location is invalid or inactive.";
            }

            $serial = self::cleanOptional((string) ($line['serial_number'] ?? ''), 120);
            if ($serial !== null && $qty > 1) {
                $errors["line_{$idx}_serial"] = "Line {$n}: Enter a serial number only when quantity is 1 (so each unit stays unique).";
            }

            $parsedLines[] = [
                'name' => $name,
                'description' => self::cleanOptional((string) ($line['description'] ?? ''), 500),
                'qty' => $qty,
                'cost_cents' => $costCents,
                'location_id' => $lineLocId > 0 ? $lineLocId : null,
                'custodian_name' => self::cleanOptional((string) ($line['custodian_name'] ?? ''), 160),
                'serial_number' => $serial,
                'brand' => self::cleanOptional((string) ($line['brand'] ?? ''), 120),
                'model' => self::cleanOptional((string) ($line['model'] ?? ''), 120),
            ];
        }

        if ($totalAssets < 1) {
            $errors['lines'] = 'Add at least one asset line with quantity 1 or more.';
        } elseif ($totalAssets > self::MAX_TOTAL_ASSETS) {
            $errors['lines'] = sprintf('A single registration can issue at most %d assets (currently %d).', self::MAX_TOTAL_ASSETS, $totalAssets);
        }

        if ($errors !== []) {
            throw new AssetValidationException($errors);
        }

        assert($acqDate instanceof EthiopianDate);

        $startedTx = !$this->pdo->inTransaction();
        if ($startedTx) {
            $this->pdo->beginTransaction();
        }

        try {
            $codes = $this->sequences->reserve('AST', $totalAssets);
            $codeIndex = 0;
            $created = [];

            $insertAsset = $this->pdo->prepare(
                'INSERT INTO assets (
                    asset_number, name, description, category_id, location_id, custodian_name,
                    serial_number, brand, model, supplier_name,
                    status, condition_label,
                    acquisition_date_ec, acquisition_year, acquisition_month, acquisition_day,
                    warranty_expiry_ec, depreciation_method,
                    acquisition_cost_cents, accumulated_depreciation_cents, residual_value_cents,
                    useful_life_months, source_type, source_reference, is_legacy, notes, created_by
                 ) VALUES (
                    :asset_number, :name, :description, :category_id, :location_id, :custodian_name,
                    :serial_number, :brand, :model, :supplier_name,
                    :status, :condition_label,
                    :acq_ec, :acq_y, :acq_m, :acq_d,
                    :warranty_ec, :dep_method,
                    :cost_cents, :acc_cents, :res_cents,
                    :life_months, :source_type, :source_ref, :is_legacy, :notes, :created_by
                 )'
            );

            $insertEvent = $this->pdo->prepare(
                'INSERT INTO asset_events (
                    asset_id, asset_number, event_type, title, reference_code,
                    actor_user_id, actor_name, amount_cents, occurred_at
                 ) VALUES (
                    :asset_id, :asset_number, :event_type, :title, :reference_code,
                    :actor_user_id, :actor_name, :amount_cents, UTC_TIMESTAMP(6)
                 )'
            );

            foreach ($parsedLines as $line) {
                for ($i = 1; $i <= $line['qty']; $i++) {
                    $code = $codes[$codeIndex++];
                    $itemName = $line['qty'] > 1 ? sprintf('%s (#%d)', $line['name'], $i) : $line['name'];

                    $insertAsset->execute([
                        ':asset_number' => $code,
                        ':name' => mb_substr($itemName, 0, 180, 'UTF-8'),
                        ':description' => $line['description'],
                        ':category_id' => $categoryId,
                        ':location_id' => $line['location_id'],
                        ':custodian_name' => $line['custodian_name'],
                        ':serial_number' => $line['serial_number'],
                        ':brand' => $line['brand'],
                        ':model' => $line['model'],
                        ':supplier_name' => $supplierName,
                        ':status' => AssetStatusWorkflow::STATUS_IN_SERVICE,
                        ':condition_label' => $conditionLabel,
                        ':acq_ec' => $acqDate->formatStorage(),
                        ':acq_y' => $acqDate->year,
                        ':acq_m' => $acqDate->month,
                        ':acq_d' => $acqDate->day,
                        ':warranty_ec' => $warrantyStored,
                        ':dep_method' => $depMethod,
                        ':cost_cents' => $line['cost_cents'],
                        ':acc_cents' => $openingAccCents,
                        ':res_cents' => $depMethod === 'straight_line' ? $residualCents : 0,
                        ':life_months' => $usefulLifeMonths,
                        ':source_type' => $sourceType,
                        ':source_ref' => $sourceReference,
                        ':is_legacy' => $isLegacy ? 1 : 0,
                        ':notes' => $notes,
                        ':created_by' => $actorUserId,
                    ]);
                    $assetId = (int) $this->pdo->lastInsertId();

                    $eventTitle = $isLegacy
                        ? sprintf('Legacy asset registered: %s', $itemName)
                        : sprintf('Asset registered: %s', $itemName);
                    $insertEvent->execute([
                        ':asset_id' => $assetId,
                        ':asset_number' => $code,
                        ':event_type' => $isLegacy ? 'import' : 'register',
                        ':title' => mb_substr($eventTitle, 0, 200, 'UTF-8'),
                        ':reference_code' => $sourceReference,
                        ':actor_user_id' => $actorUserId,
                        ':actor_name' => $actorName,
                        ':amount_cents' => $line['cost_cents'],
                    ]);

                    $this->audit->record(
                        'assets',
                        $actorUserId,
                        $actorName,
                        'asset.registered',
                        'asset',
                        $assetId,
                        $code,
                        sprintf('Registered %s (%s ETB)', $itemName, EtbMoney::ofMinor($line['cost_cents'])->format()),
                        null,
                        [
                            'asset_number' => $code,
                            'category_id' => $categoryId,
                            'location_id' => $line['location_id'],
                            'acquisition_cost_cents' => $line['cost_cents'],
                            'acquisition_date_ec' => $acqDate->formatStorage(),
                            'is_legacy' => $isLegacy,
                        ],
                    );

                    $created[] = ['id' => $assetId, 'asset_number' => $code, 'name' => $itemName];
                }
            }

            if ($startedTx) {
                $this->pdo->commit();
            }
            return $created;
        } catch (Throwable $e) {
            if ($startedTx && $this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    private static function cleanOptional(string $raw, int $maxLen): ?string
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }
        return mb_substr($trimmed, 0, $maxLen, 'UTF-8');
    }
}
