<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Presentation\Web;

use App\Core\Errors\ErrorPage;
use App\Modules\Assets\Presentation\Web\AssetWorkspaceContext;
use App\Modules\Inventory\Application\UseCases\ManageInventoryCatalogUseCase;
use App\Modules\Inventory\Domain\InventoryValidationException;
use App\Modules\Inventory\Infrastructure\Repositories\InventoryCatalogRepository;
use App\Modules\Inventory\Infrastructure\Repositories\InventoryMovementRepository;
use App\Platform\Documents\Domain\DocumentCatalog;
use App\Platform\Documents\Infrastructure\DocumentRepository;
use App\Platform\Export\CsvExporter;
use App\Platform\I18n\Translator;
use App\Platform\Units\UnitCatalog;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * HTTP controller for Inventory catalogue, CSV export, item detail, metadata edits,
 * and item-specific unit conversion rules (PRD INV-01).
 */
final class InventoryCatalogController
{
    public function __construct(
        private readonly AssetWorkspaceContext $ctx,
        private readonly InventoryCatalogRepository $catalog,
        private readonly InventoryMovementRepository $movements,
        private readonly ManageInventoryCatalogUseCase $useCase,
        private readonly ?DocumentRepository $documents = null,
    ) {
    }

    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->ctx->requireAccess('inventory:items', 'view');
        $q = $request->getQueryParams();
        $panel = is_string($q['panel'] ?? null) ? $q['panel'] : '';
        if (!in_array($panel, ['', 'new', 'category'], true)) {
            $panel = '';
        }
        if ($panel !== '' && !$this->ctx->allows($actor['id'], 'inventory:items', 'create')) {
            $panel = '';
        }

