<?php

declare(strict_types=1);

namespace App\Modules\Assets\Presentation\Web;

use App\Modules\Assets\Application\UseCases\ManageLocationsAndCategoriesUseCase;
use App\Modules\Assets\Domain\AssetValidationException;
use App\Modules\Assets\Domain\LocationHierarchy;
use App\Modules\Assets\Infrastructure\Persistence\LocationDetailReadModel;
use App\Modules\Assets\Infrastructure\Repositories\AssetCategoryRepository;
use App\Modules\Assets\Infrastructure\Repositories\AssetLocationRepository;
use App\Platform\I18n\Translator;
use App\Platform\Numbering\ManageNumberingSeriesUseCase;
use App\Platform\Numbering\NumberingValidationException;
use App\Platform\Numbering\SequenceNumberGenerator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Handles A-21 Locations (including PRD §5.5 hierarchy), Asset Categories,
 * and Numbering Series (S-04 read-only Asset subset).
 */
final class AssetDirectoryController
{
    public const array COLOR_LABELS = [
        0 => 'Indigo',
        1 => 'Blue',
        2 => 'Amber',
        3 => 'Teal',
        4 => 'Emerald',
        5 => 'Slate',
    ];

    public function __construct(
        private readonly AssetWorkspaceContext $ctx,
        private readonly AssetLocationRepository $locations,
        private readonly AssetCategoryRepository $categories,
        private readonly ManageLocationsAndCategoriesUseCase $useCase,
        private readonly SequenceNumberGenerator $sequences,
        private readonly ?LocationDetailReadModel $locationDetail = null,
        private readonly ?ManageNumberingSeriesUseCase $numberingUseCase = null,
    ) {
    }

    public function locationsIndex(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->ctx->requireAccess('assets:locations', 'view');
        $q = $request->getQueryParams();
        $rawView = is_string($q['view'] ?? null) ? $q['view'] : 'tree';
        $viewMode = in_array($rawView, ['tree', 'table', 'cards'], true) ? $rawView : 'tree';
        $rawSort = is_string($q['sort'] ?? null) ? trim($q['sort']) : '';
        $sort = in_array($rawSort, ['name_asc', 'name_desc', 'code_asc', 'nbv_desc', 'assets_desc'], true)
            ? $rawSort
            : ($viewMode === 'tree' ? 'name_asc' : 'nbv_desc');
        $panel = is_string($q['panel'] ?? null) ? $q['panel'] : '';
        $prefillParent = max(0, (int) ($q['parent'] ?? 0));
        $formInput = ($panel === 'create' && $prefillParent > 0) ? ['parent_id' => (string) $prefillParent] : [];
        $returnTo = self::safeReturnTo($q['return'] ?? null);

        return $this->renderLocations(
            $response,
            $actor,
            is_string($q['q'] ?? null) ? trim($q['q']) : '',
            is_string($q['status'] ?? null) ? trim($q['status']) : '',
            $sort,
            $viewMode,
            $panel,
            max(0, (int) ($q['edit'] ?? 0)),
            $returnTo,
            [],
            $formInput,
        );
    }

    public function locationsSubmit(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];
        $action = (string) ($body['action'] ?? '');
        $returnTo = self::safeReturnTo($body['return'] ?? null);

        $perm = match ($action) {
            'create' => 'create',
            'update' => 'edit',
            'deactivate', 'reactivate' => 'deactivate',
            default => 'view',
        };
        $actor = $this->ctx->requireAccess('assets:locations', $perm);

        if (!$this->ctx->validCsrf($body['_csrf'] ?? null)) {
            $this->ctx->flash('danger', Translator::text('assets.flash_dir_csrf'));
            return $this->ctx->redirect($response, $returnTo);
        }

