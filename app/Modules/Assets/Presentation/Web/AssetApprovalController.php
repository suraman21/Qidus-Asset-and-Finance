<?php

declare(strict_types=1);

namespace App\Modules\Assets\Presentation\Web;

use App\Core\Security\AccessDeniedException;
use App\Modules\Assets\Application\UseCases\DecideApprovalUseCase;
use App\Modules\Assets\Domain\AssetValidationException;
use App\Modules\Assets\Infrastructure\Repositories\AssetApprovalRepository;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\Documents\Domain\DocumentCatalog;
use App\Platform\Documents\Infrastructure\DocumentRepository;
use App\Platform\I18n\Translator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Handles /asset/approvals — live approvals inbox for disposal, maintenance,
 * custody, and purchase requests (PRD AST-05 & §5.6).
 */
final class AssetApprovalController
{
    public function __construct(
        private readonly AssetWorkspaceContext $ctx,
        private readonly AssetApprovalRepository $approvals,
        private readonly DecideApprovalUseCase $useCase,
        private readonly ?DocumentRepository $documents = null,
    ) {
    }

    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->ctx->requireBusinessUser();
        $allows = fn (string $res, string $act): bool => $this->ctx->allows($actor['id'], $res, $act);
        if (!AssetWorkspaceContext::canAccessApprovals($allows)) {
            throw new AccessDeniedException('You do not have permission to view the approvals inbox.');
        }

        $q = $request->getQueryParams();
        $panel = is_string($q['panel'] ?? null) ? $q['panel'] : '';
        $decideId = ($panel === 'decide' && $allows('assets:approvals', 'view'))
            ? max(0, (int) ($q['id'] ?? 0))
            : 0;

