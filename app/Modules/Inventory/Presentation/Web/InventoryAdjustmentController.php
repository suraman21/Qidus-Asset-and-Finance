<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Presentation\Web;

use App\Core\Security\AccessDeniedException;
use App\Modules\Assets\Presentation\Web\AssetWorkspaceContext;
use App\Modules\Inventory\Application\UseCases\ManageStockAdjustmentUseCase;
use App\Modules\Inventory\Domain\InventoryValidationException;
use App\Modules\Inventory\Infrastructure\Repositories\InventoryAdjustmentRepository;
use App\Modules\Inventory\Infrastructure\Repositories\InventoryCatalogRepository;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\I18n\Translator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * HTTP controller for controlled stock adjustment requests and approvals (PRD INV-03).
 */
final class InventoryAdjustmentController
{
    public function __construct(
        private readonly AssetWorkspaceContext $ctx,
        private readonly InventoryCatalogRepository $catalog,
        private readonly InventoryAdjustmentRepository $adjustments,
        private readonly ManageStockAdjustmentUseCase $useCase,
    ) {
    }

    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->ctx->requireAccess('inventory:adjustments', 'view');
        $q = $request->getQueryParams();
        $panel = is_string($q['panel'] ?? null) ? $q['panel'] : '';
        if (!in_array($panel, ['', 'create'], true)) {
            $panel = '';
        }
        if ($panel === 'create' && !$this->ctx->allows($actor['id'], 'inventory:adjustments', 'create')) {
            $panel = '';
        }
        $decideId = max(0, (int) ($q['decide'] ?? 0));
        $preItemId = max(0, (int) ($q['item_id'] ?? 0));
        $preLocId = max(0, (int) ($q['location_id'] ?? 0));

        return $this->render($response, $actor, $q, $panel, $decideId, [
            'item_id' => $preItemId > 0 ? (string) $preItemId : '',
            'location_id' => $preLocId > 0 ? (string) $preLocId : '',
            'direction' => 'decrease',
            'reason_code' => 'count_correction',
            'date_ec' => EthiopianCalendar::today()->formatStorage(),
        ], [], 200);
    }

    public function submit(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];
        $action = (string) ($body['action'] ?? '');

        if ($action === 'create') {
            $actor = $this->ctx->requireAccess('inventory:adjustments', 'create');
        } elseif ($action === 'decide') {
            $decision = strtolower(trim((string) ($body['decision'] ?? '')));
            $adjId = max(0, (int) ($body['adjustment_id'] ?? 0));
            if ($decision === 'approve') {
                $actor = $this->ctx->requireAccess('inventory:adjustments', 'approve');
            } elseif ($decision === 'reject') {
                $actor = $this->ctx->requireAccess('inventory:adjustments', 'reject');
            } elseif ($decision === 'cancel') {
                $actor = $this->ctx->requireAccess('inventory:adjustments', 'view');
                if (!$this->ctx->allows($actor['id'], 'inventory:adjustments', 'cancel')) {
                    $existing = $adjId > 0 ? $this->adjustments->findById($adjId) : null;
                    $isOwner = $existing !== null && (int) ($existing['requested_by_user_id'] ?? 0) === $actor['id'];
                    if (!$isOwner) {
                        throw new AccessDeniedException('You do not have permission to cancel this stock adjustment.');
                    }
                }
            } else {
                $actor = $this->ctx->requireAccess('inventory:adjustments', 'approve');
            }
        } else {
            $this->ctx->requireAccess('inventory:adjustments', 'view');
            return $this->ctx->redirect($response, '/asset/inventory/adjustments');
        }

        if (!$this->ctx->validCsrf($body['_csrf'] ?? null)) {
            $this->ctx->flash('danger', Translator::text('assets.flash_detail_csrf'));
            return $this->ctx->redirect($response, '/asset/inventory/adjustments');
        }

        try {
            if ($action === 'create') {
                $res = $this->useCase->submit($body, $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('inventory.flash_adjustment_submitted', ['ref' => $res['reference_code']]));
            } else {
                $res = $this->useCase->decide(
                    (int) ($body['adjustment_id'] ?? 0),
                    (string) ($body['decision'] ?? ''),
                    (string) ($body['decision_note'] ?? ''),
                    $actor['id'],
                    $actor['display_name'],
                );
                $this->ctx->flash('ok', Translator::text('inventory.flash_adjustment_decided', [
                    'ref' => $res['reference_code'],
                    'status' => Translator::text('inventory.adj_status_' . $res['status']),
                ]));
            }
            return $this->ctx->redirect($response, '/asset/inventory/adjustments');
        } catch (InventoryValidationException $e) {
            if ($action === 'create') {
                return $this->render($response, $actor, $request->getQueryParams(), 'create', 0, $body, $e->errors(), 422);
            }
            return $this->render($response, $actor, $request->getQueryParams(), '', (int) ($body['adjustment_id'] ?? 0), $body, $e->errors(), 422);
        }
    }

    /**
     * @param array{id:int, display_name:string} $actor
     * @param array<string, mixed> $query
     * @param array<string, mixed> $formInput
     * @param array<string, string> $errors
     */
    private function render(
        ResponseInterface $response,
        array $actor,
        array $query,
        string $panel,
        int $decideId,
        array $formInput,
        array $errors,
        int $status,
    ): ResponseInterface {
        $filters = [
            'q' => (string) ($query['q'] ?? ''),
            'status' => (string) ($query['status'] ?? ''),
            'reason' => (string) ($query['reason'] ?? ''),
        ];
        $page = max(1, (int) ($query['page'] ?? 1));
        $decideRecord = $decideId > 0 ? $this->adjustments->findById($decideId) : null;

        return $this->ctx->renderView(
            $response,
            'inventory/adjustments.php',
            $actor['display_name'],
            'inventory_adjustments',
            Translator::text('inventory.page_adjustments_title'),
            Translator::text('inventory.page_adjustments_desc'),
            [
                ['label' => Translator::text('inventory.page_catalogue_title'), 'href' => $this->ctx->allows($actor['id'], 'inventory:items', 'view') ? '/asset/inventory' : null],
                ['label' => Translator::text('inventory.page_adjustments_title'), 'href' => null],
            ],
            [
                'filters' => $filters,
                'result' => $this->adjustments->search($filters, $page, 25),
                'summary' => $this->adjustments->summary(),
                'items' => $this->catalog->listSelectableActiveItems(),
                'locations' => $this->catalog->listActiveLocations(),
                'panel' => $panel,
                'decideRecord' => $decideRecord,
                'formInput' => $formInput,
                'errors' => $errors,
                'invTab' => 'adjustments',
                'actorId' => $actor['id'],
                'canCreate' => $this->ctx->allows($actor['id'], 'inventory:adjustments', 'create'),
                'canApprove' => $this->ctx->allows($actor['id'], 'inventory:adjustments', 'approve'),
                'canReject' => $this->ctx->allows($actor['id'], 'inventory:adjustments', 'reject'),
                'canCancel' => $this->ctx->allows($actor['id'], 'inventory:adjustments', 'cancel'),
            ],
            status: $status,
            includeDatepickerJs: $panel === 'create',
        );
    }
}