        try {
            if ($action === 'create') {
                $this->useCase->saveLocation(null, $body, $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('assets.flash_loc_added', ['name' => trim((string) ($body['name'] ?? ''))]));
                return $this->ctx->redirect($response, $returnTo);
            }
            if ($action === 'update') {
                $id = max(0, (int) ($body['id'] ?? 0));
                $this->useCase->saveLocation($id, $body, $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('assets.flash_loc_updated', ['name' => trim((string) ($body['name'] ?? ''))]));
                return $this->ctx->redirect($response, $returnTo);
            }
            if ($action === 'deactivate' || $action === 'reactivate') {
                $id = max(0, (int) ($body['id'] ?? 0));
                $this->useCase->toggleLocation($id, $action === 'reactivate', $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text($action === 'reactivate' ? 'assets.flash_loc_reactivated' : 'assets.flash_loc_deactivated'));
                return $this->ctx->redirect($response, $returnTo);
            }
        } catch (AssetValidationException $e) {
            if ($action === 'deactivate' || $action === 'reactivate') {
                $this->ctx->flash('danger', Translator::message($e->firstError()));
                return $this->ctx->redirect($response, $returnTo);
            }
            $editId = $action === 'update' ? max(0, (int) ($body['id'] ?? 0)) : 0;
            return $this->renderLocations(
                $response,
                $actor,
                '',
                '',
                'name_asc',
                'tree',
                $action === 'create' ? 'create' : '',
                $editId,
                $returnTo,
                $e->errors(),
                $body,
                422,
            );
        }

