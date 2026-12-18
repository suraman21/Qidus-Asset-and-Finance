<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Presentation\Web;

use App\Modules\Assets\Presentation\Web\AssetWorkspaceContext;
use App\Modules\Inventory\Application\UseCases\ManageStocktakeUseCase;
use App\Modules\Inventory\Domain\InventoryValidationException;
use App\Modules\Inventory\Infrastructure\Repositories\InventoryCatalogRepository;
use App\Modules\Inventory\Infrastructure\Repositories\InventoryStocktakeRepository;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\I18n\Translator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * HTTP controller for physical stocktakes by location/store (PRD INV-03).
 */
final class InventoryStocktakeController
{
    public function __construct(
        private readonly AssetWorkspaceContext $ctx,
        private readonly InventoryCatalogRepository $catalog,
        private readonly InventoryStocktakeRepository $stocktakes,
        private readonly ManageStocktakeUseCase $useCase,
    ) {
    }

    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->ctx->requireAccess('inventory:stocktakes', 'view');
        $q = $request->getQueryParams();
        $panel = is_string($q['panel'] ?? null) && $q['panel'] === 'create'
            && $this->ctx->allows($actor['id'], 'inventory:stocktakes', 'create')
            ? 'create'
            : '';
        $selectedId = max(0, (int) ($q['id'] ?? 0));

        return $this->render($response, $actor, $q, $panel, $selectedId, [
            'scope' => 'location',
            'count_date_ec' => EthiopianCalendar::today()->formatStorage(),
        ], [], 200);
    }

    public function submit(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];
        $action = (string) ($body['action'] ?? '');
        $stocktakeId = max(0, (int) ($body['stocktake_id'] ?? 0));

        $permission = match ($action) {
            'create' => 'create',
            'save_counts' => 'count',
            'submit' => 'submit',
            'approve_post' => 'approve',
            'cancel' => 'cancel',
            default => 'view',
        };
        $actor = $this->ctx->requireAccess('inventory:stocktakes', $permission);
        $backUrl = $stocktakeId > 0 ? '/asset/inventory/stocktakes?id=' . $stocktakeId : '/asset/inventory/stocktakes';

        if (!$this->ctx->validCsrf($body['_csrf'] ?? null)) {
            $this->ctx->flash('danger', Translator::text('assets.flash_detail_csrf'));
            return $this->ctx->redirect($response, $backUrl);
        }

        try {
            if ($action === 'create') {
                $res = $this->useCase->create($body, $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('inventory.flash_stocktake_created', [
                    'ref' => $res['reference_code'],
                    'count' => (string) $res['line_count'],
                ]));
                return $this->ctx->redirect($response, '/asset/inventory/stocktakes?id=' . $res['id']);
            }
            if ($action === 'save_counts') {
                $counted = is_array($body['counted'] ?? null) ? $body['counted'] : [];
                $notes = is_array($body['line_note'] ?? null) ? $body['line_note'] : [];
                $n = $this->useCase->saveCounts($stocktakeId, $counted, $notes, $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('inventory.flash_counts_saved', ['count' => (string) $n]));
                return $this->ctx->redirect($response, $backUrl);
            }
            if ($action === 'submit') {
                $this->useCase->submit($stocktakeId, $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('inventory.flash_stocktake_submitted'));
                return $this->ctx->redirect($response, $backUrl);
            }
            if ($action === 'approve_post') {
                $res = $this->useCase->approveAndPost($stocktakeId, (string) ($body['approval_note'] ?? ''), $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('inventory.flash_stocktake_posted', [
                    'ref' => $res['reference_code'],
                    'count' => (string) $res['posted_adjustments'],
                ]));
                return $this->ctx->redirect($response, $backUrl);
            }
            if ($action === 'cancel') {
                $this->useCase->cancel($stocktakeId, $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('inventory.flash_stocktake_cancelled'));
                return $this->ctx->redirect($response, $backUrl);
            }
            return $this->ctx->redirect($response, '/asset/inventory/stocktakes');
        } catch (InventoryValidationException $e) {
            if ($action === 'create') {
                return $this->render($response, $actor, $request->getQueryParams(), 'create', 0, $body, $e->errors(), 422);
            }
            return $this->render($response, $actor, $request->getQueryParams(), '', $stocktakeId, $body, $e->errors(), 422);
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
        int $selectedId,
        array $formInput,
        array $errors,
        int $status,
    ): ResponseInterface {
        $statusFilter = is_string($query['status'] ?? null) ? $query['status'] : '';
        $locFilter = max(0, (int) ($query['location_id'] ?? 0));
        $selected = $selectedId > 0 ? $this->stocktakes->findById($selectedId) : null;
        $lines = $selected !== null ? $this->stocktakes->listLines($selectedId, false) : [];
        $generatedAdjustments = ($selected !== null && (string) $selected['status'] === 'posted')
            ? $this->stocktakes->listGeneratedAdjustments($selectedId)
            : [];

        return $this->ctx->renderView(
            $response,
            'inventory/stocktakes.php',
            $actor['display_name'],
            'inventory_stocktakes',
            Translator::text('inventory.page_stocktakes_title'),
            Translator::text('inventory.page_stocktakes_desc'),
            [
                ['label' => Translator::text('inventory.page_catalogue_title'), 'href' => $this->ctx->allows($actor['id'], 'inventory:items', 'view') ? '/asset/inventory' : null],
                ['label' => Translator::text('inventory.page_stocktakes_title'), 'href' => null],
            ],
            [
                'statusFilter' => $statusFilter,
                'locFilter' => $locFilter,
                'stocktakes' => $this->stocktakes->listAll($statusFilter !== '' ? $statusFilter : null, $locFilter),
                'selected' => $selected,
                'lines' => $lines,
                'generatedAdjustments' => $generatedAdjustments,
                'locations' => $this->catalog->listActiveLocations(),
                'panel' => $panel,
                'formInput' => $formInput,
                'errors' => $errors,
                'invTab' => 'stocktakes',
                'actorId' => $actor['id'],
                'canCreate' => $this->ctx->allows($actor['id'], 'inventory:stocktakes', 'create'),
                'canCount' => $this->ctx->allows($actor['id'], 'inventory:stocktakes', 'count'),
                'canSubmit' => $this->ctx->allows($actor['id'], 'inventory:stocktakes', 'submit'),
                'canApprove' => $this->ctx->allows($actor['id'], 'inventory:stocktakes', 'approve'),
                'canCancel' => $this->ctx->allows($actor['id'], 'inventory:stocktakes', 'cancel'),
            ],
            status: $status,
            includeDatepickerJs: $panel === 'create',
        );
    }
}
