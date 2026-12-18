<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Presentation\Web;

use App\Core\Errors\ErrorPage;
use App\Modules\Assets\Infrastructure\Repositories\AssetCategoryRepository;
use App\Modules\Assets\Presentation\Web\AssetWorkspaceContext;
use App\Modules\Inventory\Infrastructure\Repositories\InventoryCatalogRepository;
use App\Modules\Procurement\Application\UseCases\RecordGoodsReceiptUseCase;
use App\Modules\Procurement\Domain\ProcurementRules;
use App\Modules\Procurement\Domain\ProcurementValidationException;
use App\Modules\Procurement\Infrastructure\Repositories\GoodsReceiptRepository;
use App\Modules\Procurement\Infrastructure\Repositories\PurchaseOrderRepository;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\Documents\Domain\DocumentCatalog;
use App\Platform\Documents\Infrastructure\DocumentRepository;
use App\Platform\I18n\Translator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Handles /asset/procurement/receipts (GRN list & receiving form) and
 * /asset/procurement/receipts/{id} (detail & one-click posting to Inventory/Assets).
 */
final class GoodsReceiptController
{
    public function __construct(
        private readonly AssetWorkspaceContext $ctx,
        private readonly GoodsReceiptRepository $receipts,
        private readonly PurchaseOrderRepository $orders,
        private readonly InventoryCatalogRepository $inventory,
        private readonly AssetCategoryRepository $assetCategories,
        private readonly RecordGoodsReceiptUseCase $useCase,
        private readonly ?DocumentRepository $documents = null,
    ) {
    }

    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->ctx->requireAccess('procurement:receipts', 'view');
        $q = $request->getQueryParams();
        $panel = is_string($q['panel'] ?? null) ? $q['panel'] : '';
        $selectedOrderId = max(0, (int) ($q['order_id'] ?? 0));
        return $this->renderIndex($response, $actor, $q, $panel, $selectedOrderId, [
            'received_date_ec' => EthiopianCalendar::today()->formatStorage(),
        ], [], 200);
    }

    public function submit(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];
        $action = (string) ($body['action'] ?? '');

        $permission = $action === 'create_receipt' ? 'create' : 'view';
        $actor = $this->ctx->requireAccess('procurement:receipts', $permission);

        if (!$this->ctx->validCsrf($body['_csrf'] ?? null)) {
            $this->ctx->flash('danger', Translator::text('assets.flash_detail_csrf'));
            return $this->ctx->redirect($response, '/asset/procurement/receipts');
        }

        if ($action === 'create_receipt') {
            $orderId = max(0, (int) ($body['order_id'] ?? 0));
            $allowAutoPost = $this->ctx->allows($actor['id'], 'procurement:receipts', 'post');
            try {
                $res = $this->useCase->recordReceipt($orderId, $body, $actor['id'], $actor['display_name'], $allowAutoPost);
                $this->ctx->flash('ok', Translator::text(
                    $res['posted_count'] > 0 ? 'procurement.flash_grn_created_posted' : 'procurement.flash_grn_created',
                    ['num' => $res['grn_number'], 'count' => (string) $res['posted_count']],
                ));
                return $this->ctx->redirect($response, '/asset/procurement/receipts/' . $res['id']);
            } catch (ProcurementValidationException $e) {
                return $this->renderIndex($response, $actor, [], 'new', $orderId, $body, $e->errors(), 422);
            }
        }

        return $this->ctx->redirect($response, '/asset/procurement/receipts');
    }

    /** @param array<string, string> $args */
    public function detail(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $actor = $this->ctx->requireAccess('procurement:receipts', 'view');
        $id = max(0, (int) ($args['id'] ?? 0));
        $grn = $id > 0 ? $this->receipts->findById($id) : null;
        if ($grn === null) {
            return $this->notFoundResponse($response);
        }
        return $this->renderDetail($response, $actor, $grn, [], 200);
    }

    /** @param array<string, string> $args */
    public function detailSubmit(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $id = max(0, (int) ($args['id'] ?? 0));
        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];
        $action = (string) ($body['action'] ?? '');

        $permission = $action === 'post_line' ? 'post' : 'view';
        $actor = $this->ctx->requireAccess('procurement:receipts', $permission);

        $grn = $id > 0 ? $this->receipts->findById($id) : null;
        if ($grn === null) {
            return $this->notFoundResponse($response);
        }

        if (!$this->ctx->validCsrf($body['_csrf'] ?? null)) {
            $this->ctx->flash('danger', Translator::text('assets.flash_detail_csrf'));
            return $this->ctx->redirect($response, '/asset/procurement/receipts/' . $id);
        }

        if ($action === 'post_line') {
            $lineId = max(0, (int) ($body['line_id'] ?? 0));
            try {
                $res = $this->useCase->postLine($id, $lineId, $body, $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', $res['summary']);
                return $this->ctx->redirect($response, '/asset/procurement/receipts/' . $id);
            } catch (ProcurementValidationException $e) {
                return $this->renderDetail($response, $actor, $grn, $e->errors(), 422);
            }
        }

        return $this->ctx->redirect($response, '/asset/procurement/receipts/' . $id);
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $q
     * @param array<string, mixed> $formInput
     * @param array<string, string> $errors
     */
    private function renderIndex(
        ResponseInterface $response,
        array $actor,
        array $q,
        string $panel,
        int $selectedOrderId,
        array $formInput,
        array $errors,
        int $status,
    ): ResponseInterface {
        $filters = [
            'q' => is_string($q['q'] ?? null) ? trim($q['q']) : '',
            'posting' => is_string($q['posting'] ?? null) ? trim($q['posting']) : '',
            'discrepancy' => ($q['discrepancy'] ?? '') === '1' ? '1' : '',
        ];
        if (!in_array($filters['posting'], ['', 'pending', 'posted'], true)) {
            $filters['posting'] = '';
        }
        $page = max(1, (int) ($q['page'] ?? 1));

        $canCreate = $this->ctx->allows($actor['id'], 'procurement:receipts', 'create');
        $canPost = $this->ctx->allows($actor['id'], 'procurement:receipts', 'post');
        $showNew = $panel === 'new' && $canCreate;

        $receivableOrders = $showNew ? $this->orders->listReceivableOrders() : [];
        $selectedOrder = null;
        $selectedLines = [];
        if ($showNew && $selectedOrderId > 0) {
            $cand = $this->orders->findById($selectedOrderId);
            if ($cand !== null && in_array((string) $cand['status'], ProcurementRules::RECEIVABLE_ORDER_STATUSES, true)) {
                $selectedOrder = $cand;
                $selectedLines = $this->orders->listLines($selectedOrderId);
                if (empty($formInput['location_id'])) {
                    $formInput['location_id'] = (string) $cand['delivery_location_id'];
                }
            }
        }

        $includeDp = $showNew && $selectedOrder !== null;

        return $this->ctx->renderView(
            response: $response,
            viewFile: 'procurement/receipts.php',
            actorDisplay: (string) $actor['display_name'],
            activeNav: 'procurement_receipts',
            pageTitle: Translator::text('procurement.page_receipts_title'),
            pageDescription: Translator::text('procurement.page_receipts_desc'),
            breadcrumbs: [
                ['label' => Translator::text('procurement.module_title'), 'href' => '/asset/procurement'],
                ['label' => Translator::text('procurement.tab_receipts'), 'href' => null],
            ],
            vars: [
                'procTab' => 'receipts',
                'summary' => $this->receipts->summary(),
                'result' => $this->receipts->search($filters, $page, 25),
                'filters' => $filters,
                'panel' => $showNew ? 'new' : '',
                'receivableOrders' => $receivableOrders,
                'selectedOrder' => $selectedOrder,
                'selectedLines' => $selectedLines,
                'locations' => $includeDp ? $this->inventory->listActiveLocations() : [],
                'formInput' => $formInput,
                'errors' => $errors,
                'canCreate' => $canCreate,
                'canPost' => $canPost,
                'canViewOrders' => $this->ctx->allows($actor['id'], 'procurement:orders', 'view'),
            ],
            status: $status,
            includeDatepickerJs: $includeDp,
        );
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $grn
     * @param array<string, string> $errors
     */
    private function renderDetail(
        ResponseInterface $response,
        array $actor,
        array $grn,
        array $errors,
        int $status,
    ): ResponseInterface {
        $id = (int) $grn['id'];
        $canPost = $this->ctx->allows($actor['id'], 'procurement:receipts', 'post');
        $canViewAudit = $this->ctx->allows($actor['id'], 'assets:audit', 'view');
        $lines = $this->receipts->listLines($id);
        $hasPending = false;
        foreach ($lines as $ln) {
            if ((string) $ln['posting_status'] === 'pending') {
                $hasPending = true;
                break;
            }
        }

        return $this->ctx->renderView(
            response: $response,
            viewFile: 'procurement/receipt-detail.php',
            actorDisplay: (string) $actor['display_name'],
            activeNav: 'procurement_receipts',
            pageTitle: (string) $grn['grn_number'] . ' — ' . (string) $grn['po_number'],
            pageDescription: Translator::text('procurement.page_receipt_detail_desc'),
            breadcrumbs: [
                ['label' => Translator::text('procurement.module_title'), 'href' => '/asset/procurement'],
                ['label' => Translator::text('procurement.tab_receipts'), 'href' => '/asset/procurement/receipts'],
                ['label' => (string) $grn['grn_number'], 'href' => null],
            ],
            vars: [
                'procTab' => 'receipts',
                'grn' => $grn,
                'lines' => $lines,
                'locations' => ($canPost && $hasPending) ? $this->inventory->listActiveLocations() : [],
                'assetCategories' => ($canPost && $hasPending) ? $this->assetCategories->listAll(true) : [],
                'auditEvents' => $canViewAudit ? $this->receipts->auditEventsFor($id, 50) : [],
                'errors' => $errors,
                'canPost' => $canPost,
                'canViewOrders' => $this->ctx->allows($actor['id'], 'procurement:orders', 'view'),
                'canViewRequests' => $this->ctx->allows($actor['id'], 'procurement:requests', 'view'),
                'canViewAssets' => $this->ctx->allows($actor['id'], 'assets:register', 'view'),
                'canViewInventory' => $this->ctx->allows($actor['id'], 'inventory:items', 'view'),
                'canViewAudit' => $canViewAudit,
                'canViewDocuments' => $this->ctx->allows($actor['id'], 'documents:files', 'view'),
                'canUploadDocuments' => $this->ctx->allows($actor['id'], 'documents:files', 'upload') && $this->ctx->allows($actor['id'], 'procurement:receipts', 'create'),
                'canDeleteDocuments' => $this->ctx->allows($actor['id'], 'documents:files', 'delete') && $this->ctx->allows($actor['id'], 'procurement:receipts', 'create') && !array_any($lines, static fn (array $l): bool => (string) ($l['posting_status'] ?? '') === 'posted'),
                'documentsLocked' => array_any($lines, static fn (array $l): bool => (string) ($l['posting_status'] ?? '') === 'posted'),
                'grnDocuments' => ($this->documents !== null && $this->ctx->allows($actor['id'], 'documents:files', 'view'))
                    ? $this->documents->listForEntity(DocumentCatalog::TYPE_GOODS_RECEIPT, (int) $grn['id'])
                    : [],
            ],
            status: $status,
        );
    }

    private function notFoundResponse(ResponseInterface $response): ResponseInterface
    {
        $html = ErrorPage::html(
            '404',
            Translator::text('procurement.err_not_found_title'),
            Translator::text('procurement.err_grn_not_found'),
            '/asset/procurement/receipts',
            Translator::text('procurement.back_to_receipts'),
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
