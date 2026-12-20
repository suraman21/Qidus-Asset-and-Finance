<?php

declare(strict_types=1);

namespace App\Modules\Assets\Presentation\Web;

use App\Modules\Assets\Application\UseCases\RegisterAssetsUseCase;
use App\Modules\Assets\Domain\AssetStatusWorkflow;
use App\Modules\Assets\Domain\AssetValidationException;
use App\Modules\Assets\Infrastructure\Repositories\AssetCategoryRepository;
use App\Modules\Assets\Infrastructure\Repositories\AssetLocationRepository;
use App\Modules\Assets\Infrastructure\Repositories\AssetRepository;
use App\Platform\Audit\SecurityAuditWriter;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\Export\CsvExporter;
use App\Platform\I18n\Locale;
use App\Platform\I18n\Translator;
use App\Platform\Money\EtbMoney;
use App\Platform\Numbering\SequenceNumberGenerator;
use App\Platform\Settings\Infrastructure\PlatformSettingsRepository;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Handles A-02 Asset Register, formula-safe CSV export, and A-03 Register New Asset.
 */
final class AssetRegisterController
{
    public function __construct(
        private readonly AssetWorkspaceContext $ctx,
        private readonly AssetRepository $assets,
        private readonly AssetCategoryRepository $categories,
        private readonly AssetLocationRepository $locations,
        private readonly SequenceNumberGenerator $sequences,
        private readonly RegisterAssetsUseCase $registerUseCase,
        private readonly SecurityAuditWriter $securityAudit,
        private readonly ?PlatformSettingsRepository $settings = null,
    ) {
    }

    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->ctx->requireAccess('assets:register', 'view');
        $q = $request->getQueryParams();

        $filters = [
            'q' => is_string($q['q'] ?? null) ? trim($q['q']) : '',
            'category_id' => max(0, (int) ($q['category'] ?? 0)),
            'location_id' => max(0, (int) ($q['location'] ?? 0)),
            'status' => is_string($q['status'] ?? null) ? trim($q['status']) : 'active',
            'sort' => is_string($q['sort'] ?? null) ? trim($q['sort']) : 'number_desc',
            'page' => max(1, (int) ($q['page'] ?? 1)),
            'per_page' => max(5, min(100, (int) ($q['per_page'] ?? 25))),
        ];
        $viewMode = ($q['view'] ?? 'table') === 'cards' ? 'cards' : 'table';

        $summary = $this->assets->summary();
        $result = $this->assets->search($filters);
        $categoryList = $this->categories->listAll(false);
        $locationList = $this->locations->listAll(false, '', '', 'name_asc');
        $canCreate = $this->ctx->allows($actor['id'], 'assets:register', 'create');
        $canExport = $this->ctx->allows($actor['id'], 'assets:register', 'export');

        $hasActiveFilters = $filters['q'] !== ''
            || $filters['category_id'] > 0
            || $filters['location_id'] > 0
            || !in_array($filters['status'], ['', 'active'], true);