        return $this->render($response, $actor, $q, $decideId, [
            'final_date_ec' => EthiopianCalendar::today()->formatStorage(),
        ], [], 200);
    }

    public function submit(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];
        $requestId = (int) ($body['request_id'] ?? 0);
        $decision = trim((string) ($body['decision'] ?? ''));

        if ($decision === 'approve') {
            $actor = $this->ctx->requireAccess('assets:approvals', 'approve');
        } elseif ($decision === 'reject') {
            $actor = $this->ctx->requireAccess('assets:approvals', 'reject');
        } elseif ($decision === 'cancel') {
            $actor = $this->ctx->requireAccess('assets:approvals', 'view');
            if (!$this->ctx->allows($actor['id'], 'assets:approvals', 'cancel')) {
                $existing = $requestId > 0 ? $this->approvals->findById($requestId) : null;
                $isOwner = $existing !== null && (int) ($existing['requested_by_user_id'] ?? 0) === $actor['id'];
                if (!$isOwner) {
                    throw new AccessDeniedException('You do not have permission to cancel this approval request.');
                }
            }
        } else {
            $actor = $this->ctx->requireAccess('assets:approvals', 'approve');
        }

        if (!$this->ctx->validCsrf($body['_csrf'] ?? null)) {
            $this->ctx->flash('danger', Translator::text('assets.flash_detail_csrf'));
            return $this->ctx->redirect($response, '/asset/approvals');
        }

        $note = (string) ($body['decision_note'] ?? '');
        $finalDate = isset($body['final_date_ec']) ? (string) $body['final_date_ec'] : null;

        try {
            $res = $this->useCase->decide($requestId, $decision, $note, $finalDate, $actor['id'], $actor['display_name']);
            $statusLabel = Translator::text('assets.req_status_' . $res['status']);
            $this->ctx->flash('ok', Translator::text('assets.flash_approval_decided', [
                'ref' => $res['reference_code'],
                'status' => $statusLabel,
            ]));
            return $this->ctx->redirect($response, '/asset/approvals?status=all');
        } catch (AssetValidationException $e) {
            return $this->render($response, $actor, $request->getQueryParams(), $requestId, $body, $e->errors(), 422);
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
        int $decideId,
        array $formInput,
        array $errors,
        int $status,
    ): ResponseInterface {
        $search = trim((string) ($query['q'] ?? ''));
        $statusFilter = is_string($query['status'] ?? null) ? $query['status'] : 'pending';
        if (!in_array($statusFilter, ['pending', 'approved', 'rejected', 'cancelled', 'all'], true)) {
            $statusFilter = 'pending';
        }
        $typeFilter = (string) ($query['type'] ?? '');
        $page = max(1, (int) ($query['page'] ?? 1));

        $canViewAssetRequests = $this->ctx->allows($actor['id'], 'assets:approvals', 'view');
        $canApprove = $canViewAssetRequests && $this->ctx->allows($actor['id'], 'assets:approvals', 'approve');
        $canReject = $canViewAssetRequests && $this->ctx->allows($actor['id'], 'assets:approvals', 'reject');
        $canCancel = $canViewAssetRequests && $this->ctx->allows($actor['id'], 'assets:approvals', 'cancel');

        $canApproveInvAdj = $this->ctx->allows($actor['id'], 'inventory:adjustments', 'approve');
        $canViewInvAdj = $canApproveInvAdj || $this->ctx->allows($actor['id'], 'inventory:adjustments', 'view');
        $canApproveInvStk = $this->ctx->allows($actor['id'], 'inventory:stocktakes', 'approve');
        $canViewInvStk = $canApproveInvStk || $this->ctx->allows($actor['id'], 'inventory:stocktakes', 'view');
        $canApproveProcReq = $this->ctx->allows($actor['id'], 'procurement:requests', 'approve');

        $summary = $canViewAssetRequests
            ? $this->approvals->summary()
            : [
                'total' => 0,
                'pending' => 0,
                'urgent_pending' => 0,
                'approved' => 0,
                'rejected' => 0,
                'cancelled' => 0,
                'pending_disposal' => 0,
                'pending_maintenance' => 0,
                'pending_custody' => 0,
                'pending_purchase' => 0,
            ];
        $result = $canViewAssetRequests
            ? $this->approvals->search([
                'q' => $search,
                'status' => $statusFilter,
                'request_type' => $typeFilter,
                'page' => $page,
            ])
            : ['items' => [], 'total' => 0, 'page' => 1, 'per_page' => 25, 'total_pages' => 1];

        $crossModule = $this->approvals->listPendingCrossModule(
            $canViewInvAdj,
            $canViewInvStk,
            $canApproveProcReq,
            $canViewAssetRequests,
            $search,
        );

        $decideRequest = ($canViewAssetRequests && $decideId > 0) ? $this->approvals->findById($decideId) : null;
        $canCancelSelected = $canCancel
            || ($decideRequest !== null && (int) ($decideRequest['requested_by_user_id'] ?? 0) === $actor['id']);
        $canDecide = $canApprove || $canReject || $canCancelSelected;
        $needsDatepicker = $decideRequest !== null
            && $canApprove
            && $decideRequest['status'] === 'pending'
            && $decideRequest['request_type'] === 'disposal';

        return $this->ctx->renderView(
            $response,
            'assets/approvals.php',
            $actor['display_name'],
            'approvals',
            Translator::text('assets.apr_title'),
            Translator::text('assets.apr_desc'),
            [
                ['label' => Translator::text('common.brand_name'), 'href' => $this->ctx->allows($actor['id'], 'assets:dashboard', 'view') ? '/asset/dashboard' : null],
                ['label' => Translator::text('assets.nav_approvals'), 'href' => null],
            ],
            [
                'summary' => $summary,
                'result' => $result,
                'crossModule' => $crossModule,
                'canViewAssetRequests' => $canViewAssetRequests,
                'canViewInvAdj' => $canViewInvAdj,
                'canApproveInvAdj' => $canApproveInvAdj,
                'canViewInvStk' => $canViewInvStk,
                'canApproveInvStk' => $canApproveInvStk,
                'canApproveProcReq' => $canApproveProcReq,
                'search' => $search,
                'statusFilter' => $statusFilter,
                'typeFilter' => $typeFilter,
                'decideRequest' => $decideRequest,
                'canDecide' => $canDecide,
                'canApprove' => $canApprove,
                'canReject' => $canReject,
                'canCancelSelected' => $canCancelSelected,
                'actorId' => $actor['id'],
                'formInput' => $formInput,
                'errors' => $errors,
                'todayEc' => EthiopianCalendar::today()->formatStorage(),
                'canViewDocuments' => $this->ctx->allows($actor['id'], 'documents:files', 'view'),
                'canUploadDocuments' => $this->ctx->allows($actor['id'], 'documents:files', 'upload') && ($canApprove || $this->ctx->allows($actor['id'], 'assets:register', 'dispose_request')),
                'canDeleteDocuments' => $this->ctx->allows($actor['id'], 'documents:files', 'delete') && ($canApprove || $this->ctx->allows($actor['id'], 'assets:register', 'dispose_request')) && ($decideRequest === null || (string) $decideRequest['status'] !== 'approved'),
                'documentsLocked' => $decideRequest !== null && (string) $decideRequest['status'] === 'approved',
                'disposalDocuments' => ($decideRequest !== null && (string) $decideRequest['request_type'] === 'disposal' && $this->documents !== null && $this->ctx->allows($actor['id'], 'documents:files', 'view'))
                    ? $this->documents->listForEntity(DocumentCatalog::TYPE_DISPOSAL, (int) $decideRequest['id'])
                    : [],
            ],
            $status,
            true,
            $needsDatepicker,
        );
    }
}