        return $this->renderCatalogue($response, $actor, $q, $panel, [
            'item_type' => 'consumable',
            'base_unit' => 'pcs',
            'min_stock_qty' => '0',
        ], [], 200);
    }

    public function submit(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];
        $action = (string) ($body['action'] ?? '');

        $permission = match ($action) {
            'create_item', 'create_category' => 'create',
            default => 'view',
        };
        $actor = $this->ctx->requireAccess('inventory:items', $permission);

        if (!$this->ctx->validCsrf($body['_csrf'] ?? null)) {
            $this->ctx->flash('danger', Translator::text('assets.flash_detail_csrf'));
            return $this->ctx->redirect($response, '/asset/inventory');
        }

        try {
            if ($action === 'create_category') {
                $cat = $this->useCase->createCategory($body, $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('inventory.flash_category_created', ['name' => $cat['name']]));
                return $this->ctx->redirect($response, '/asset/inventory?panel=category');
            }
            if ($action === 'create_item') {
                $item = $this->useCase->createItem($body, $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('inventory.flash_item_created', [
                    'code' => $item['item_code'],
                    'name' => $item['name'],
                ]));
                return $this->ctx->redirect($response, '/asset/inventory/items/' . $item['id']);
            }
            return $this->ctx->redirect($response, '/asset/inventory');
        } catch (InventoryValidationException $e) {
            $panel = $action === 'create_category' ? 'category' : 'new';
            return $this->renderCatalogue($response, $actor, $request->getQueryParams(), $panel, $body, $e->errors(), 422);
        }
    }

    public function exportCsv(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $this->ctx->requireAccess('inventory:items', 'export');
        $q = $request->getQueryParams();
        $rows = $this->catalog->exportItems([
            'q' => (string) ($q['q'] ?? ''),
            'item_type' => (string) ($q['item_type'] ?? ''),
            'category_id' => (int) ($q['category_id'] ?? 0),
            'location_id' => (int) ($q['location_id'] ?? 0),
            'stock' => (string) ($q['stock'] ?? ''),
            'status' => (string) ($q['status'] ?? 'active'),
        ]);

        $headers = [
            Translator::text('inventory.col_code'),
            Translator::text('inventory.col_sku'),
            Translator::text('inventory.col_name'),
            Translator::text('common.type'),
            Translator::text('inventory.col_category'),
            Translator::text('inventory.col_unit'),
            Translator::text('inventory.col_on_hand'),
            Translator::text('inventory.col_available'),
            Translator::text('inventory.col_issued'),
            Translator::text('inventory.col_min_stock'),
            Translator::text('inventory.col_default_loc'),
            Translator::text('common.status'),
        ];

        $csvRows = [];
        foreach ($rows as $r) {
            $csvRows[] = [
                (string) $r['item_code'],
                (string) ($r['sku'] ?? ''),
                (string) $r['name'],
                Translator::text('inventory.type_' . (string) $r['item_type']),
                (string) ($r['category_name'] ?? ''),
                UnitCatalog::symbol((string) $r['base_unit']),
                UnitCatalog::formatInput((string) $r['total_on_hand']),
                UnitCatalog::formatInput((string) $r['total_on_hand']),
                UnitCatalog::formatInput((string) $r['total_issued']),
                UnitCatalog::formatInput((string) $r['min_stock_qty']),
                (string) ($r['default_location_name'] ?? ''),
                (bool) $r['is_active'] ? Translator::text('common.active') : Translator::text('common.inactive'),
            ];
        }

        $csv = CsvExporter::encode($headers, $csvRows);
        $response->getBody()->write($csv);
        return $response
            ->withHeader('Content-Type', 'text/csv; charset=utf-8')
            ->withHeader('Content-Disposition', 'attachment; filename="inventory-catalogue.csv"')
            ->withHeader('Cache-Control', 'no-store, private');
    }

    /** @param array<string, string> $args */
    public function detail(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $actor = $this->ctx->requireAccess('inventory:items', 'view');
        $itemId = (int) ($args['id'] ?? 0);
        $item = $itemId > 0 ? $this->catalog->findItemById($itemId) : null;
        if ($item === null) {
            return $this->notFoundResponse($response);
        }

        $q = $request->getQueryParams();
        $panel = is_string($q['panel'] ?? null) ? $q['panel'] : '';
        if (!in_array($panel, ['', 'edit'], true) || ($panel === 'edit' && !$this->ctx->allows($actor['id'], 'inventory:items', 'edit'))) {
            $panel = '';
        }

        return $this->renderDetail($response, $actor, $item, $panel, [
            'sku' => (string) ($item['sku'] ?? ''),
            'name' => (string) $item['name'],
            'description' => (string) ($item['description'] ?? ''),
            'category_id' => $item['category_id'] !== null ? (string) $item['category_id'] : '',
            'item_type' => (string) $item['item_type'],
            'base_unit' => (string) $item['base_unit'],
            'min_stock_qty' => UnitCatalog::formatInput((string) $item['min_stock_qty']),
            'default_location_id' => $item['default_location_id'] !== null ? (string) $item['default_location_id'] : '',
        ], [], [], 200);
    }

    /** @param array<string, string> $args */
    public function detailSubmit(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $itemId = (int) ($args['id'] ?? 0);
        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];
        $action = (string) ($body['action'] ?? '');

        $permission = match ($action) {
            'update_item', 'add_conversion', 'remove_conversion' => 'edit',
            'deactivate', 'reactivate' => 'deactivate',
            default => 'view',
        };
        $actor = $this->ctx->requireAccess('inventory:items', $permission);
        $itemUrl = '/asset/inventory/items/' . $itemId;

        if (!$this->ctx->validCsrf($body['_csrf'] ?? null)) {
            $this->ctx->flash('danger', Translator::text('assets.flash_detail_csrf'));
            return $this->ctx->redirect($response, $itemUrl);
        }

        $item = $itemId > 0 ? $this->catalog->findItemById($itemId) : null;
        if ($item === null) {
            return $this->notFoundResponse($response);
        }

        try {
            if ($action === 'update_item') {
                $this->useCase->updateItem($itemId, $body, $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('inventory.flash_item_updated'));
            } elseif ($action === 'add_conversion') {
                $conv = $this->useCase->addConversion(
                    $itemId,
                    (string) ($body['from_unit'] ?? ''),
                    (string) ($body['to_base_factor'] ?? ''),
                    $actor['id'],
                    $actor['display_name'],
                );
                $this->ctx->flash('ok', Translator::text('inventory.flash_conversion_added', [
                    'from' => UnitCatalog::symbol($conv['from_unit']),
                    'factor' => UnitCatalog::format($conv['to_base_factor']),
                    'base' => UnitCatalog::symbol((string) $item['base_unit']),
                ]));
            } elseif ($action === 'remove_conversion') {
                $this->useCase->removeConversion($itemId, (int) ($body['conversion_id'] ?? 0), $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('inventory.flash_conversion_removed'));
            } elseif ($action === 'deactivate') {
                $this->useCase->setItemActive($itemId, false, $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('inventory.flash_item_deactivated'));
            } elseif ($action === 'reactivate') {
                $this->useCase->setItemActive($itemId, true, $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('inventory.flash_item_reactivated'));
            }
            return $this->ctx->redirect($response, $itemUrl);
        } catch (InventoryValidationException $e) {
            if ($action === 'update_item') {
                return $this->renderDetail($response, $actor, $item, 'edit', $body, $e->errors(), [], 422);
            }
            if ($action === 'add_conversion') {
                return $this->renderDetail($response, $actor, $item, '', [], [], array_merge($e->errors(), [
                    '_from_unit' => (string) ($body['from_unit'] ?? ''),
                    '_factor' => (string) ($body['to_base_factor'] ?? ''),
                ]), 422);
            }
            $this->ctx->flash('danger', $e->firstError());
            return $this->ctx->redirect($response, $itemUrl);
        }
    }

    /**
     * @param array{id:int, display_name:string} $actor
     * @param array<string, mixed> $query
     * @param array<string, mixed> $formInput
     * @param array<string, string> $errors
     */
    private function renderCatalogue(
        ResponseInterface $response,
        array $actor,
        array $query,
        string $panel,
        array $formInput,
        array $errors,
        int $status,
    ): ResponseInterface {
        $filters = [
            'q' => (string) ($query['q'] ?? ''),
            'item_type' => (string) ($query['item_type'] ?? ''),
            'category_id' => (int) ($query['category_id'] ?? 0),
            'location_id' => (int) ($query['location_id'] ?? 0),
            'stock' => (string) ($query['stock'] ?? ''),
            'status' => in_array((string) ($query['status'] ?? 'active'), ['active', 'inactive', 'all'], true)
                ? (string) ($query['status'] ?? 'active')
                : 'active',
        ];
        $page = max(1, (int) ($query['page'] ?? 1));

        return $this->ctx->renderView(
            $response,
            'inventory/catalogue.php',
            $actor['display_name'],
            'inventory_catalogue',
            Translator::text('inventory.page_catalogue_title'),
            Translator::text('inventory.page_catalogue_desc'),
            [
                ['label' => Translator::text('assets.nav_assets_inventory'), 'href' => $this->ctx->allows($actor['id'], 'assets:dashboard', 'view') ? '/asset/dashboard' : null],
                ['label' => Translator::text('inventory.page_catalogue_title'), 'href' => null],
            ],
            [
                'filters' => $filters,
                'result' => $this->catalog->searchItems($filters, $page, 25),
                'summary' => $this->catalog->summary(),
                'categories' => $this->catalog->listCategories(false),
                'locations' => $this->catalog->listActiveLocations(),
                'panel' => $panel,
                'formInput' => $formInput,
                'errors' => $errors,
                'invTab' => 'catalogue',
                'canCreate' => $this->ctx->allows($actor['id'], 'inventory:items', 'create'),
                'canExport' => $this->ctx->allows($actor['id'], 'inventory:items', 'export'),
                'canReceive' => $this->ctx->allows($actor['id'], 'inventory:movements', 'receive'),
                'canIssue' => $this->ctx->allows($actor['id'], 'inventory:movements', 'issue'),
                'canViewAdjustments' => $this->ctx->allows($actor['id'], 'inventory:adjustments', 'view'),
            ],
            status: $status,
        );
    }

    /**
     * @param array{id:int, display_name:string} $actor
     * @param array<string, mixed> $item
     * @param array<string, mixed> $formInput
     * @param array<string, string> $errors
     * @param array<string, string> $convErrors
     */
    private function renderDetail(
        ResponseInterface $response,
        array $actor,
        array $item,
        string $panel,
        array $formInput,
        array $errors,
        array $convErrors,
        int $status,
    ): ResponseInterface {
        $itemId = (int) $item['id'];
        $canViewMovements = $this->ctx->allows($actor['id'], 'inventory:movements', 'view');
        $canViewAudit = $this->ctx->allows($actor['id'], 'assets:audit', 'view');

        return $this->ctx->renderView(
            $response,
            'inventory/detail.php',
            $actor['display_name'],
            'inventory_catalogue',
            (string) $item['item_code'] . ' — ' . (string) $item['name'],
            Translator::text('inventory.page_detail_desc'),
            [
                ['label' => Translator::text('inventory.page_catalogue_title'), 'href' => '/asset/inventory'],
                ['label' => (string) $item['item_code'], 'href' => null],
            ],
            [
                'item' => $item,
                'balances' => $this->catalog->listBalancesForItem($itemId),
                'conversions' => $this->catalog->listConversionsForItem($itemId),
                'openIssues' => $canViewMovements && (string) $item['item_type'] === 'reusable'
                    ? $this->movements->listOpenReusableIssues($itemId)
                    : [],
                'recentMovements' => $canViewMovements ? $this->movements->listRecentForItem($itemId, 30) : [],
                'auditEvents' => $canViewAudit ? $this->catalog->auditEventsForItem($itemId, 40) : [],
                'categories' => $this->catalog->listCategories(false),
                'locations' => $this->catalog->listActiveLocations(),
                'panel' => $panel,
                'formInput' => $formInput,
                'errors' => $errors,
                'convErrors' => $convErrors,
                'canEdit' => $this->ctx->allows($actor['id'], 'inventory:items', 'edit'),
                'canDeactivate' => $this->ctx->allows($actor['id'], 'inventory:items', 'deactivate'),
                'canReceive' => $this->ctx->allows($actor['id'], 'inventory:movements', 'receive'),
                'canIssue' => $this->ctx->allows($actor['id'], 'inventory:movements', 'issue'),
                'canReturn' => $this->ctx->allows($actor['id'], 'inventory:movements', 'return'),
                'canAdjust' => $this->ctx->allows($actor['id'], 'inventory:adjustments', 'create'),
                'canViewMovements' => $canViewMovements,
                'canViewAudit' => $canViewAudit,
                'canViewLocations' => $this->ctx->allows($actor['id'], 'assets:locations', 'view'),
                'canViewDocuments' => $this->ctx->allows($actor['id'], 'documents:files', 'view'),
                'canUploadDocuments' => $this->ctx->allows($actor['id'], 'documents:files', 'upload') && ($this->ctx->allows($actor['id'], 'inventory:items', 'edit') || $this->ctx->allows($actor['id'], 'inventory:items', 'create')),
                'canDeleteDocuments' => $this->ctx->allows($actor['id'], 'documents:files', 'delete') && ($this->ctx->allows($actor['id'], 'inventory:items', 'edit') || $this->ctx->allows($actor['id'], 'inventory:items', 'create')),
                'itemDocuments' => ($this->documents !== null && $this->ctx->allows($actor['id'], 'documents:files', 'view'))
                    ? $this->documents->listForEntity(DocumentCatalog::TYPE_INVENTORY_ITEM, $itemId)
                    : [],
            ],
            status: $status,
        );
    }

    private function notFoundResponse(ResponseInterface $response): ResponseInterface
    {
        $html = ErrorPage::html(
            '404',
            Translator::text('inventory.err_not_found_title'),
            Translator::text('inventory.err_item_not_found'),
            '/asset/inventory',
            Translator::text('inventory.back_to_catalogue'),
            null,
            $this->ctx->csrfToken(),
            $this->ctx->csrfToken(),
        );
        $response->getBody()->write($html);
        return $response->withStatus(404)
            ->withHeader('Content-Type', 'text/html; charset=utf-8')
            ->withHeader('Cache-Control', 'no-store, private');
    }
}
