<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Presentation\Web;

use App\Core\Errors\ErrorPage;
use App\Modules\Assets\Presentation\Web\AssetWorkspaceContext;
use App\Modules\Inventory\Infrastructure\Repositories\InventoryCatalogRepository;
use App\Modules\Procurement\Application\UseCases\ManagePurchaseOrderUseCase;
use App\Modules\Procurement\Domain\ProcurementRules;
use App\Modules\Procurement\Domain\ProcurementValidationException;
use App\Modules\Procurement\Infrastructure\Repositories\PurchaseOrderRepository;
use App\Modules\Procurement\Infrastructure\Repositories\PurchaseRequestRepository;
use App\Modules\Procurement\Infrastructure\Repositories\SupplierRepository;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\Documents\Domain\DocumentCatalog;
use App\Platform\Documents\Infrastructure\DocumentRepository;
use App\Platform\I18n\Translator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Handles /asset/procurement/orders (PO list & issuance from approved PRs) and
 * /asset/procurement/orders/{id} (detail, finance link, close/cancel).
 */
final class PurchaseOrderController
{
    public function __construct(
        private readonly AssetWorkspaceContext $ctx,
        private readonly PurchaseOrderRepository $orders,
        private readonly PurchaseRequestRepository $requests,
        private readonly SupplierRepository $suppliers,
        private readonly InventoryCatalogRepository $inventory,
        private readonly ManagePurchaseOrderUseCase $useCase,
        private readonly ?DocumentRepository $documents = null,
    ) {
    }

    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->ctx->requireAccess('procurement:orders', 'view');
        $q = $request->getQueryParams();
        $panel = is_string($q['panel'] ?? null) ? $q['panel'] : '';
        $selectedReqId = max(0, (int) ($q['request_id'] ?? 0));
        return $this->renderIndex($response, $actor, $q, $panel, $selectedReqId, [
            'order_date_ec' => EthiopianCalendar::today()->formatStorage(),
            'tax_amount' => '0',
        ], [], 200);
    }

    public function submit(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];
        $action = (string) ($body['action'] ?? '');

        $permission = $action === 'create_order' ? 'create' : 'view';
        $actor = $this->ctx->requireAccess('procurement:orders', $permission);

        if (!$this->ctx->validCsrf($body['_csrf'] ?? null)) {
            $this->ctx->flash('danger', Translator::text('assets.flash_detail_csrf'));
            return $this->ctx->redirect($response, '/asset/procurement/orders');
        }

        if ($action === 'create_order') {
            $reqId = max(0, (int) ($body['request_id'] ?? 0));
            try {
                $res = $this->useCase->createFromRequest($reqId, $body, $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('procurement.flash_po_created', ['num' => $res['po_number']]));
                return $this->ctx->redirect($response, '/asset/procurement/orders/' . $res['id']);
            } catch (ProcurementValidationException $e) {
                return $this->renderIndex($response, $actor, [], 'new', $reqId, $body, $e->errors(), 422);
            }
        }

        return $this->ctx->redirect($response, '/asset/procurement/orders');
    }

    /** @param array<string, string> $args */
    public function detail(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $actor = $this->ctx->requireAccess('procurement:orders', 'view');
        $id = max(0, (int) ($args['id'] ?? 0));
        $po = $id > 0 ? $this->orders->findById($id) : null;
        if ($po === null) {
            return $this->notFoundResponse($response);
        }
        return $this->renderDetail($response, $actor, $po, [], 200);
    }

    /** @param array<string, string> $args */
    public function detailSubmit(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $id = max(0, (int) ($args['id'] ?? 0));
        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];
        $action = (string) ($body['action'] ?? '');

        $permission = match ($action) {
            'update_finance' => 'edit',
            'close_order' => 'close',
            'cancel_order' => 'cancel',
            default => 'view',
        };
        $actor = $this->ctx->requireAccess('procurement:orders', $permission);

        $po = $id > 0 ? $this->orders->findById($id) : null;
        if ($po === null) {
            return $this->notFoundResponse($response);
        }

        if (!$this->ctx->validCsrf($body['_csrf'] ?? null)) {
            $this->ctx->flash('danger', Translator::text('assets.flash_detail_csrf'));
            return $this->ctx->redirect($response, '/asset/procurement/orders/' . $id);
        }

        $redirect = '/asset/procurement/orders/' . $id;
        try {
            if ($action === 'update_finance') {
                $this->useCase->updateFinanceLink(
                    $id,
                    (string) ($body['finance_reference'] ?? ''),
                    (string) ($body['payment_status'] ?? 'unlinked'),
                    $actor['id'],
                    $actor['display_name'],
                );
                $this->ctx->flash('ok', Translator::text('procurement.flash_po_finance_updated'));
                return $this->ctx->redirect($response, $redirect);
            }
            if ($action === 'close_order') {
                $num = $this->useCase->close($id, (string) ($body['close_note'] ?? ''), $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('procurement.flash_po_closed', ['num' => $num]));
                return $this->ctx->redirect($response, $redirect);
            }
            if ($action === 'cancel_order') {
                $num = $this->useCase->cancel($id, (string) ($body['close_note'] ?? ''), $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('procurement.flash_po_cancelled', ['num' => $num]));
                return $this->ctx->redirect($response, $redirect);
            }
            return $this->ctx->redirect($response, $redirect);
        } catch (ProcurementValidationException $e) {
            return $this->renderDetail($response, $actor, $po, $e->errors(), 422);
        }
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
        int $selectedReqId,
        array $formInput,
        array $errors,
        int $status,
    ): ResponseInterface {
        $filters = [
            'q' => is_string($q['q'] ?? null) ? trim($q['q']) : '',
            'status' => is_string($q['status'] ?? null) ? trim($q['status']) : 'all',
            'supplier_id' => max(0, (int) ($q['supplier_id'] ?? 0)),
            'payment_status' => is_string($q['payment_status'] ?? null) ? trim($q['payment_status']) : '',
        ];
        if (!in_array($filters['status'], ['all', ...ProcurementRules::ORDER_STATUSES], true)) {
            $filters['status'] = 'all';
        }
        if ($filters['payment_status'] !== '' && !in_array($filters['payment_status'], ProcurementRules::PAYMENT_STATUSES, true)) {
            $filters['payment_status'] = '';
        }
        $page = max(1, (int) ($q['page'] ?? 1));

        $canCreate = $this->ctx->allows($actor['id'], 'procurement:orders', 'create');
        $showNew = $panel === 'new' && $canCreate;

        $orderableRequests = $showNew ? $this->requests->listOrderableRequests() : [];
        $selectedRequest = null;
        $selectedLines = [];
        $selectedQuotations = [];
        if ($showNew && $selectedReqId > 0) {
            $cand = $this->requests->findById($selectedReqId);
            if ($cand !== null && in_array((string) $cand['status'], ProcurementRules::ORDERABLE_REQUEST_STATUSES, true)) {
                $selectedRequest = $cand;
                $selectedLines = $this->requests->listLines($selectedReqId);
                $selectedQuotations = $this->requests->listQuotations($selectedReqId);
                if (!isset($formInput['supplier_id']) && !isset($formInput['supplier_name'])) {
                    foreach ($selectedQuotations as $qt) {
                        if ($qt['is_selected']) {
                            $formInput['quotation_id'] = (string) $qt['id'];
                            if ($qt['supplier_id'] !== null) {
                                $formInput['supplier_id'] = (string) $qt['supplier_id'];
                            } else {
                                $formInput['supplier_name'] = (string) $qt['supplier_name'];
                            }
                            break;
                        }
                    }
                    if (empty($formInput['supplier_id']) && empty($formInput['supplier_name'])) {
                        if ($cand['preferred_supplier_id'] !== null) {
                            $formInput['supplier_id'] = (string) $cand['preferred_supplier_id'];
                        } elseif (!empty($cand['preferred_supplier_name'])) {
                            $formInput['supplier_name'] = (string) $cand['preferred_supplier_name'];
                        }
                    }
                }
                if (empty($formInput['delivery_location_id']) && $cand['target_location_id'] !== null) {
                    $formInput['delivery_location_id'] = (string) $cand['target_location_id'];
                }
                if (empty($formInput['finance_reference']) && !empty($cand['finance_reference'])) {
                    $formInput['finance_reference'] = (string) $cand['finance_reference'];
                }
            }
        }

        $includeDp = $showNew && $selectedRequest !== null;

        return $this->ctx->renderView(
            response: $response,
            viewFile: 'procurement/orders.php',
            actorDisplay: (string) $actor['display_name'],
            activeNav: 'procurement_orders',
            pageTitle: Translator::text('procurement.page_orders_title'),
            pageDescription: Translator::text('procurement.page_orders_desc'),
            breadcrumbs: [
                ['label' => Translator::text('procurement.module_title'), 'href' => '/asset/procurement'],
                ['label' => Translator::text('procurement.tab_orders'), 'href' => null],
            ],
            vars: [
                'procTab' => 'orders',
                'summary' => $this->orders->summary(),
                'result' => $this->orders->search($filters, $page, 25),
                'filters' => $filters,
                'panel' => $showNew ? 'new' : '',
                'suppliers' => $this->suppliers->listActive(),
                'locations' => $includeDp ? $this->inventory->listActiveLocations() : [],
                'orderableRequests' => $orderableRequests,
                'selectedRequest' => $selectedRequest,
                'selectedLines' => $selectedLines,
                'selectedQuotations' => $selectedQuotations,
                'formInput' => $formInput,
                'errors' => $errors,
                'canCreate' => $canCreate,
            ],
            status: $status,
            includeDatepickerJs: $includeDp,
        );
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $po
     * @param array<string, string> $errors
     */
    private function renderDetail(
        ResponseInterface $response,
        array $actor,
        array $po,
        array $errors,
        int $status,
    ): ResponseInterface {
        $id = (int) $po['id'];
        $poStatus = (string) $po['status'];
        $canViewAudit = $this->ctx->allows($actor['id'], 'assets:audit', 'view');

        return $this->ctx->renderView(
            response: $response,
            viewFile: 'procurement/order-detail.php',
            actorDisplay: (string) $actor['display_name'],
            activeNav: 'procurement_orders',
            pageTitle: (string) $po['po_number'] . ' — ' . (string) $po['supplier_name'],
            pageDescription: Translator::text('procurement.page_order_detail_desc'),
            breadcrumbs: [
                ['label' => Translator::text('procurement.module_title'), 'href' => '/asset/procurement'],
                ['label' => Translator::text('procurement.tab_orders'), 'href' => '/asset/procurement/orders'],
                ['label' => (string) $po['po_number'], 'href' => null],
            ],
            vars: [
                'procTab' => 'orders',
                'po' => $po,
                'lines' => $this->orders->listLines($id),
                'receipts' => $this->orders->listLinkedReceipts($id),
                'auditEvents' => $canViewAudit ? $this->orders->auditEventsFor($id, 50) : [],
                'errors' => $errors,
                'canEdit' => $this->ctx->allows($actor['id'], 'procurement:orders', 'edit') && $poStatus !== 'cancelled',
                'canClose' => $this->ctx->allows($actor['id'], 'procurement:orders', 'close') && in_array($poStatus, ['issued', 'partially_received', 'received'], true),
                'canCancel' => $this->ctx->allows($actor['id'], 'procurement:orders', 'cancel') && $poStatus === 'issued' && !$this->orders->hasReceipts($id),
                'canReceive' => $this->ctx->allows($actor['id'], 'procurement:receipts', 'create') && in_array($poStatus, ProcurementRules::RECEIVABLE_ORDER_STATUSES, true),
                'canViewRequests' => $this->ctx->allows($actor['id'], 'procurement:requests', 'view'),
                'canViewReceipts' => $this->ctx->allows($actor['id'], 'procurement:receipts', 'view'),
                'canViewAudit' => $canViewAudit,
                'canViewDocuments' => $this->ctx->allows($actor['id'], 'documents:files', 'view'),
                'canUploadDocuments' => $this->ctx->allows($actor['id'], 'documents:files', 'upload') && ($this->ctx->allows($actor['id'], 'procurement:orders', 'edit') || $this->ctx->allows($actor['id'], 'procurement:orders', 'create')),
                'canDeleteDocuments' => $this->ctx->allows($actor['id'], 'documents:files', 'delete') && ($this->ctx->allows($actor['id'], 'procurement:orders', 'edit') || $this->ctx->allows($actor['id'], 'procurement:orders', 'create')),
                'poDocuments' => ($this->documents !== null && $this->ctx->allows($actor['id'], 'documents:files', 'view'))
                    ? $this->documents->listForEntity(DocumentCatalog::TYPE_PURCHASE_ORDER, $id)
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
            Translator::text('procurement.err_po_not_found'),
            '/asset/procurement/orders',
            Translator::text('procurement.back_to_orders'),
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
