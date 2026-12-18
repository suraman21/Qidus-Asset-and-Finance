<?php

declare(strict_types=1);

namespace App\Modules\Assets\Presentation\Web;

use App\Modules\Assets\Application\UseCases\ManageCustodyUseCase;
use App\Modules\Assets\Domain\AssetValidationException;
use App\Modules\Assets\Domain\MaintenanceWorkflow;
use App\Modules\Assets\Infrastructure\Repositories\AssetCustodyRepository;
use App\Modules\Assets\Infrastructure\Repositories\AssetLocationRepository;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\I18n\Locale;
use App\Platform\I18n\Translator;
use App\Platform\Identification\QrCodeRenderer;
use App\Platform\Settings\Infrastructure\PlatformSettingsRepository;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Exception\HttpNotFoundException;

/**
 * Handles /asset/custody — immutable custody assignments, transfers, returns,
 * and one-way recipient acknowledgments (PRD AST-02 & AST-03).
 */
final class AssetCustodyController
{
    public function __construct(
        private readonly AssetWorkspaceContext $ctx,
        private readonly AssetCustodyRepository $custody,
        private readonly AssetLocationRepository $locations,
        private readonly ManageCustodyUseCase $useCase,
        private readonly ?PlatformSettingsRepository $settings = null,
    ) {
    }

    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->ctx->requireAccess('assets:custody', 'view');
        $q = $request->getQueryParams();

        $panel = is_string($q['panel'] ?? null) ? $q['panel'] : '';
        if (!in_array($panel, ['', 'assign', 'transfer', 'return'], true)) {
            $panel = '';
        }
        $preselectAssetId = max(0, (int) ($q['asset_id'] ?? 0));
        $returnTo = is_string($q['return_to'] ?? null) ? $q['return_to'] : '';

        $defaultCond = $this->settings !== null ? $this->settings->load()->defaultCondition() : 'Good';