        return $this->ctx->renderView(
            $response,
            'assets/register.php',
            $actor['display_name'],
            'register',
            Translator::text('assets.reg_title'),
            Translator::text('assets.reg_desc'),
            [
                ['label' => Translator::text('common.brand_name'), 'href' => '/asset/dashboard'],
                ['label' => Translator::text('assets.nav_fixed_assets'), 'href' => '/asset/dashboard'],
                ['label' => Translator::text('assets.nav_register'), 'href' => null],
            ],
            [
                'summary' => $summary,
                'result' => $result,
                'filters' => $filters,
                'viewMode' => $viewMode,
                'hasActiveFilters' => $hasActiveFilters,
                'categories' => $categoryList,
                'locations' => $locationList,
                'canCreate' => $canCreate,
                'canExport' => $canExport,
                'nextAssetNumber' => $this->sequences->peekNext('AST'),
            ],
        );
    }

    public function exportCsv(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->ctx->requireAccess('assets:register', 'export');
        $q = $request->getQueryParams();
        $filters = [
            'q' => is_string($q['q'] ?? null) ? trim($q['q']) : '',
            'category_id' => max(0, (int) ($q['category'] ?? 0)),
            'location_id' => max(0, (int) ($q['location'] ?? 0)),
            'status' => is_string($q['status'] ?? null) ? trim($q['status']) : 'active',
            'sort' => is_string($q['sort'] ?? null) ? trim($q['sort']) : 'number_asc',
        ];

        $rows = $this->assets->searchForExport($filters);
        $isAm = Locale::isAmharic();
        $headers = [
            Translator::text('assets.csv_asset_number'),
            Translator::text('assets.csv_name'),
            Translator::text('assets.csv_category'),
            Translator::text('assets.csv_status'),
            Translator::text('assets.csv_condition'),
            Translator::text('assets.csv_location'),
            Translator::text('assets.csv_custodian'),
            Translator::text('assets.csv_serial'),
            Translator::text('assets.csv_brand'),
            Translator::text('assets.csv_model'),
            Translator::text('assets.csv_supplier'),
            Translator::text('assets.csv_acq_date'),
            Translator::text('assets.csv_warranty'),
            Translator::text('assets.csv_acq_cost'),
            Translator::text('assets.csv_acc_dep'),
            Translator::text('assets.csv_residual'),
            Translator::text('assets.csv_nbv'),
            Translator::text('assets.csv_dep_method'),
            Translator::text('assets.csv_useful_life'),
            Translator::text('assets.csv_source_type'),
            Translator::text('assets.csv_source_ref'),
            Translator::text('assets.csv_legacy'),
        ];

        $csvRows = [];
        foreach ($rows as $row) {
            $statusCode = (string) $row['status'];
            $statusLabel = $isAm
                ? Translator::text('assets.status_' . $statusCode)
                : AssetStatusWorkflow::meta($statusCode)['label'];
            $condRaw = (string) ($row['condition_label'] ?? '');
            $condLabel = ($isAm && $condRaw !== '' && Translator::text('assets.cond_' . $condRaw) !== 'assets.cond_' . $condRaw)
                ? Translator::text('assets.cond_' . $condRaw)
                : $condRaw;
            $depRaw = (string) ($row['depreciation_method'] ?? 'straight_line');
            $depLabel = $isAm
                ? Translator::text($depRaw === 'none' ? 'assets.dep_none' : 'assets.dep_straight_line')
                : $depRaw;
            $srcRaw = (string) ($row['source_type'] ?? 'manual');
            $srcLabel = $isAm && in_array($srcRaw, ['manual', 'expense', 'purchase'], true)
                ? Translator::text('assets.source_type_' . $srcRaw)
                : $srcRaw;

            $csvRows[] = [
                (string) $row['asset_number'],
                (string) $row['name'],
                (string) $row['category_name'],
                $statusLabel,
                $condLabel,
                (string) ($row['location_name'] ?? ''),
                (string) ($row['custodian_name'] ?? ''),
                (string) ($row['serial_number'] ?? ''),
                (string) ($row['brand'] ?? ''),
                (string) ($row['model'] ?? ''),
                (string) ($row['supplier_name'] ?? ''),
                (string) ($row['acquisition_date_ec'] ?? ''),
                (string) ($row['warranty_expiry_ec'] ?? ''),
                EtbMoney::ofMinor((int) $row['acquisition_cost_cents'])->formatInput(),
                EtbMoney::ofMinor((int) $row['accumulated_depreciation_cents'])->formatInput(),
                EtbMoney::ofMinor((int) $row['residual_value_cents'])->formatInput(),
                EtbMoney::ofMinor((int) $row['nbv_cents'])->formatInput(),
                $depLabel,
                $row['useful_life_months'] !== null ? (string) $row['useful_life_months'] : '',
                $srcLabel,
                (string) ($row['source_reference'] ?? ''),
                $isAm ? Translator::text((bool) $row['is_legacy'] ? 'common.yes' : 'common.no') : (bool) $row['is_legacy'],
            ];
        }

        $csv = CsvExporter::encode($headers, $csvRows, true);
        $todayEc = EthiopianCalendar::today();
        $filename = sprintf('qidus-asset-register-%04d-%02d-%02d-ec.csv', $todayEc->year, $todayEc->month, $todayEc->day);

        $requestId = bin2hex(random_bytes(16));
        $ip = is_string($_SERVER['REMOTE_ADDR'] ?? null) ? $_SERVER['REMOTE_ADDR'] : null;
        $this->securityAudit->record(
            $actor['id'],
            'assets.register.exported',
            'asset_register',
            'csv',
            'success',
            $requestId,
            $ip,
            ['row_count' => count($rows), 'status_filter' => $filters['status']],
        );

        $response->getBody()->write($csv);
        return $response
            ->withHeader('Content-Type', 'text/csv; charset=utf-8')
            ->withHeader('Content-Disposition', 'attachment; filename="' . $filename . '"')
            ->withHeader('Cache-Control', 'no-store, private');
    }

    public function createForm(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->ctx->requireAccess('assets:register', 'create');
        $today = EthiopianCalendar::today()->formatStorage();
        $draft = $this->defaultDraft($today);
        $q = $request->getQueryParams();
        $preLoc = max(0, (int) ($q['location'] ?? 0));
        if ($preLoc > 0) {
            $loc = $this->locations->find($preLoc);
            if ($loc !== null && (bool) $loc['is_active']) {
                $draft['default_location_id'] = (string) $preLoc;
            }
        }
        return $this->renderCreateForm($response, $actor['display_name'], $draft, []);
    }

    public function createSubmit(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->ctx->requireAccess('assets:register', 'create');
        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];

        if (!$this->ctx->validCsrf($body['_csrf'] ?? null)) {
            $this->ctx->flash('danger', Translator::text('assets.flash_reg_csrf'));
            return $this->renderCreateForm($response, $actor['display_name'], $this->extractDraft($body), ['_csrf' => Translator::text('assets.flash_csrf_short')], 403);
        }

        $draft = $this->extractDraft($body);
        $intent = (string) ($body['intent'] ?? 'submit');

        if ($intent === 'add_line') {
            if (count($draft['lines']) < RegisterAssetsUseCase::MAX_LINES) {
                $draft['lines'][] = self::emptyLine();
            }
            return $this->renderCreateForm($response, $actor['display_name'], $draft, []);
        }

        if (str_starts_with($intent, 'remove_line_')) {
            $removeIdx = (int) substr($intent, strlen('remove_line_'));
            if (isset($draft['lines'][$removeIdx]) && count($draft['lines']) > 1) {
                array_splice($draft['lines'], $removeIdx, 1);
            }
            return $this->renderCreateForm($response, $actor['display_name'], $draft, []);
        }

        if ($intent === 'preview') {
            return $this->renderCreateForm($response, $actor['display_name'], $draft, []);
        }

        try {
            $created = $this->registerUseCase->execute($draft, $actor['id'], $actor['display_name']);
        } catch (AssetValidationException $e) {
            return $this->renderCreateForm($response, $actor['display_name'], $draft, $e->errors(), 422);
        }

        $count = count($created);
        if ($count === 1) {
            $this->ctx->flash('ok', Translator::text('assets.flash_reg_one', [
                'code' => (string) $created[0]['asset_number'],
                'name' => (string) $created[0]['name'],
            ]));
            return $this->ctx->redirect($response, '/asset/items/' . $created[0]['id']);
        }

        $first = (string) $created[0]['asset_number'];
        $last = (string) $created[$count - 1]['asset_number'];
        $this->ctx->flash('ok', Translator::text('assets.flash_reg_many', [
            'count' => $count,
            'first' => $first,
            'last' => $last,
        ]));
        return $this->ctx->redirect($response, '/asset/register');
    }

    /**
     * @param array<string, mixed> $draft
     * @param array<string, string> $errors
     */
    private function renderCreateForm(
        ResponseInterface $response,
        string $actorDisplay,
        array $draft,
        array $errors,
        int $status = 200,
    ): ResponseInterface {
        $categories = $this->categories->listAll(true);
        $locations = $this->locations->listAll(true, '', '', 'name_asc');

        $totalQty = 0;
        $totalCostCents = 0;
        foreach ($draft['lines'] as $line) {
            $qty = max(1, min(RegisterAssetsUseCase::MAX_QTY_PER_LINE, (int) ($line['qty'] ?? 1)));
            $totalQty += $qty;
            try {
                $unit = EtbMoney::parse((string) ($line['unit_cost'] ?? '0'))->minorUnits();
                $totalCostCents += $unit * $qty;
            } catch (InvalidArgumentException) {
            }
        }

        $previewCodes = $this->sequences->peekRange('AST', min(max(1, $totalQty), 6));
        $previewUnitCost = 0;
        try {
            $previewUnitCost = EtbMoney::parse((string) ($draft['lines'][0]['unit_cost'] ?? '0'))->minorUnits();
        } catch (InvalidArgumentException) {
        }
        $previewResidual = 0;
        try {
            if (trim((string) $draft['residual_value']) !== '') {
                $previewResidual = EtbMoney::parse((string) $draft['residual_value'])->minorUnits();
            }
        } catch (InvalidArgumentException) {
        }
        $previewLife = ctype_digit(trim((string) $draft['useful_life_months'])) ? (int) $draft['useful_life_months'] : null;
        $depPreview = $draft['depreciation_method'] === 'straight_line' && $previewLife !== null && $previewLife > 0
            ? EtbMoney::straightLineMetrics($previewUnitCost, $previewResidual, 0, $previewLife)
            : null;

        return $this->ctx->renderView(
            $response,
            'assets/register-new.php',
            $actorDisplay,
            'register',
            Translator::text('assets.new_title'),
            Translator::text('assets.new_desc'),
            [
                ['label' => Translator::text('common.brand_name'), 'href' => '/asset/dashboard'],
                ['label' => Translator::text('assets.nav_register'), 'href' => '/asset/register'],
                ['label' => Translator::text('assets.new_crumb'), 'href' => null],
            ],
            [
                'draft' => $draft,
                'errors' => $errors,
                'categories' => $categories,
                'locations' => $locations,
                'totalQty' => $totalQty,
                'totalCostCents' => $totalCostCents,
                'previewCodes' => $previewCodes,
                'depPreview' => $depPreview,
                'maxLines' => RegisterAssetsUseCase::MAX_LINES,
                'maxQtyPerLine' => RegisterAssetsUseCase::MAX_QTY_PER_LINE,
                'maxTotalAssets' => RegisterAssetsUseCase::MAX_TOTAL_ASSETS,
            ],
            $status,
            true,
            true,
        );
    }

    /** @return array<string, mixed> */
    private function defaultDraft(string $todayEc): array
    {
        $snap = $this->settings?->load();
        return [
            'source_type' => 'manual',
            'source_reference' => '',
            'supplier_name' => '',
            'acquisition_date_ec' => $todayEc,
            'warranty_expiry_ec' => '',
            'condition_label' => $snap !== null ? $snap->defaultCondition() : 'Good',
            'category_id' => '',
            'default_location_id' => '',
            'depreciation_method' => $snap !== null ? $snap->defaultDepreciationMethod() : 'straight_line',
            'useful_life_months' => $snap !== null ? (string) $snap->defaultUsefulLifeMonths() : '60',
            'residual_value' => '0',
            'opening_accumulated_depreciation' => '0',
            'is_legacy' => false,
            'notes' => '',
            'lines' => [self::emptyLine()],
        ];
    }

    /** @param array<string, mixed> $body
     *  @return array<string, mixed> */
    private function extractDraft(array $body): array
    {
        $rawLines = is_array($body['lines'] ?? null) ? array_values($body['lines']) : [];
        $lines = [];
        foreach (array_slice($rawLines, 0, RegisterAssetsUseCase::MAX_LINES) as $line) {
            if (!is_array($line)) {
                continue;
            }
            $lines[] = [
                'name' => trim((string) ($line['name'] ?? '')),
                'description' => trim((string) ($line['description'] ?? '')),
                'qty' => trim((string) ($line['qty'] ?? '1')),
                'unit_cost' => trim((string) ($line['unit_cost'] ?? '')),
                'location_id' => (string) ($line['location_id'] ?? ''),
                'custodian_name' => trim((string) ($line['custodian_name'] ?? '')),
                'serial_number' => trim((string) ($line['serial_number'] ?? '')),
                'brand' => trim((string) ($line['brand'] ?? '')),
                'model' => trim((string) ($line['model'] ?? '')),
            ];
        }
        if ($lines === []) {
            $lines = [self::emptyLine()];
        }

        return [
            'source_type' => in_array($body['source_type'] ?? 'manual', ['manual', 'expense', 'purchase'], true) ? (string) $body['source_type'] : 'manual',
            'source_reference' => trim((string) ($body['source_reference'] ?? '')),
            'supplier_name' => trim((string) ($body['supplier_name'] ?? '')),
            'acquisition_date_ec' => trim((string) ($body['acquisition_date_ec'] ?? '')),
            'warranty_expiry_ec' => trim((string) ($body['warranty_expiry_ec'] ?? '')),
            'condition_label' => trim((string) ($body['condition_label'] ?? 'Good')),
            'category_id' => (string) ($body['category_id'] ?? ''),
            'default_location_id' => (string) ($body['default_location_id'] ?? ''),
            'depreciation_method' => ($body['depreciation_method'] ?? 'straight_line') === 'none' ? 'none' : 'straight_line',
            'useful_life_months' => trim((string) ($body['useful_life_months'] ?? '')),
            'residual_value' => trim((string) ($body['residual_value'] ?? '0')),
            'opening_accumulated_depreciation' => trim((string) ($body['opening_accumulated_depreciation'] ?? '0')),
            'is_legacy' => !empty($body['is_legacy']),
            'notes' => trim((string) ($body['notes'] ?? '')),
            'lines' => $lines,
        ];
    }

    /** @return array<string, string> */
    private static function emptyLine(): array
    {
        return [
            'name' => '',
            'description' => '',
            'qty' => '1',
            'unit_cost' => '',
            'location_id' => '',
            'custodian_name' => '',
            'serial_number' => '',
            'brand' => '',
            'model' => '',
        ];
    }
}
