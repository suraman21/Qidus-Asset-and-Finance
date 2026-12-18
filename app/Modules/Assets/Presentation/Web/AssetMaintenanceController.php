<?php

declare(strict_types=1);

namespace App\Modules\Assets\Presentation\Web;

use App\Modules\Assets\Application\UseCases\ManageMaintenanceUseCase;
use App\Modules\Assets\Domain\AssetValidationException;
use App\Modules\Assets\Domain\MaintenanceWorkflow;
use App\Modules\Assets\Infrastructure\Repositories\AssetCustodyRepository;
use App\Modules\Assets\Infrastructure\Repositories\AssetMaintenanceRepository;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\Documents\Domain\DocumentCatalog;
use App\Platform\Documents\Infrastructure\DocumentRepository;
use App\Platform\I18n\Locale;
use App\Platform\I18n\Translator;
use App\Platform\Settings\Infrastructure\PlatformSettingsRepository;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Handles /asset/maintenance — maintenance & repair work orders backed by
 * MaintenanceWorkflow (PRD AST-04).
 */
final class AssetMaintenanceController
{
    public function __construct(
        private readonly AssetWorkspaceContext $ctx,
        private readonly AssetMaintenanceRepository $maintenance,
        private readonly AssetCustodyRepository $custody,
        private readonly ManageMaintenanceUseCase $useCase,
        private readonly ?DocumentRepository $documents = null,
        private readonly ?PlatformSettingsRepository $settings = null,
    ) {
    }

    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->ctx->requireAccess('assets:maintenance', 'view');
        $q = $request->getQueryParams();

        $panel = is_string($q['panel'] ?? null) ? $q['panel'] : '';
        if (!in_array($panel, ['', 'create', 'manage'], true)) {
            $panel = '';
        }
        $manageId = max(0, (int) ($q['id'] ?? 0));
        $preselectAssetId = max(0, (int) ($q['asset_id'] ?? 0));
        $returnTo = is_string($q['return_to'] ?? null) ? $q['return_to'] : '';

        $settingsSnap = $this->settings?->load();
        $defaultReqApproval = $settingsSnap === null
            || $settingsSnap->enforceMaintenanceApproval()
            || $settingsSnap->defaultMaintenanceApproval();

