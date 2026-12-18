<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Presentation\Web;

use App\Core\Errors\ErrorPage;
use App\Core\Security\AccessDeniedException;
use App\Modules\Assets\Infrastructure\Repositories\AssetCategoryRepository;
use App\Modules\Assets\Presentation\Web\AssetWorkspaceContext;
use App\Modules\Inventory\Infrastructure\Repositories\InventoryCatalogRepository;
use App\Modules\Procurement\Application\UseCases\ManagePurchaseRequestUseCase;
use App\Modules\Procurement\Domain\ProcurementRules;
use App\Modules\Procurement\Domain\ProcurementValidationException;
use App\Modules\Procurement\Infrastructure\Repositories\PurchaseRequestRepository;
use App\Modules\Procurement\Infrastructure\Repositories\SupplierRepository;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\Documents\Domain\DocumentCatalog;
use App\Platform\Documents\Infrastructure\DocumentRepository;
use App\Platform\Export\CsvExporter;
use App\Platform\I18n\Translator;
use App\Platform\Money\EtbMoney;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Handles /asset/procurement (PR list, create, CSV export) and
 * /asset/procurement/requests/{id} (detail, lines, quotations, submit, decide).
 */
final class PurchaseRequestController
{
    public function __construct(
        private readonly AssetWorkspaceContext $ctx,
        private readonly PurchaseRequestRepository $requests,
        private readonly SupplierRepository $suppliers,
        private readonly InventoryCatalogRepository $inventory,
        private readonly AssetCategoryRepository $assetCategories,
        private readonly ManagePurchaseRequestUseCase $useCase,
        private readonly ?DocumentRepository $documents = null,
    ) {
    }

    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->ctx->requireAccess('procurement:requests', 'view');
        $q = $request->getQueryParams();
        $panel = is_string($q['panel'] ?? null) ? $q['panel'] : '';
        return $this->renderIndex($response, $actor, $q, $panel, [
            'priority' => 'medium',
            'request_date_ec' => EthiopianCalendar::today()->formatStorage(),
        ], [], 200);
    }

    public function submit(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];
        $action = (string) ($body['action'] ?? '');

        $permission = $action === 'create_request' ? 'create' : 'view';
        $actor = $this->ctx->requireAccess('procurement:requests', $permission);

        if (!$this->ctx->validCsrf($body['_csrf'] ?? null)) {
            $this->ctx->flash('danger', Translator::text('assets.flash_detail_csrf'));
            return $this->ctx->redirect($response, '/asset/procurement');
        }

        if ($action === 'create_request') {
            try {
                $res = $this->useCase->create($body, $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('procurement.flash_pr_created', [
                    'num' => $res['request_number'],
                    'title' => $res['title'],
                ]));
                return $this->ctx->redirect($response, '/asset/procurement/requests/' . $res['id']);
            } catch (ProcurementValidationException $e) {
                return $this->renderIndex($response, $actor, [], 'new', $body, $e->errors(), 422);
            }
        }

        return $this->ctx->redirect($response, '/asset/procurement');
    }

    public function exportCsv(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $this->ctx->requireAccess('procurement:requests', 'export');
        $q = $request->getQueryParams();
        $rows = $this->requests->exportRequests([
            'q' => (string) ($q['q'] ?? ''),
            'status' => (string) ($q['status'] ?? 'all'),
            'priority' => (string) ($q['priority'] ?? ''),
        ]);

        $headers = [
            Translator::text('procurement.col_pr_number'),
            Translator::text('procurement.col_title'),
            Translator::text('procurement.col_department'),
            Translator::text('procurement.col_priority'),
            Translator::text('common.status'),
            Translator::text('procurement.col_request_date'),
            Translator::text('procurement.col_needed_by'),
            Translator::text('procurement.col_supplier'),
            Translator::text('procurement.col_lines'),
            Translator::text('procurement.col_estimated_total'),
            Translator::text('procurement.col_requester'),
        ];

        $csvRows = [];
        foreach ($rows as $r) {
            $csvRows[] = [
                (string) $r['request_number'],
                (string) $r['title'],
                (string) $r['requesting_department'],
                Translator::text('procurement.priority_' . (string) $r['priority']),
                Translator::text('procurement.pr_status_' . (string) $r['status']),
                (string) $r['request_date_ec'],
                (string) ($r['needed_by_date_ec'] ?? ''),
                (string) ($r['preferred_supplier_name'] ?? ''),
                (int) $r['line_count'],
                EtbMoney::ofMinor((int) $r['estimated_total_cents'])->format(),
                (string) $r['requested_by_name'],
            ];
        }

        $csv = CsvExporter::encode($headers, $csvRows, true);
        $response->getBody()->write($csv);
        return $response
            ->withHeader('Content-Type', 'text/csv; charset=utf-8')
            ->withHeader('Content-Disposition', 'attachment; filename="qidus-purchase-requests.csv"')
            ->withHeader('Cache-Control', 'no-store, private');
    }

    /** @param array<string, string> $args */
    public function detail(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $actor = $this->ctx->requireAccess('procurement:requests', 'view');
        $id = max(0, (int) ($args['id'] ?? 0));
        $pr = $id > 0 ? $this->requests->findById($id) : null;
        if ($pr === null) {
            return $this->notFoundResponse($response);
        }
        $q = $request->getQueryParams();
        $panel = is_string($q['panel'] ?? null) ? $q['panel'] : '';
        return $this->renderDetail($response, $actor, $pr, $panel, [], [], [], [], 200);
    }

    /** @param array<string, string> $args */
    public function detailSubmit(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $id = max(0, (int) ($args['id'] ?? 0));
        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];
        $action = (string) ($body['action'] ?? '');

        $permission = match ($action) {
            'update_request', 'add_line', 'remove_line', 'add_quotation', 'select_quotation', 'remove_quotation' => 'edit',
            'submit_request' => 'submit',
            'decide_request' => match (trim((string) ($body['decision'] ?? ''))) {
                'reject' => 'reject',
                'return' => 'return',
                'cancel' => 'view',
                default => 'approve',
            },
            default => 'view',
        };
        $actor = $this->ctx->requireAccess('procurement:requests', $permission);

        $pr = $id > 0 ? $this->requests->findById($id) : null;
        if ($pr === null) {
            return $this->notFoundResponse($response);
        }

        // Enforce own-request scoping on edits for requesters who are not buyers/approvers.
        $isOwner = $pr['requested_by_user_id'] !== null && (int) $pr['requested_by_user_id'] === $actor['id'];
        $isBuyerOrApprover = $this->ctx->allows($actor['id'], 'procurement:orders', 'create')
            || $this->ctx->allows($actor['id'], 'procurement:requests', 'approve');
        if (in_array($action, ['update_request', 'add_line', 'remove_line', 'add_quotation', 'select_quotation', 'remove_quotation'], true)
            && !$isOwner && !$isBuyerOrApprover
        ) {
            throw new AccessDeniedException('You can only edit purchase requests that you created.');
        }
        if ($action === 'decide_request' && trim((string) ($body['decision'] ?? '')) === 'cancel') {
            if (!$this->ctx->allows($actor['id'], 'procurement:requests', 'cancel') && !$isOwner) {
                throw new AccessDeniedException('You do not have permission to cancel this purchase request.');
            }
        }

        if (!$this->ctx->validCsrf($body['_csrf'] ?? null)) {
            $this->ctx->flash('danger', Translator::text('assets.flash_detail_csrf'));
            return $this->ctx->redirect($response, '/asset/procurement/requests/' . $id);
        }

        $redirect = '/asset/procurement/requests/' . $id;
        try {
            if ($action === 'update_request') {
                $this->useCase->updateHeader($id, $body, $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('procurement.flash_pr_updated'));
                return $this->ctx->redirect($response, $redirect);
            }
            if ($action === 'add_line') {
                $this->useCase->addLine($id, $body, $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('procurement.flash_line_added'));
                return $this->ctx->redirect($response, $redirect);
            }
            if ($action === 'remove_line') {
                $this->useCase->removeLine($id, max(0, (int) ($body['line_id'] ?? 0)), $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('procurement.flash_line_removed'));
                return $this->ctx->redirect($response, $redirect);
            }
            if ($action === 'add_quotation') {
                $this->useCase->addQuotation($id, $body, $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('procurement.flash_quote_added'));
                return $this->ctx->redirect($response, $redirect);
            }
            if ($action === 'select_quotation') {
                $this->useCase->selectQuotation($id, max(0, (int) ($body['quotation_id'] ?? 0)), $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('procurement.flash_quote_selected'));
                return $this->ctx->redirect($response, $redirect);
            }
            if ($action === 'remove_quotation') {
                $this->useCase->removeQuotation($id, max(0, (int) ($body['quotation_id'] ?? 0)), $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('procurement.flash_quote_removed'));
                return $this->ctx->redirect($response, $redirect);
            }
            if ($action === 'submit_request') {
                $num = $this->useCase->submit($id, $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('procurement.flash_pr_submitted', ['num' => $num]));
                return $this->ctx->redirect($response, $redirect);
            }
            if ($action === 'decide_request') {
                $decision = trim((string) ($body['decision'] ?? ''));
                $note = (string) ($body['decision_note'] ?? '');
                $res = $this->useCase->decide($id, $decision, $note, $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('procurement.flash_pr_decided', [
                    'num' => $res['request_number'],
                    'status' => Translator::text('procurement.pr_status_' . $res['status']),
                ]));
                return $this->ctx->redirect($response, $redirect);
            }
            return $this->ctx->redirect($response, $redirect);
        } catch (ProcurementValidationException $e) {
            if ($action === 'update_request') {
                return $this->renderDetail($response, $actor, $pr, 'edit', $body, $e->errors(), [], [], 422);
            }
            if ($action === 'add_line') {
                return $this->renderDetail($response, $actor, $pr, '', $body, $e->errors(), [], [], 422);
            }
            if ($action === 'add_quotation') {
                return $this->renderDetail($response, $actor, $pr, 'quotation', [], [], $body, $e->errors(), 422);
            }
            $this->ctx->flash('danger', $e->firstError());
            return $this->ctx->redirect($response, $redirect);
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
        array $formInput,
        array $errors,
        int $status,
    ): ResponseInterface {
        $filters = [
            'q' => is_string($q['q'] ?? null) ? trim($q['q']) : '',
            'status' => is_string($q['status'] ?? null) ? trim($q['status']) : 'all',
            'priority' => is_string($q['priority'] ?? null) ? trim($q['priority']) : '',
        ];
        if (!in_array($filters['status'], ['all', 'open', ...ProcurementRules::REQUEST_STATUSES], true)) {
            $filters['status'] = 'all';
        }
        if ($filters['priority'] !== '' && !in_array($filters['priority'], ProcurementRules::PRIORITIES, true)) {
            $filters['priority'] = '';
        }
        $page = max(1, (int) ($q['page'] ?? 1));

        $canCreate = $this->ctx->allows($actor['id'], 'procurement:requests', 'create');
        $canExport = $this->ctx->allows($actor['id'], 'procurement:requests', 'export');
        $showNew = $panel === 'new' && $canCreate;

        return $this->ctx->renderView(
            response: $response,
            viewFile: 'procurement/requests.php',
            actorDisplay: (string) $actor['display_name'],
            activeNav: 'procurement_requests',
            pageTitle: Translator::text('procurement.page_requests_title'),
            pageDescription: Translator::text('procurement.page_requests_desc'),
            breadcrumbs: [
                ['label' => Translator::text('procurement.module_title'), 'href' => null],
            ],
            vars: [
                'procTab' => 'requests',
                'summary' => $this->requests->summary(),
                'result' => $this->requests->search($filters, $page, 25),
                'filters' => $filters,
                'panel' => $showNew ? 'new' : '',
                'suppliers' => $showNew ? $this->suppliers->listActive() : [],
                'locations' => $showNew ? $this->inventory->listActiveLocations() : [],
                'formInput' => $formInput,
                'errors' => $errors,
                'canCreate' => $canCreate,
                'canExport' => $canExport,
                'canCreateOrder' => $this->ctx->allows($actor['id'], 'procurement:orders', 'create'),
            ],
            status: $status,
            includeDatepickerJs: $showNew,
        );
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $pr
     * @param array<string, mixed> $formInput
     * @param array<string, string> $errors
     * @param array<string, mixed> $quoteInput
     * @param array<string, string> $quoteErrors
     */
    private function renderDetail(
        ResponseInterface $response,
        array $actor,
        array $pr,
        string $panel,
        array $formInput,
        array $errors,
        array $quoteInput,
        array $quoteErrors,
        int $status,
    ): ResponseInterface {
        $id = (int) $pr['id'];
        $prStatus = (string) $pr['status'];
        $isOwner = $pr['requested_by_user_id'] !== null && (int) $pr['requested_by_user_id'] === $actor['id'];
        $isBuyerOrApprover = $this->ctx->allows($actor['id'], 'procurement:orders', 'create')
            || $this->ctx->allows($actor['id'], 'procurement:requests', 'approve');
        $hasEditPerm = $this->ctx->allows($actor['id'], 'procurement:requests', 'edit') && ($isOwner || $isBuyerOrApprover);

        $canEdit = $hasEditPerm && in_array($prStatus, ProcurementRules::EDITABLE_REQUEST_STATUSES, true);
        $canManageQuotes = $hasEditPerm && in_array($prStatus, ProcurementRules::QUOTATION_REQUEST_STATUSES, true);
        $canSubmit = $this->ctx->allows($actor['id'], 'procurement:requests', 'submit')
            && in_array($prStatus, ProcurementRules::EDITABLE_REQUEST_STATUSES, true);
        $canApprove = $this->ctx->allows($actor['id'], 'procurement:requests', 'approve') && $prStatus === 'submitted';
        $canReject = $this->ctx->allows($actor['id'], 'procurement:requests', 'reject') && $prStatus === 'submitted';
        $canReturn = $this->ctx->allows($actor['id'], 'procurement:requests', 'return') && $prStatus === 'submitted';
        $canCancel = ($this->ctx->allows($actor['id'], 'procurement:requests', 'cancel') || $isOwner)
            && in_array($prStatus, ['draft', 'returned', 'submitted', 'approved'], true);
        $canCreateOrder = $this->ctx->allows($actor['id'], 'procurement:orders', 'create')
            && in_array($prStatus, ProcurementRules::ORDERABLE_REQUEST_STATUSES, true);
        $canViewAudit = $this->ctx->allows($actor['id'], 'assets:audit', 'view');

        $activePanel = '';
        if ($panel === 'edit' && $canEdit) {
            $activePanel = 'edit';
        } elseif ($panel === 'quotation' && $canManageQuotes) {
            $activePanel = 'quotation';
            if ($quoteInput === []) {
                $quoteInput = ['quote_date_ec' => EthiopianCalendar::today()->formatStorage()];
            }
        }

        $lines = $this->requests->listLines($id);
        $hasUnordered = false;
        foreach ($lines as $ln) {
            if (\App\Platform\Units\UnitCatalog::compare((string) $ln['remaining_qty'], '0.000') > 0) {
                $hasUnordered = true;
                break;
            }
        }

        return $this->ctx->renderView(
            response: $response,
            viewFile: 'procurement/request-detail.php',
            actorDisplay: (string) $actor['display_name'],
            activeNav: 'procurement_requests',
            pageTitle: (string) $pr['request_number'] . ' — ' . (string) $pr['title'],
            pageDescription: Translator::text('procurement.page_request_detail_desc'),
            breadcrumbs: [
                ['label' => Translator::text('procurement.module_title'), 'href' => '/asset/procurement'],
                ['label' => (string) $pr['request_number'], 'href' => null],
            ],
            vars: [
                'procTab' => 'requests',
                'pr' => $pr,
                'lines' => $lines,
                'quotations' => $this->requests->listQuotations($id),
                'linkedOrders' => $this->requests->listLinkedOrders($id),
                'auditEvents' => $canViewAudit ? $this->requests->auditEventsFor($id, 50) : [],
                'suppliers' => ($activePanel !== '') ? $this->suppliers->listActive() : [],
                'locations' => ($activePanel === 'edit') ? $this->inventory->listActiveLocations() : [],
                'assetCategories' => $canEdit ? $this->assetCategories->listAll(true) : [],
                'inventoryItems' => $canEdit ? $this->inventory->listSelectableActiveItems() : [],
                'panel' => $activePanel,
                'formInput' => $formInput,
                'errors' => $errors,
                'quoteInput' => $quoteInput,
                'quoteErrors' => $quoteErrors,
                'isSelf' => $isOwner,
                'canEdit' => $canEdit,
                'canManageQuotes' => $canManageQuotes,
                'canSubmit' => $canSubmit,
                'canApprove' => $canApprove,
                'canReject' => $canReject,
                'canReturn' => $canReturn,
                'canCancel' => $canCancel,
                'canCreateOrder' => $canCreateOrder && $hasUnordered,
                'canViewOrders' => $this->ctx->allows($actor['id'], 'procurement:orders', 'view'),
                'canViewAudit' => $canViewAudit,
                'canViewDocuments' => $this->ctx->allows($actor['id'], 'documents:files', 'view'),
                'canUploadDocuments' => $this->ctx->allows($actor['id'], 'documents:files', 'upload') && ($this->ctx->allows($actor['id'], 'procurement:requests', 'edit') || $this->ctx->allows($actor['id'], 'procurement:requests', 'create')),
                'canDeleteDocuments' => $this->ctx->allows($actor['id'], 'documents:files', 'delete') && ($this->ctx->allows($actor['id'], 'procurement:requests', 'edit') || $this->ctx->allows($actor['id'], 'procurement:requests', 'create')),
                'prDocuments' => ($this->documents !== null && $this->ctx->allows($actor['id'], 'documents:files', 'view'))
                    ? $this->documents->listForEntity(DocumentCatalog::TYPE_PURCHASE_REQUEST, $id)
                    : [],
            ],
            status: $status,
            includeDatepickerJs: $activePanel === 'edit' || $activePanel === 'quotation',
        );
    }

    private function notFoundResponse(ResponseInterface $response): ResponseInterface
    {
        $html = ErrorPage::html(
            '404',
            Translator::text('procurement.err_not_found_title'),
            Translator::text('procurement.err_pr_not_found'),
            '/asset/procurement',
            Translator::text('procurement.back_to_requests'),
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
