<?php

declare(strict_types=1);

namespace App\Modules\Procurement\Presentation\Web;

use App\Modules\Assets\Presentation\Web\AssetWorkspaceContext;
use App\Modules\Procurement\Application\UseCases\ManageSuppliersUseCase;
use App\Modules\Procurement\Domain\ProcurementValidationException;
use App\Modules\Procurement\Infrastructure\Repositories\SupplierRepository;
use App\Platform\I18n\Translator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Handles /asset/procurement/suppliers — reusable vendor/supplier directory (PRD §5.4).
 */
final class SupplierController
{
    public function __construct(
        private readonly AssetWorkspaceContext $ctx,
        private readonly SupplierRepository $suppliers,
        private readonly ManageSuppliersUseCase $useCase,
    ) {
    }

    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->ctx->requireAccess('procurement:suppliers', 'view');
        $q = $request->getQueryParams();
        $panel = is_string($q['panel'] ?? null) ? $q['panel'] : '';
        $editId = max(0, (int) ($q['edit'] ?? 0));
        return $this->render($response, $actor, $q, $panel, $editId, [], [], 200);
    }

    public function submit(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];
        $action = (string) ($body['action'] ?? '');

        $permission = match ($action) {
            'create_supplier' => 'create',
            'update_supplier' => 'edit',
            'deactivate', 'reactivate' => 'deactivate',
            default => 'view',
        };
        $actor = $this->ctx->requireAccess('procurement:suppliers', $permission);

        if (!$this->ctx->validCsrf($body['_csrf'] ?? null)) {
            $this->ctx->flash('danger', Translator::text('assets.flash_detail_csrf'));
            return $this->ctx->redirect($response, '/asset/procurement/suppliers');
        }

        $supplierId = max(0, (int) ($body['supplier_id'] ?? 0));

        try {
            if ($action === 'create_supplier') {
                $res = $this->useCase->create($body, $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('procurement.flash_supplier_created', [
                    'code' => $res['supplier_code'],
                    'name' => $res['name'],
                ]));
                return $this->ctx->redirect($response, '/asset/procurement/suppliers');
            }
            if ($action === 'update_supplier') {
                $res = $this->useCase->update($supplierId, $body, $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('procurement.flash_supplier_updated', [
                    'code' => $res['supplier_code'],
                    'name' => $res['name'],
                ]));
                return $this->ctx->redirect($response, '/asset/procurement/suppliers');
            }
            if ($action === 'deactivate' || $action === 'reactivate') {
                $active = $action === 'reactivate';
                $res = $this->useCase->setActive($supplierId, $active, $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text(
                    $active ? 'procurement.flash_supplier_reactivated' : 'procurement.flash_supplier_deactivated',
                    ['name' => $res['name']],
                ));
                return $this->ctx->redirect($response, '/asset/procurement/suppliers');
            }
            return $this->ctx->redirect($response, '/asset/procurement/suppliers');
        } catch (ProcurementValidationException $e) {
            if ($action === 'create_supplier') {
                return $this->render($response, $actor, [], 'new', 0, $body, $e->errors(), 422);
            }
            if ($action === 'update_supplier') {
                return $this->render($response, $actor, [], '', $supplierId, $body, $e->errors(), 422);
            }
            $this->ctx->flash('danger', $e->firstError());
            return $this->ctx->redirect($response, '/asset/procurement/suppliers');
        }
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $q
     * @param array<string, mixed> $formInput
     * @param array<string, string> $errors
     */
    private function render(
        ResponseInterface $response,
        array $actor,
        array $q,
        string $panel,
        int $editId,
        array $formInput,
        array $errors,
        int $status,
    ): ResponseInterface {
        $search = is_string($q['q'] ?? null) ? trim($q['q']) : '';
        $statusFilter = is_string($q['status'] ?? null) ? trim($q['status']) : 'active';
        if (!in_array($statusFilter, ['active', 'inactive', 'all'], true)) {
            $statusFilter = 'active';
        }
        $page = max(1, (int) ($q['page'] ?? 1));

        $canCreate = $this->ctx->allows($actor['id'], 'procurement:suppliers', 'create');
        $canEdit = $this->ctx->allows($actor['id'], 'procurement:suppliers', 'edit');
        $canDeactivate = $this->ctx->allows($actor['id'], 'procurement:suppliers', 'deactivate');

        $editSupplier = ($editId > 0 && $canEdit) ? $this->suppliers->findById($editId) : null;
        if ($editSupplier !== null && $formInput === []) {
            $formInput = [
                'name' => (string) $editSupplier['name'],
                'contact_person' => (string) ($editSupplier['contact_person'] ?? ''),
                'phone' => (string) ($editSupplier['phone'] ?? ''),
                'email' => (string) ($editSupplier['email'] ?? ''),
                'tin_number' => (string) ($editSupplier['tin_number'] ?? ''),
                'address' => (string) ($editSupplier['address'] ?? ''),
                'notes' => (string) ($editSupplier['notes'] ?? ''),
            ];
        }

        return $this->ctx->renderView(
            response: $response,
            viewFile: 'procurement/suppliers.php',
            actorDisplay: (string) $actor['display_name'],
            activeNav: 'procurement_suppliers',
            pageTitle: Translator::text('procurement.page_suppliers_title'),
            pageDescription: Translator::text('procurement.page_suppliers_desc'),
            breadcrumbs: [
                ['label' => Translator::text('procurement.module_title'), 'href' => '/asset/procurement'],
                ['label' => Translator::text('procurement.tab_suppliers'), 'href' => null],
            ],
            vars: [
                'procTab' => 'suppliers',
                'summary' => $this->suppliers->summary(),
                'result' => $this->suppliers->search($search, $statusFilter, $page, 25),
                'search' => $search,
                'statusFilter' => $statusFilter,
                'panel' => ($panel === 'new' && $canCreate) ? 'new' : '',
                'editSupplier' => $editSupplier,
                'formInput' => $formInput,
                'errors' => $errors,
                'canCreate' => $canCreate,
                'canEdit' => $canEdit,
                'canDeactivate' => $canDeactivate,
            ],
            status: $status,
        );
    }
}