        return $this->render($response, $actor, $q, $panel, $manageId, [
            'asset_id' => $preselectAssetId > 0 ? (string) $preselectAssetId : '',
            'priority' => 'medium',
            'reported_date_ec' => EthiopianCalendar::today()->formatStorage(),
            'completed_date_ec' => EthiopianCalendar::today()->formatStorage(),
            'request_approval' => $defaultReqApproval ? '1' : '0',
            'return_to' => $returnTo,
        ], [], 200);
    }

    public function submit(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];
        $action = (string) ($body['action'] ?? '');
        $transitionName = trim((string) ($body['transition'] ?? ''));

        $permission = match ($action) {
            'create' => 'create',
            'transition' => match ($transitionName) {
                'approve' => 'approve',
                'cancel' => 'cancel',
                default => 'update',
            },
            default => 'view',
        };
        $actor = $this->ctx->requireAccess('assets:maintenance', $permission);
        $returnTo = self::safeAssetReturn($body['return_to'] ?? null, '/asset/maintenance');

        if (!$this->ctx->validCsrf($body['_csrf'] ?? null)) {
            $this->ctx->flash('danger', Translator::text('assets.flash_detail_csrf'));
            return $this->ctx->redirect($response, $returnTo);
        }

        try {
            if ($action === 'create') {
                $res = $this->useCase->create($body, $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('assets.flash_mnt_created', [
                    'ref' => $res['reference_code'],
                    'code' => $res['asset_number'],
                ]));
                return $this->ctx->redirect($response, $returnTo);
            }

            if ($action === 'transition') {
                $recordId = (int) ($body['record_id'] ?? 0);
                $transition = trim((string) ($body['transition'] ?? ''));
                $res = $this->useCase->transition($recordId, $transition, $body, $actor['id'], $actor['display_name']);
                $statusLabel = Locale::isAmharic()
                    ? Translator::text('assets.mnt_status_' . $res['status'])
                    : MaintenanceWorkflow::statusMeta($res['status'])['label'];
                $this->ctx->flash('ok', Translator::text('assets.flash_mnt_updated', [
                    'ref' => $res['reference_code'],
                    'status' => $statusLabel,
                ]));
                return $this->ctx->redirect($response, $returnTo);
            }
        } catch (AssetValidationException $e) {
            if ($action === 'create') {
                return $this->render($response, $actor, $request->getQueryParams(), 'create', 0, $body, $e->errors(), 422);
            }
            if ($action === 'transition') {
                return $this->render($response, $actor, $request->getQueryParams(), 'manage', (int) ($body['record_id'] ?? 0), $body, $e->errors(), 422);
            }
            $this->ctx->flash('danger', $e->firstError());
            return $this->ctx->redirect($response, $returnTo);
        }

        return $this->ctx->redirect($response, $returnTo);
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
        int $manageId,
        array $formInput,
        array $errors,
        int $status,
    ): ResponseInterface {
        $search = trim((string) ($query['q'] ?? ''));
        $statusFilter = (string) ($query['status'] ?? '');
        $priorityFilter = (string) ($query['priority'] ?? '');
        $page = max(1, (int) ($query['page'] ?? 1));

        $canCreate = $this->ctx->allows($actor['id'], 'assets:maintenance', 'create');
        $canUpdate = $this->ctx->allows($actor['id'], 'assets:maintenance', 'update');
        $canApprove = $this->ctx->allows($actor['id'], 'assets:maintenance', 'approve');
        $canCancel = $this->ctx->allows($actor['id'], 'assets:maintenance', 'cancel');

        $manageRecord = ($panel === 'manage' && $manageId > 0) ? $this->maintenance->findById($manageId) : null;
        $allowedTransitions = $manageRecord !== null
            ? array_values(array_filter(
                MaintenanceWorkflow::allowedTransitions((string) $manageRecord['status']),
                static fn (array $tr): bool => match ((string) ($tr['name'] ?? '')) {
                    'approve' => $canApprove,
                    'cancel' => $canCancel,
                    default => $canUpdate,
                },
            ))
            : [];
        $canManageAny = $canUpdate || $canApprove || $canCancel;
        $canComplete = $manageRecord !== null
            && $canUpdate
            && MaintenanceWorkflow::canTransition((string) $manageRecord['status'], 'complete');
        $showCreate = $panel === 'create' && $canCreate;
        $needsDatepicker = $showCreate || $canComplete;

        return $this->ctx->renderView(
            $response,
            'assets/maintenance.php',
            $actor['display_name'],
            'maintenance',
            Translator::text('assets.mnt_title'),
            Translator::text('assets.mnt_desc'),
            [
                ['label' => Translator::text('common.brand_name'), 'href' => '/asset/dashboard'],
                ['label' => Translator::text('assets.nav_maintenance'), 'href' => null],
            ],
            [
                'summary' => $this->maintenance->summary(),
                'result' => $this->maintenance->search([
                    'q' => $search,
                    'status' => $statusFilter,
                    'priority' => $priorityFilter,
                    'page' => $page,
                ]),
                'search' => $search,
                'statusFilter' => $statusFilter,
                'priorityFilter' => $priorityFilter,
                'showCreate' => $showCreate,
                'manageRecord' => $manageRecord,
                'allowedTransitions' => $allowedTransitions,
                'canComplete' => $canComplete,
                'canCreate' => $canCreate,
                'canUpdate' => $canManageAny,
                'selectableAssets' => $showCreate ? $this->custody->listSelectableAssets(true) : [],
                'formInput' => $formInput,
                'errors' => $errors,
                'todayEc' => EthiopianCalendar::today()->formatStorage(),
                'enforceMaintenanceApproval' => $this->settings !== null && $this->settings->load()->enforceMaintenanceApproval(),
                'canViewDocuments' => $this->ctx->allows($actor['id'], 'documents:files', 'view'),
                'canUploadDocuments' => $this->ctx->allows($actor['id'], 'documents:files', 'upload') && ($canCreate || $this->ctx->allows($actor['id'], 'assets:maintenance', 'update')),
                'canDeleteDocuments' => $this->ctx->allows($actor['id'], 'documents:files', 'delete') && ($canCreate || $this->ctx->allows($actor['id'], 'assets:maintenance', 'update')),
                'manageDocuments' => ($manageRecord !== null && $this->documents !== null && $this->ctx->allows($actor['id'], 'documents:files', 'view'))
                    ? $this->documents->listForEntity(DocumentCatalog::TYPE_MAINTENANCE, (int) $manageRecord['id'])
                    : [],
            ],
            $status,
            true,
            $needsDatepicker,
        );
    }

    private static function safeAssetReturn(mixed $candidate, string $fallback): string
    {
        $safe = Locale::safeReturnPath($candidate, $fallback);
        return str_starts_with($safe, '/asset/') ? $safe : $fallback;
    }
}