        return $this->ctx->redirect($response, $returnTo);
    }

    public function categoriesIndex(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->ctx->requireAccess('assets:categories', 'view');
        $q = $request->getQueryParams();
        return $this->renderCategories(
            $response,
            $actor,
            is_string($q['panel'] ?? null) ? $q['panel'] : '',
            max(0, (int) ($q['edit'] ?? 0)),
            [],
            [],
        );
    }

    public function categoriesSubmit(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];
        $action = (string) ($body['action'] ?? '');

        $perm = match ($action) {
            'create' => 'create',
            'update' => 'edit',
            'deactivate', 'reactivate' => 'deactivate',
            default => 'view',
        };
        $actor = $this->ctx->requireAccess('assets:categories', $perm);

        if (!$this->ctx->validCsrf($body['_csrf'] ?? null)) {
            $this->ctx->flash('danger', Translator::text('assets.flash_dir_csrf'));
            return $this->ctx->redirect($response, '/asset/categories');
        }

        try {
            if ($action === 'create') {
                $this->useCase->saveCategory(null, $body, $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('assets.flash_cat_added', ['name' => trim((string) ($body['name'] ?? ''))]));
                return $this->ctx->redirect($response, '/asset/categories');
            }
            if ($action === 'update') {
                $id = max(0, (int) ($body['id'] ?? 0));
                $this->useCase->saveCategory($id, $body, $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('assets.flash_cat_updated', ['name' => trim((string) ($body['name'] ?? ''))]));
                return $this->ctx->redirect($response, '/asset/categories');
            }
            if ($action === 'deactivate' || $action === 'reactivate') {
                $id = max(0, (int) ($body['id'] ?? 0));
                $this->useCase->toggleCategory($id, $action === 'reactivate', $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text($action === 'reactivate' ? 'assets.flash_cat_reactivated' : 'assets.flash_cat_deactivated'));
                return $this->ctx->redirect($response, '/asset/categories');
            }
        } catch (AssetValidationException $e) {
            $editId = $action === 'update' ? max(0, (int) ($body['id'] ?? 0)) : 0;
            return $this->renderCategories(
                $response,
                $actor,
                $action === 'create' ? 'create' : '',
                $editId,
                $e->errors(),
                $body,
                422,
            );
        }

        return $this->ctx->redirect($response, '/asset/categories');
    }

    public function numberingIndex(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->ctx->requireAccess('assets:numbering', 'view');
        $q = $request->getQueryParams();
        $search = trim((string) ($q['q'] ?? ''));
        $moduleFilter = trim((string) ($q['module'] ?? ''));

        return $this->renderNumbering($response, $actor, $search, $moduleFilter, [], [], 200);
    }

    public function numberingSubmit(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->ctx->requireAccess('assets:numbering', 'edit');
        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];
        $search = trim((string) ($body['filter_q'] ?? ''));
        $moduleFilter = trim((string) ($body['filter_module'] ?? ''));
        $returnUrl = '/asset/numbering' . AssetWorkspaceContext::queryString([
            'q' => $search !== '' ? $search : null,
            'module' => $moduleFilter !== '' ? $moduleFilter : null,
        ]);

        if (!$this->ctx->validCsrf($body['_csrf'] ?? null)) {
            $this->ctx->flash('danger', Translator::text('assets.flash_dir_csrf'));
            return $this->ctx->redirect($response, $returnUrl);
        }

        if ($this->numberingUseCase === null) {
            $this->ctx->flash('danger', Translator::text('assets.num_flash_unavailable'));
            return $this->ctx->redirect($response, $returnUrl);
        }

        try {
            $res = $this->numberingUseCase->saveBatch($body, $actor['id'], $actor['display_name']);
            if ($res['updated'] === 0) {
                $this->ctx->flash('info', Translator::text('assets.num_flash_unchanged'));
            } else {
                $this->ctx->flash('ok', Translator::text('assets.num_flash_saved', ['count' => $res['updated']]));
            }
            return $this->ctx->redirect($response, $returnUrl);
        } catch (NumberingValidationException $e) {
            $submitted = is_array($body['series'] ?? null) ? $body['series'] : [];
            return $this->renderNumbering($response, $actor, $search, $moduleFilter, $e->errors(), $submitted, 422);
        }
    }

    /**
     * @param array{id:int, display_name:string} $actor
     * @param array<string, string> $errors
     * @param array<string, mixed> $submittedSeries
     */
    private function renderNumbering(
        ResponseInterface $response,
        array $actor,
        string $search,
        string $moduleFilter,
        array $errors,
        array $submittedSeries,
        int $status,
    ): ResponseInterface {
        $allSeries = $this->sequences->listAll();
        $modules = ['Fixed Assets', 'Inventory', 'Procurement', 'Shared Platform'];
        if (!in_array($moduleFilter, $modules, true)) {
            $moduleFilter = '';
        }

        $issuedSeriesCount = 0;
        $totalIssuedCount = 0;
        $lastUpdatedAt = null;
        $filtered = [];
        $needle = mb_strtolower($search, 'UTF-8');

        foreach ($allSeries as $row) {
            $locked = ManageNumberingSeriesUseCase::isPrefixLocked($row);
            $row['prefix_locked'] = $locked;
            if ($row['last_issued_code'] !== null) {
                $issuedSeriesCount++;
            }
            if ((int) $row['next_number'] > 1) {
                $totalIssuedCount += ((int) $row['next_number'] - 1);
            }
            $upd = $row['updated_at'] ?? null;
            if (is_string($upd) && $upd !== '' && ($lastUpdatedAt === null || $upd > $lastUpdatedAt)) {
                $lastUpdatedAt = $upd;
            }

            if ($moduleFilter !== '' && (string) $row['module'] !== $moduleFilter) {
                continue;
            }
            if ($needle !== '') {
                $key = (string) $row['series_key'];
                $lblKey = 'assets.series_' . $key . '_label';
                $trLabel = Translator::text($lblKey);
                $hay = mb_strtolower(
                    $key . ' ' . $row['prefix'] . ' ' . $row['label'] . ' ' . ($trLabel !== $lblKey ? $trLabel : ''),
                    'UTF-8',
                );
                if (!str_contains($hay, $needle)) {
                    continue;
                }
            }
            $filtered[] = $row;
        }

        $canEdit = $this->numberingUseCase !== null && $this->ctx->allows($actor['id'], 'assets:numbering', 'edit');
        $canAudit = $this->ctx->allows($actor['id'], 'assets:audit', 'view');
        $canSettings = $this->ctx->allows($actor['id'], 'assets:settings', 'view');

        return $this->ctx->renderView(
            $response,
            'assets/numbering.php',
            $actor['display_name'],
            'numbering',
            Translator::text('assets.num_title'),
            Translator::text('assets.num_desc'),
            [
                ['label' => Translator::text('common.brand_name'), 'href' => $this->ctx->allows($actor['id'], 'assets:dashboard', 'view') ? '/asset/dashboard' : null],
                ['label' => Translator::text('assets.nav_settings'), 'href' => $canSettings ? '/asset/settings' : null],
                ['label' => Translator::text('assets.nav_numbering'), 'href' => null],
            ],
            [
                'series' => $filtered,
                'totalSeries' => count($allSeries),
                'issuedSeriesCount' => $issuedSeriesCount,
                'totalIssuedCount' => $totalIssuedCount,
                'lastUpdatedAt' => $lastUpdatedAt,
                'modules' => $modules,
                'search' => $search,
                'moduleFilter' => $moduleFilter,
                'canEdit' => $canEdit,
                'canAudit' => $canAudit,
                'canSettings' => $canSettings,
                'errors' => $errors,
                'submittedSeries' => $submittedSeries,
            ],
            $status,
        );
    }

    /**
     * @param array{id:int, display_name:string} $actor
     * @param array<string, string> $errors
     * @param array<string, mixed> $formInput
     */
    private function renderLocations(
        ResponseInterface $response,
        array $actor,
        string $search,
        string $statusFilter,
        string $sort,
        string $viewMode,
        string $panel,
        int $editId,
        string $returnTo,
        array $errors,
        array $formInput,
        int $status = 200,
    ): ResponseInterface {
        $canViewAssets = $this->ctx->allows($actor['id'], 'assets:register', 'view');
        $canViewInventory = $this->ctx->allows($actor['id'], 'inventory:items', 'view');
        $canCreate = $this->ctx->allows($actor['id'], 'assets:locations', 'create');
        $canEdit = $this->ctx->allows($actor['id'], 'assets:locations', 'edit');
        $canDeactivate = $this->ctx->allows($actor['id'], 'assets:locations', 'deactivate');

        $all = $this->locations->listAll(false, '', '', 'nbv_desc');
        $stockItemIds = ($canViewInventory && $this->locationDetail !== null)
            ? $this->locationDetail->inventoryItemIdsByLocation()
            : [];
        $topInventoryLocations = ($canViewInventory && $this->locationDetail !== null)
            ? $this->locationDetail->topInventoryLocations(5)
            : [];

        $treeAll = LocationHierarchy::buildTreeRows($all, $viewMode === 'tree' ? $sort : 'name_asc', $stockItemIds);
        $treeById = LocationHierarchy::indexById($treeAll);

        $isFiltered = ($search !== '' || $statusFilter !== '');
        if ($viewMode === 'tree') {
            if ($isFiltered) {
                $matched = $this->locations->listAll(false, $search, $statusFilter, 'name_asc');
                $matchIds = array_map(static fn (array $r): int => (int) $r['id'], $matched);
                $items = LocationHierarchy::filterTree($treeAll, $matchIds);
            } else {
                $items = $treeAll;
            }
        } else {
            $flat = ($isFiltered || $sort !== 'nbv_desc')
                ? $this->locations->listAll(false, $search, $statusFilter, $sort)
                : $all;
            $items = [];
            foreach ($flat as $row) {
                $rid = (int) $row['id'];
                $enriched = $treeById[$rid] ?? $row;
                $enriched['is_filter_match'] = true;
                $items[] = $enriched;
            }
        }

        $totalLocations = count($all);
        $activeLocations = 0;
        $rootLocations = 0;
        $totalAssets = 0;
        $totalNbvCents = 0;
        $totalCostCents = 0;
        $attention = [];
        $uniqueStockItems = [];
        foreach ($all as $loc) {
            if ($loc['is_active']) {
                $activeLocations++;
            }
            if ($loc['parent_id'] === null) {
                $rootLocations++;
            }
            $totalAssets += $loc['asset_count'];
            $totalNbvCents += $loc['total_nbv_cents'];
            $totalCostCents += $loc['total_cost_cents'];
            if ($loc['under_repair_count'] > 0 || $loc['missing_count'] > 0) {
                $attention[] = $treeById[(int) $loc['id']] ?? $loc;
            }
            foreach ($stockItemIds[(int) $loc['id']] ?? [] as $itemId) {
                $uniqueStockItems[$itemId] = true;
            }
        }

        $editLocation = $editId > 0 ? $this->locations->find($editId) : null;
        $showForm = ($panel === 'create' && $canCreate) || ($editLocation !== null && $canEdit);
        $parentOptions = $showForm
            ? LocationHierarchy::eligibleParents($treeById, $editLocation !== null ? (int) $editLocation['id'] : null)
            : [];

        $topNbv = array_slice($all, 0, 5);

        return $this->ctx->renderView(
            $response,
            'assets/locations.php',
            $actor['display_name'],
            'locations',
            Translator::text('assets.loc_title'),
            Translator::text('assets.loc_desc'),
            [
                ['label' => Translator::text('common.brand_name'), 'href' => '/asset/locations'],
                ['label' => Translator::text('assets.nav_locations'), 'href' => null],
            ],
            [
                'items' => $items,
                'all' => $all,
                'topNbv' => $topNbv,
                'totalLocations' => $totalLocations,
                'activeLocations' => $activeLocations,
                'rootLocations' => $rootLocations,
                'totalAssets' => $totalAssets,
                'totalNbvCents' => $totalNbvCents,
                'totalCostCents' => $totalCostCents,
                'totalStockSkus' => count($uniqueStockItems),
                'stockedLocationCount' => count($stockItemIds),
                'topInventoryLocations' => $topInventoryLocations,
                'attention' => $attention,
                'search' => $search,
                'statusFilter' => $statusFilter,
                'sort' => $sort,
                'viewMode' => $viewMode,
                'panel' => $panel,
                'editLocation' => $editLocation,
                'parentOptions' => $parentOptions,
                'returnTo' => $returnTo,
                'locationTypes' => AssetLocationRepository::LOCATION_TYPES,
                'maxDepth' => LocationHierarchy::MAX_DEPTH,
                'errors' => $errors,
                'formInput' => $formInput,
                'canCreate' => $canCreate,
                'canEdit' => $canEdit,
                'canDeactivate' => $canDeactivate,
                'canViewAssets' => $canViewAssets,
                'canViewInventory' => $canViewInventory,
            ],
            $status,
        );
    }

    /**
     * @param array{id:int, display_name:string} $actor
     * @param array<string, string> $errors
     * @param array<string, mixed> $formInput
     */
    private function renderCategories(
        ResponseInterface $response,
        array $actor,
        string $panel,
        int $editId,
        array $errors,
        array $formInput,
        int $status = 200,
    ): ResponseInterface {
        $items = $this->categories->listAll(false);
        $editCategory = $editId > 0 ? $this->categories->find($editId) : null;

        return $this->ctx->renderView(
            $response,
            'assets/categories.php',
            $actor['display_name'],
            'categories',
            Translator::text('assets.cat_title'),
            Translator::text('assets.cat_desc'),
            [
                ['label' => Translator::text('common.brand_name'), 'href' => '/asset/dashboard'],
                ['label' => Translator::text('assets.nav_assets_inventory'), 'href' => '/asset/dashboard'],
                ['label' => Translator::text('assets.nav_categories'), 'href' => null],
            ],
            [
                'items' => $items,
                'panel' => $panel,
                'editCategory' => $editCategory,
                'colorLabels' => self::COLOR_LABELS,
                'errors' => $errors,
                'formInput' => $formInput,
                'canCreate' => $this->ctx->allows($actor['id'], 'assets:categories', 'create'),
                'canEdit' => $this->ctx->allows($actor['id'], 'assets:categories', 'edit'),
                'canDeactivate' => $this->ctx->allows($actor['id'], 'assets:categories', 'deactivate'),
            ],
            $status,
        );
    }

    private static function safeReturnTo(mixed $raw): string
    {
        if (is_string($raw) && preg_match('/\A\/asset\/locations(?:\/[1-9]\d*)?\z/', $raw) === 1) {
            return $raw;
        }
        return '/asset/locations';
    }
}
