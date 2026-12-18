<?php

declare(strict_types=1);

namespace App\Modules\Assets\Presentation\Web;

use App\Core\Security\AccessDeniedException;
use App\Modules\Assets\Domain\AssetStatusWorkflow;
use App\Modules\Assets\Domain\LocationHierarchy;
use App\Modules\Assets\Infrastructure\Persistence\LocationDetailReadModel;
use App\Modules\Assets\Infrastructure\Repositories\AssetLocationRepository;
use App\Platform\Documents\Domain\DocumentCatalog;
use App\Platform\Documents\Infrastructure\DocumentRepository;
use App\Platform\I18n\Translator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Exception\HttpNotFoundException;

/**
 * Location detail page (`/asset/locations/{id}`, PRD §5.5):
 * shows hierarchy breadcrumbs, direct sub-locations, assigned fixed assets,
 * inventory stock balances, and unified movement history with optional
 * subtree rollups and strict per-tab Casbin authorization.
 */
final class AssetLocationDetailController
{
    public function __construct(
        private readonly AssetWorkspaceContext $ctx,
        private readonly AssetLocationRepository $locations,
        private readonly LocationDetailReadModel $readModel,
        private readonly ?DocumentRepository $documents = null,
    ) {
    }

    /** @param array<string, string> $args */
    public function show(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $actor = $this->ctx->requireAccess('assets:locations', 'view');
        $id = (int) ($args['id'] ?? 0);
        if ($id < 1) {
            throw new HttpNotFoundException($request);
        }
        $location = $this->locations->find($id);
        if ($location === null) {
            throw new HttpNotFoundException($request);
        }

        $actorId = $actor['id'];
        $canViewAssets = $this->ctx->allows($actorId, 'assets:register', 'view');
        $canCreateAsset = $this->ctx->allows($actorId, 'assets:register', 'create');
        $canViewInventory = $this->ctx->allows($actorId, 'inventory:items', 'view');
        $canReceiveStock = $this->ctx->allows($actorId, 'inventory:movements', 'receive');
        $canViewCustody = $this->ctx->allows($actorId, 'assets:custody', 'view');
        $canCreateCustody = $this->ctx->allows($actorId, 'assets:custody', 'create');
        $canViewInvMovements = $this->ctx->allows($actorId, 'inventory:movements', 'view');
        $canViewMovements = $canViewCustody || $canViewInvMovements;
        $canCreate = $this->ctx->allows($actorId, 'assets:locations', 'create');
        $canEdit = $this->ctx->allows($actorId, 'assets:locations', 'edit');
        $canDeactivate = $this->ctx->allows($actorId, 'assets:locations', 'deactivate');

        $q = $request->getQueryParams();
        $tab = is_string($q['tab'] ?? null) ? $q['tab'] : 'overview';
        if (!in_array($tab, ['overview', 'assets', 'inventory', 'movements'], true)) {
            $tab = 'overview';
        }
        if (
            ($tab === 'assets' && !$canViewAssets)
            || ($tab === 'inventory' && !$canViewInventory)
            || ($tab === 'movements' && !$canViewMovements)
        ) {
            throw new AccessDeniedException('You do not have permission to view this location tab.');
        }

        $all = $this->locations->listAll(false, '', '', 'name_asc');
        $stockItemIds = $canViewInventory ? $this->readModel->inventoryItemIdsByLocation() : [];
        $tree = LocationHierarchy::buildTreeRows($all, 'name_asc', $stockItemIds);
        $treeById = LocationHierarchy::indexById($tree);
        $node = $treeById[$id] ?? $location;
        $ancestors = is_array($node['ancestors'] ?? null) ? $node['ancestors'] : [];
        $parent = $ancestors !== [] ? $ancestors[count($ancestors) - 1] : null;
        $depth = (int) ($node['depth'] ?? count($ancestors));
        $descendantIds = LocationHierarchy::descendantIds($treeById, $id, true);
        if ($descendantIds === []) {
            $descendantIds = [$id];
        }
        $hasDescendants = count($descendantIds) > 1;
        $descendantCount = max(0, count($descendantIds) - 1);

        $rawScope = is_string($q['scope'] ?? null) ? $q['scope'] : '';
        $scope = !$hasDescendants ? 'direct' : ($rawScope === 'direct' ? 'direct' : 'subtree');
        $scopeIds = $scope === 'subtree' ? $descendantIds : [$id];

        $children = [];
        foreach ($tree as $row) {
            if (($row['parent_id'] ?? null) === $id) {
                $children[] = $row;
            }
        }

        $summary = $this->readModel->summaryForLocations(
            $scopeIds,
            $canViewAssets,
            $canViewInventory,
            $canViewCustody,
            $canViewInvMovements,
        );

        $page = max(1, (int) ($q['page'] ?? 1));
        $assetStatus = is_string($q['status'] ?? null) ? trim($q['status']) : 'active';
        if ($assetStatus !== 'active' && $assetStatus !== 'all' && !in_array($assetStatus, AssetStatusWorkflow::STATUSES, true)) {
            $assetStatus = 'active';
        }
        $includeZero = ($q['zero'] ?? '') === '1';
        $movKind = is_string($q['kind'] ?? null) ? trim($q['kind']) : 'all';
        if ($movKind === 'custody' && !$canViewCustody) {
            $movKind = 'all';
        } elseif ($movKind === 'inventory' && !$canViewInvMovements) {
            $movKind = 'all';
        } elseif (!in_array($movKind, ['all', 'custody', 'inventory'], true)) {
            $movKind = 'all';
        }

        $assetsPage = $tab === 'assets'
            ? $this->readModel->listAssets($scopeIds, $assetStatus, $page, LocationDetailReadModel::DEFAULT_PER_PAGE)
            : ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => LocationDetailReadModel::DEFAULT_PER_PAGE, 'total_pages' => 1];
        $inventoryPage = $tab === 'inventory'
            ? $this->readModel->listInventoryBalances($scopeIds, $includeZero, $page, LocationDetailReadModel::DEFAULT_PER_PAGE)
            : ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => LocationDetailReadModel::DEFAULT_PER_PAGE, 'total_pages' => 1];
        $movementsPage = $tab === 'movements'
            ? $this->readModel->listMovements($scopeIds, $canViewCustody, $canViewInvMovements, $movKind, $page, LocationDetailReadModel::DEFAULT_PER_PAGE)
            : ($tab === 'overview' && $canViewMovements
                ? $this->readModel->listMovements($scopeIds, $canViewCustody, $canViewInvMovements, 'all', 1, 6)
                : ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => LocationDetailReadModel::DEFAULT_PER_PAGE, 'total_pages' => 1]);

        $breadcrumbs = [
            ['label' => Translator::text('common.brand_name'), 'href' => '/asset/locations'],
            ['label' => Translator::text('assets.nav_locations'), 'href' => '/asset/locations'],
        ];
        foreach ($ancestors as $anc) {
            $breadcrumbs[] = ['label' => (string) $anc['name'], 'href' => '/asset/locations/' . (int) $anc['id']];
        }
        $breadcrumbs[] = ['label' => (string) $location['name'], 'href' => null];

        $canAddChild = $canCreate
            && (bool) $location['is_active']
            && ($depth + 1) < LocationHierarchy::MAX_DEPTH;

        return $this->ctx->renderView(
            $response,
            'assets/location-detail.php',
            $actor['display_name'],
            'locations',
            (string) $location['name'] . ' · ' . (string) $location['code'],
            Translator::text('assets.loc_detail_desc'),
            $breadcrumbs,
            [
                'location' => $location,
                'node' => $node,
                'parent' => $parent,
                'ancestors' => $ancestors,
                'depth' => $depth,
                'maxDepth' => LocationHierarchy::MAX_DEPTH,
                'children' => $children,
                'hasDescendants' => $hasDescendants,
                'descendantCount' => $descendantCount,
                'scope' => $scope,
                'tab' => $tab,
                'summary' => $summary,
                'assetsPage' => $assetsPage,
                'assetStatus' => $assetStatus,
                'assetStatuses' => AssetStatusWorkflow::STATUSES,
                'inventoryPage' => $inventoryPage,
                'includeZero' => $includeZero,
                'movementsPage' => $movementsPage,
                'movKind' => $movKind,
                'canCreate' => $canCreate,
                'canAddChild' => $canAddChild,
                'canEdit' => $canEdit,
                'canDeactivate' => $canDeactivate,
                'canViewAssets' => $canViewAssets,
                'canCreateAsset' => $canCreateAsset,
                'canViewInventory' => $canViewInventory,
                'canReceiveStock' => $canReceiveStock,
                'canViewCustody' => $canViewCustody,
                'canCreateCustody' => $canCreateCustody,
                'canViewInvMovements' => $canViewInvMovements,
                'canViewMovements' => $canViewMovements,
                'canViewDocuments' => $this->ctx->allows($actor['id'], 'documents:files', 'view'),
                'canUploadDocuments' => $this->ctx->allows($actor['id'], 'documents:files', 'upload') && ($canCreate || $canEdit),
                'canDeleteDocuments' => $this->ctx->allows($actor['id'], 'documents:files', 'delete') && ($canCreate || $canEdit),
                'locationDocuments' => ($tab === 'overview' && $this->documents !== null && $this->ctx->allows($actor['id'], 'documents:files', 'view'))
                    ? $this->documents->listForEntity(DocumentCatalog::TYPE_LOCATION, $id)
                    : [],
                'selfPath' => '/asset/locations/' . $id,
            ],
            status: 200,
        );
    }
}