        return $this->render($response, $actor, $q, $panel, [
            'action_type' => $panel !== '' ? $panel : 'assign',
            'asset_id' => $preselectAssetId > 0 ? (string) $preselectAssetId : '',
            'handover_date_ec' => EthiopianCalendar::today()->formatStorage(),
            'condition_label' => $defaultCond,
            'return_to' => $returnTo,
        ], [], 200);
    }

    public function submit(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];
        $action = (string) ($body['action'] ?? '');

        $permission = match ($action) {
            'record' => 'create',
            'acknowledge' => 'acknowledge',
            default => 'view',
        };
        $actor = $this->ctx->requireAccess('assets:custody', $permission);
        $returnTo = self::safeAssetReturn($body['return_to'] ?? null, '/asset/custody');

        if (!$this->ctx->validCsrf($body['_csrf'] ?? null)) {
            $this->ctx->flash('danger', Translator::text('assets.flash_detail_csrf'));
            return $this->ctx->redirect($response, $returnTo);
        }

        try {
            if ($action === 'record') {
                $result = $this->useCase->recordMovement($body, $actor['id'], $actor['display_name']);
                $flashKey = !empty($result['pending_approval'])
                    ? 'assets.flash_transfer_requested'
                    : 'assets.flash_custody_recorded';
                $this->ctx->flash('ok', Translator::text($flashKey, [
                    'ref' => $result['reference_code'],
                    'code' => $result['asset_number'],
                ]));
                return $this->ctx->redirect($response, $returnTo);
            }

            if ($action === 'acknowledge') {
                $recordId = (int) ($body['record_id'] ?? 0);
                $ackBy = (string) ($body['acknowledged_by'] ?? '');
                $ref = $this->useCase->acknowledge($recordId, $ackBy, $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('assets.flash_custody_acked', ['ref' => $ref]));
                return $this->ctx->redirect($response, $returnTo);
            }
        } catch (AssetValidationException $e) {
            if ($action === 'record') {
                $panel = (string) ($body['action_type'] ?? 'assign');
                if (!in_array($panel, ['assign', 'transfer', 'return'], true)) {
                    $panel = 'assign';
                }
                return $this->render($response, $actor, $request->getQueryParams(), $panel, $body, $e->errors(), 422);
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
        array $formInput,
        array $errors,
        int $status,
    ): ResponseInterface {
        $search = trim((string) ($query['q'] ?? ''));
        $actionFilter = (string) ($query['action_type'] ?? '');
        $ackFilter = (string) ($query['ack'] ?? '');
        $page = max(1, (int) ($query['page'] ?? 1));

        $canCreate = $this->ctx->allows($actor['id'], 'assets:custody', 'create');
        $canAck = $this->ctx->allows($actor['id'], 'assets:custody', 'acknowledge');
        $showForm = $panel !== '' && $canCreate;

        $summary = $this->custody->summary();
        $result = $this->custody->search([
            'q' => $search,
            'action_type' => $actionFilter,
            'ack' => $ackFilter,
            'page' => $page,
        ]);

        return $this->ctx->renderView(
            $response,
            'assets/custody.php',
            $actor['display_name'],
            'custody',
            Translator::text('assets.cust_title'),
            Translator::text('assets.cust_desc'),
            [
                ['label' => Translator::text('common.brand_name'), 'href' => '/asset/dashboard'],
                ['label' => Translator::text('assets.nav_custody'), 'href' => null],
            ],
            [
                'summary' => $summary,
                'result' => $result,
                'search' => $search,
                'actionFilter' => $actionFilter,
                'ackFilter' => $ackFilter,
                'panel' => $panel,
                'showForm' => $showForm,
                'canCreate' => $canCreate,
                'canAck' => $canAck,
                'selectableAssets' => $showForm ? $this->custody->listSelectableAssets($panel === 'return') : [],
                'locations' => $showForm ? $this->locations->listAll(true, '', 'active', 'name_asc') : [],
                'conditions' => MaintenanceWorkflow::CONDITIONS,
                'formInput' => $formInput,
                'errors' => $errors,
                'requireTransferApproval' => $this->settings !== null && $this->settings->load()->requireTransferApproval(),
            ],
            $status,
            true,
            $showForm,
        );
    }

    /**
     * Renders the printable Custody Handover Certificate (A-08) in A4 portrait or
     * 60×40 mm custody label format (`?format=label`). Only completed custody rows exist.
     *
     * @param array<string, string> $args
     */
    public function certificate(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $actor = $this->ctx->requireAccess('assets:custody', 'view');
        $record = $this->custody->findForCertificate((int) ($args['id'] ?? 0));
        if ($record === null) {
            throw new HttpNotFoundException($request);
        }

        $q = $request->getQueryParams();
        $format = (is_string($q['format'] ?? null) && $q['format'] === 'label') ? 'label' : 'a4';
        $ref = (string) $record['reference_code'];
        $orgIdentity = $this->settings !== null
            ? $this->settings->load()->organizationIdentity()
            : ['name' => '', 'department' => '', 'address' => '', 'phone' => '', 'email' => ''];

        return $this->ctx->renderView(
            $response,
            'assets/custody-certificate.php',
            $actor['display_name'],
            'custody',
            Translator::text('assets.cert_page_title', ['ref' => $ref]),
            Translator::text('assets.cert_desc'),
            [],
            [
                'record' => $record,
                'format' => $format,
                'orgIdentity' => $orgIdentity,
                'qrPayload' => QrCodeRenderer::custodyPayload($ref),
                'printedEc' => EthiopianCalendar::formatUtcTimestamp(gmdate('Y-m-d H:i:s'), true),
                'canViewAsset' => $this->ctx->allows($actor['id'], 'assets:register', 'view'),
                'canViewDocuments' => $this->ctx->allows($actor['id'], 'documents:files', 'view'),
                'canViewApprovals' => $this->ctx->allows($actor['id'], 'assets:approvals', 'view'),
            ],
            200,
            false,
        );
    }

    /**
     * Streams the opaque SVG verification QR code (`QIDUS:CUSTODY:{ref}`) for A-08.
     *
     * @param array<string, string> $args
     */
    public function qrSvg(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $this->ctx->requireAccess('assets:custody', 'view');
        $id = (int) ($args['id'] ?? 0);
        $record = $id > 0 ? $this->custody->findById($id) : null;
        if ($record === null) {
            throw new HttpNotFoundException($request);
        }

        $payload = QrCodeRenderer::custodyPayload((string) $record['reference_code']);
        $svg = QrCodeRenderer::renderSvg($payload, true);

        $response->getBody()->write($svg);
        return $response
            ->withHeader('Content-Type', 'image/svg+xml; charset=utf-8')
            ->withHeader('Content-Security-Policy', "default-src 'none'; sandbox")
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('Cache-Control', 'private, max-age=3600');
    }

    private static function safeAssetReturn(mixed $candidate, string $fallback): string
    {
        $safe = Locale::safeReturnPath($candidate, $fallback);
        return str_starts_with($safe, '/asset/') ? $safe : $fallback;
    }
}
