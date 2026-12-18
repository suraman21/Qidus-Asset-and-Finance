<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Presentation\Web;

use App\Modules\Assets\Presentation\Web\AssetWorkspaceContext;
use App\Modules\Inventory\Application\UseCases\RecordStockMovementUseCase;
use App\Modules\Inventory\Domain\InventoryValidationException;
use App\Modules\Inventory\Infrastructure\Repositories\InventoryCatalogRepository;
use App\Modules\Inventory\Infrastructure\Repositories\InventoryMovementRepository;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\I18n\Translator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * HTTP controller for stock receive, issue, reusable-item return, and acknowledgment
 * (PRD INV-02). Loads Ethiopian datepicker JS only when a form panel is active.
 */
final class InventoryMovementController
{
    public function __construct(
        private readonly AssetWorkspaceContext $ctx,
        private readonly InventoryCatalogRepository $catalog,
        private readonly InventoryMovementRepository $movements,
        private readonly RecordStockMovementUseCase $useCase,
    ) {
    }

    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->ctx->requireAccess('inventory:movements', 'view');
        $q = $request->getQueryParams();
        $panel = is_string($q['panel'] ?? null) ? $q['panel'] : '';
        if (!in_array($panel, ['', 'receive', 'issue', 'return'], true)) {
            $panel = '';
        }
        if ($panel !== '' && !$this->ctx->allows($actor['id'], 'inventory:movements', $panel)) {
            $panel = '';
        }

        $preItemId = max(0, (int) ($q['item_id'] ?? 0));
        $preLocId = max(0, (int) ($q['location_id'] ?? 0));
        $preIssueId = max(0, (int) ($q['issue_id'] ?? 0));
        $preUnit = '';
        if ($preItemId > 0) {
            $item = $this->catalog->findItemById($preItemId);
            if ($item !== null) {
                $preUnit = (string) $item['base_unit'];
                if ($preLocId === 0 && !empty($item['default_location_id'])) {
                    $preLocId = (int) $item['default_location_id'];
                }
            }
        }

        return $this->render($response, $actor, $q, $panel, [
            'item_id' => $preItemId > 0 ? (string) $preItemId : '',
            'location_id' => $preLocId > 0 ? (string) $preLocId : '',
            'issue_movement_id' => $preIssueId > 0 ? (string) $preIssueId : '',
            'unit' => $preUnit,
            'condition_label' => 'New',
            'return_outcome' => 'returned_ok',
            'date_ec' => EthiopianCalendar::today()->formatStorage(),
        ], [], 200);
    }

    public function submit(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];
        $action = (string) ($body['action'] ?? '');

        $permission = match ($action) {
            'receive' => 'receive',
            'issue' => 'issue',
            'return' => 'return',
            'acknowledge' => 'acknowledge',
            default => 'view',
        };
        $actor = $this->ctx->requireAccess('inventory:movements', $permission);

        if (!$this->ctx->validCsrf($body['_csrf'] ?? null)) {
            $this->ctx->flash('danger', Translator::text('assets.flash_detail_csrf'));
            return $this->ctx->redirect($response, '/asset/inventory/movements');
        }

        try {
            if ($action === 'receive') {
                $res = $this->useCase->receive($body, $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('inventory.flash_received', ['ref' => $res['reference_code']]));
            } elseif ($action === 'issue') {
                $res = $this->useCase->issue($body, $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('inventory.flash_issued', ['ref' => $res['reference_code']]));
            } elseif ($action === 'return') {
                $res = $this->useCase->returnReusable($body, $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('inventory.flash_returned', ['ref' => $res['reference_code']]));
            } elseif ($action === 'acknowledge') {
                $this->useCase->acknowledge(
                    (int) ($body['movement_id'] ?? 0),
                    (string) ($body['acknowledged_by'] ?? ''),
                    $actor['id'],
                    $actor['display_name'],
                );
                $this->ctx->flash('ok', Translator::text('inventory.flash_acknowledged'));
            }
            return $this->ctx->redirect($response, '/asset/inventory/movements');
        } catch (InventoryValidationException $e) {
            if (in_array($action, ['receive', 'issue', 'return'], true)) {
                return $this->render($response, $actor, $request->getQueryParams(), $action, $body, $e->errors(), 422);
            }
            $this->ctx->flash('danger', $e->firstError());
            return $this->ctx->redirect($response, '/asset/inventory/movements');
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
        array $formInput,
        array $errors,
        int $status,
    ): ResponseInterface {
        $filters = [
            'q' => (string) ($query['q'] ?? ''),
            'movement_type' => (string) ($query['movement_type'] ?? ''),
            'item_id' => (int) ($query['item_id'] ?? 0),
            'location_id' => (int) ($query['location_id'] ?? 0),
        ];
        $page = max(1, (int) ($query['page'] ?? 1));
        $showForm = $panel !== '';

        return $this->ctx->renderView(
            $response,
            'inventory/movements.php',
            $actor['display_name'],
            'inventory_movements',
            Translator::text('inventory.page_movements_title'),
            Translator::text('inventory.page_movements_desc'),
            [
                ['label' => Translator::text('inventory.page_catalogue_title'), 'href' => $this->ctx->allows($actor['id'], 'inventory:items', 'view') ? '/asset/inventory' : null],
                ['label' => Translator::text('inventory.page_movements_title'), 'href' => null],
            ],
            [
                'filters' => $filters,
                'result' => $this->movements->search($filters, $page, 25),
                'summary' => $this->movements->summary(),
                'items' => $this->catalog->listSelectableActiveItems(),
                'conversionMaps' => $this->catalog->allConversionMaps(),
                'locations' => $this->catalog->listActiveLocations(),
                'openIssues' => $this->movements->listOpenReusableIssues(),
                'panel' => $panel,
                'formInput' => $formInput,
                'errors' => $errors,
                'invTab' => 'movements',
                'canReceive' => $this->ctx->allows($actor['id'], 'inventory:movements', 'receive'),
                'canIssue' => $this->ctx->allows($actor['id'], 'inventory:movements', 'issue'),
                'canReturn' => $this->ctx->allows($actor['id'], 'inventory:movements', 'return'),
                'canAcknowledge' => $this->ctx->allows($actor['id'], 'inventory:movements', 'acknowledge'),
            ],
            status: $status,
            includeDatepickerJs: $showForm,
        );
    }
}
