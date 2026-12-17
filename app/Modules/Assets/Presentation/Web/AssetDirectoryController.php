<?php

declare(strict_types=1);

namespace App\Modules\Assets\Presentation\Web;

use App\Modules\Assets\Application\UseCases\ManageLocationsAndCategoriesUseCase;
use App\Modules\Assets\Domain\AssetValidationException;
use App\Modules\Assets\Infrastructure\Repositories\AssetCategoryRepository;
use App\Modules\Assets\Infrastructure\Repositories\AssetLocationRepository;
use App\Platform\I18n\Translator;
use App\Platform\Numbering\SequenceNumberGenerator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Handles A-21 Locations, Asset Categories, and Numbering Series (S-04 read-only Asset subset).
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
    ) {
    }

    public function locationsIndex(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->ctx->requireAccess('assets:locations', 'view');
        $q = $request->getQueryParams();
        return $this->renderLocations(
            $response,
            $actor,
            is_string($q['q'] ?? null) ? trim($q['q']) : '',
            is_string($q['status'] ?? null) ? trim($q['status']) : '',
            is_string($q['sort'] ?? null) ? trim($q['sort']) : 'nbv_desc',
            ($q['view'] ?? 'table') === 'cards' ? 'cards' : 'table',
            is_string($q['panel'] ?? null) ? $q['panel'] : '',
            max(0, (int) ($q['edit'] ?? 0)),
            [],
            [],
        );
    }

    public function locationsSubmit(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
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
        $actor = $this->ctx->requireAccess('assets:locations', $perm);

        if (!$this->ctx->validCsrf($body['_csrf'] ?? null)) {
            $this->ctx->flash('danger', Translator::text('assets.flash_dir_csrf'));
            return $this->ctx->redirect($response, '/asset/locations');
        }

        try {
            if ($action === 'create') {
                $this->useCase->saveLocation(null, $body, $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('assets.flash_loc_added', ['name' => trim((string) ($body['name'] ?? ''))]));
                return $this->ctx->redirect($response, '/asset/locations');
            }
            if ($action === 'update') {
                $id = max(0, (int) ($body['id'] ?? 0));
                $this->useCase->saveLocation($id, $body, $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('assets.flash_loc_updated', ['name' => trim((string) ($body['name'] ?? ''))]));
                return $this->ctx->redirect($response, '/asset/locations');
            }
            if ($action === 'deactivate' || $action === 'reactivate') {
                $id = max(0, (int) ($body['id'] ?? 0));
                $this->useCase->toggleLocation($id, $action === 'reactivate', $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text($action === 'reactivate' ? 'assets.flash_loc_reactivated' : 'assets.flash_loc_deactivated'));
                return $this->ctx->redirect($response, '/asset/locations');
            }
        } catch (AssetValidationException $e) {
            if ($action === 'deactivate' || $action === 'reactivate') {
                $this->ctx->flash('danger', Translator::message($e->firstError()));
                return $this->ctx->redirect($response, '/asset/locations');
            }
            $editId = $action === 'update' ? max(0, (int) ($body['id'] ?? 0)) : 0;
            return $this->renderLocations(
                $response,
                $actor,
                '',
                '',
                'nbv_desc',
                'table',
                $action === 'create' ? 'create' : '',
                $editId,
                $e->errors(),
                $body,
                422,
            );
        }

        return $this->ctx->redirect($response, '/asset/locations');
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
        $series = $this->sequences->listAll();

        return $this->ctx->renderView(
            $response,
            'assets/numbering.php',
            $actor['display_name'],
            'numbering',
            Translator::text('assets.num_title'),
            Translator::text('assets.num_desc'),
            [
                ['label' => Translator::text('common.brand_name'), 'href' => '/asset/dashboard'],
                ['label' => Translator::text('assets.group_workspace'), 'href' => null],
                ['label' => Translator::text('assets.nav_numbering'), 'href' => null],
            ],
            ['series' => $series],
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
        array $errors,
        array $formInput,
        int $status = 200,
    ): ResponseInterface {
        $all = $this->locations->listAll(false, '', '', 'nbv_desc');
        $items = ($search === '' && $statusFilter === '' && $sort === 'nbv_desc')
            ? $all
            : $this->locations->listAll(false, $search, $statusFilter, $sort);

        $totalLocations = count($all);
        $activeLocations = 0;
        $totalAssets = 0;
        $totalNbvCents = 0;
        $totalCostCents = 0;
        $attention = [];
        foreach ($all as $loc) {
            if ($loc['is_active']) {
                $activeLocations++;
            }
            $totalAssets += $loc['asset_count'];
            $totalNbvCents += $loc['total_nbv_cents'];
            $totalCostCents += $loc['total_cost_cents'];
            if ($loc['under_repair_count'] > 0 || $loc['missing_count'] > 0) {
                $attention[] = $loc;
            }
        }

        $editLocation = $editId > 0 ? $this->locations->find($editId) : null;

        return $this->ctx->renderView(
            $response,
            'assets/locations.php',
            $actor['display_name'],
            'locations',
            Translator::text('assets.loc_title'),
            Translator::text('assets.loc_desc'),
            [
                ['label' => Translator::text('common.brand_name'), 'href' => '/asset/dashboard'],
                ['label' => Translator::text('assets.nav_assets_inventory'), 'href' => '/asset/dashboard'],
                ['label' => Translator::text('assets.nav_locations'), 'href' => null],
            ],
            [
                'items' => $items,
                'all' => $all,
                'totalLocations' => $totalLocations,
                'activeLocations' => $activeLocations,
                'totalAssets' => $totalAssets,
                'totalNbvCents' => $totalNbvCents,
                'totalCostCents' => $totalCostCents,
                'attention' => $attention,
                'search' => $search,
                'statusFilter' => $statusFilter,
                'sort' => $sort,
                'viewMode' => $viewMode,
                'panel' => $panel,
                'editLocation' => $editLocation,
                'locationTypes' => AssetLocationRepository::LOCATION_TYPES,
                'errors' => $errors,
                'formInput' => $formInput,
                'canCreate' => $this->ctx->allows($actor['id'], 'assets:locations', 'create'),
                'canEdit' => $this->ctx->allows($actor['id'], 'assets:locations', 'edit'),
                'canDeactivate' => $this->ctx->allows($actor['id'], 'assets:locations', 'deactivate'),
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
}
