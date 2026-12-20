<?php

declare(strict_types=1);

namespace App\Modules\Assets\Presentation\Web;

use App\Modules\Assets\Application\UseCases\ManageAssetUseCase;
use App\Modules\Assets\Domain\AssetStatusWorkflow;
use App\Modules\Assets\Domain\AssetValidationException;
use App\Modules\Assets\Infrastructure\Repositories\AssetCategoryRepository;
use App\Modules\Assets\Infrastructure\Repositories\AssetCustodyRepository;
use App\Modules\Assets\Infrastructure\Repositories\AssetLocationRepository;
use App\Modules\Assets\Infrastructure\Repositories\AssetMaintenanceRepository;
use App\Modules\Assets\Infrastructure\Repositories\AssetRepository;
use App\Modules\Assets\Infrastructure\Repositories\AssetLabelTemplateRepository;
use App\Modules\Assets\Infrastructure\Repositories\AssetStockProfileRepository;
use App\Modules\Assets\Application\UseCases\SelectAssetStockProfileUseCase;
use App\Modules\Assets\Infrastructure\Rendering\AssetLabelSvgRenderer;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\Calendar\EthiopianDate;
use App\Platform\Documents\Domain\DocumentCatalog;
use App\Platform\Documents\Infrastructure\DocumentRepository;
use App\Platform\I18n\Locale;
use App\Platform\I18n\Translator;
use App\Platform\Identification\QrCodeRenderer;
use App\Platform\Money\EtbMoney;
use App\Platform\Settings\Infrastructure\PlatformSettingsRepository;
use App\Platform\Pdf\Infrastructure\DompdfRenderer;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Slim\Exception\HttpNotFoundException;

/**
 * Handles A-04 Asset Details, edits, Symfony Workflow status transitions,
 * disposal requests, standalone SVG QR endpoint, and printable asset label.
 */
final class AssetDetailController
{
    public function __construct(
        private readonly AssetWorkspaceContext $ctx,
        private readonly AssetRepository $assets,
        private readonly AssetCategoryRepository $categories,
        private readonly AssetLocationRepository $locations,
        private readonly ManageAssetUseCase $manageUseCase,
        private readonly AssetCustodyRepository $custody,
        private readonly AssetMaintenanceRepository $maintenance,
        private readonly ?DocumentRepository $documents = null,
        private readonly ?AssetStockProfileRepository $stockProfiles = null,
        private readonly ?AssetLabelTemplateRepository $labelTemplates = null,
        private readonly ?PlatformSettingsRepository $settings = null,
        private readonly ?DompdfRenderer $pdfRenderer = null,
    ) {
    }

    /** @param array<string, string> $args */
    public function show(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $actor = $this->ctx->requireAccess('assets:register', 'view');
        $asset = $this->loadAssetOr404($request, (int) ($args['id'] ?? 0));
        $q = $request->getQueryParams();
        $tab = is_string($q['tab'] ?? null) ? $q['tab'] : 'overview';
        if (!in_array($tab, ['overview', 'custody', 'maintenance', 'documents', 'history', 'audit', 'label'], true)) {
            $tab = 'overview';
        }
        $tabPerm = match ($tab) {
            'custody' => ['assets:custody', 'view'],
            'maintenance' => ['assets:maintenance', 'view'],
            'documents' => ['documents:files', 'view'],
            'audit' => ['assets:audit', 'view'],
            default => null,
        };
        if ($tabPerm !== null && !$this->ctx->allows($actor['id'], $tabPerm[0], $tabPerm[1])) {
            throw new \App\Core\Security\AccessDeniedException('You do not have permission to view this asset tab.');
        }
        $panel = is_string($q['panel'] ?? null) ? $q['panel'] : '';
        if (!in_array($panel, ['', 'edit', 'status', 'dispose'], true)) {
            $panel = '';
        }

        return $this->renderDetail($response, $actor, $asset, $tab, $panel, [], []);
    }

    /** @param array<string, string> $args */
    public function handleAction(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $assetId = (int) ($args['id'] ?? 0);
        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];
        $action = (string) ($body['action'] ?? '');

        $permission = match ($action) {
            'update' => 'edit',
            'transition' => 'transition',
            'request_disposal' => 'dispose_request',
            default => 'view',
        };
        $actor = $this->ctx->requireAccess('assets:register', $permission);
        $asset = $this->loadAssetOr404($request, $assetId);

        if (!$this->ctx->validCsrf($body['_csrf'] ?? null)) {
            $this->ctx->flash('danger', Translator::text('assets.flash_detail_csrf'));
            return $this->ctx->redirect($response, '/asset/items/' . $assetId);
        }

        try {
            if ($action === 'update') {
                $this->manageUseCase->updateDetails($assetId, $body, $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('assets.flash_detail_updated', ['code' => (string) $asset['asset_number']]));
                return $this->ctx->redirect($response, '/asset/items/' . $assetId);
            }

            if ($action === 'transition') {
                $transition = trim((string) ($body['transition'] ?? ''));
                $note = (string) ($body['note'] ?? '');
                $next = $this->manageUseCase->transitionStatus($assetId, $transition, $note, $actor['id'], $actor['display_name']);
                $label = Locale::isAmharic()
                    ? Translator::text('assets.status_' . $next)
                    : AssetStatusWorkflow::meta($next)['label'];
                $this->ctx->flash('ok', Translator::text('assets.flash_detail_status', [
                    'code' => (string) $asset['asset_number'],
                    'status' => $label,
                ]));
                return $this->ctx->redirect($response, '/asset/items/' . $assetId);
            }

            if ($action === 'request_disposal') {
                $method = (string) ($body['disposal_method'] ?? '');
                $reason = (string) ($body['reason'] ?? '');
                $ref = $this->manageUseCase->requestDisposal($assetId, $method, $reason, $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('assets.flash_detail_disposal', ['ref' => $ref]));
                return $this->ctx->redirect($response, '/asset/items/' . $assetId);
            }
        } catch (AssetValidationException $e) {
            $panel = match ($action) {
                'update' => 'edit',
                'transition' => 'status',
                'request_disposal' => 'dispose',
                default => '',
            };
            return $this->renderDetail($response, $actor, $asset, 'overview', $panel, $e->errors(), $body, 422);
        }

        return $this->ctx->redirect($response, '/asset/items/' . $assetId);
    }

    /** @param array<string, string> $args */
    public function qrSvg(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $this->ctx->requireAccess('assets:register', 'view');
        $asset = $this->loadAssetOr404($request, (int) ($args['id'] ?? 0));
        $payload = QrCodeRenderer::assetPayload((string) $asset['asset_number']);
        $svg = QrCodeRenderer::renderSvg($payload, true);

        $response->getBody()->write($svg);
        return $response
            ->withHeader('Content-Type', 'image/svg+xml; charset=utf-8')
            ->withHeader('Content-Security-Policy', "default-src 'none'; sandbox")
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('Cache-Control', 'private, max-age=3600');
    }

    /** @param array<string, string> $args */
    public function printLabel(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $actor = $this->ctx->requireAccess('assets:register', 'view');
        $asset = $this->loadAssetOr404($request, (int) ($args['id'] ?? 0));

        $stockCandidates = $this->stockProfiles !== null
            ? (new SelectAssetStockProfileUseCase($this->stockProfiles))->listCandidates()
            : [];
        $activeTemplates = $this->labelTemplates?->listAll(false) ?? [];

        return $this->ctx->renderView(
            $response,
            'assets/label.php',
            $actor['display_name'],
            'register',
            Translator::text('assets.label_page_title', ['code' => (string) $asset['asset_number']]),
            Translator::text('assets.label_desc'),
            [],
            [
                'asset' => $asset,
                'qrPayload' => QrCodeRenderer::assetPayload((string) $asset['asset_number']),
                'stockCandidates' => $stockCandidates,
                'activeLabelTemplates' => $activeTemplates,
            ],
            200,
            false,
        );
    }

    /** @param array<string, string> $args */
    public function printLabelSvg(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $this->ctx->requireAccess('assets:register', 'view');
        try {
            $label = $this->generateSelectedLabel($request, $args);
            $response->getBody()->write($label['svg']);
            return $response
                ->withHeader('Content-Type', 'image/svg+xml; charset=utf-8')
                ->withHeader('Content-Disposition', 'inline; filename="asset-' . rawurlencode($label['asset_number']) . '-label.svg"')
                ->withHeader('Content-Security-Policy', "default-src 'none'; sandbox")
                ->withHeader('X-Content-Type-Options', 'nosniff')
                ->withHeader('Cache-Control', 'private, no-store');
        } catch (AssetValidationException $e) {
            return $this->labelPrintError($response, $e->firstError(), 422);
        } catch (InvalidArgumentException $e) {
            return $this->labelPrintError($response, $e->getMessage(), 422);
        }
    }

    /** @param array<string, string> $args */
    public function printLabelPdf(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $this->ctx->requireAccess('assets:register', 'view');
        try {
            $label = $this->generateSelectedLabel($request, $args);
            if ($this->pdfRenderer === null) {
                return $this->labelPrintError($response, 'PDF output is not configured on this installation.', 503);
            }
            $svg = str_replace('font-family="sans-serif"', 'font-family="NotoEthiopic, sans-serif"', $label['svg']);
            $svgDataUri = 'data:image/svg+xml;base64,' . base64_encode($svg);
            $html = '<!doctype html><html><head><meta charset="utf-8"><style>'
                . '@page{margin:0}html,body{width:100%;height:100%;margin:0;padding:0}img{display:block;width:100%;height:100%}</style></head><body>'
                . '<img src="' . $svgDataUri . '" alt="Asset label">'
                . '</body></html>';
            $pdf = $this->pdfRenderer->renderAtPhysicalSize($html, $label['page_width_mm'], $label['page_height_mm']);
            $response->getBody()->write($pdf);
            return $response
                ->withHeader('Content-Type', 'application/pdf')
                ->withHeader('Content-Disposition', 'inline; filename="asset-' . rawurlencode($label['asset_number']) . '-label.pdf"')
                ->withHeader('X-Content-Type-Options', 'nosniff')
                ->withHeader('Cache-Control', 'private, no-store');
        } catch (AssetValidationException $e) {
            return $this->labelPrintError($response, $e->firstError(), 422);
        } catch (InvalidArgumentException $e) {
            return $this->labelPrintError($response, $e->getMessage(), 422);
        } catch (\RuntimeException) {
            return $this->labelPrintError($response, 'PDF generation is temporarily unavailable on this installation.', 503);
        }
    }

    /** @param array<string, string> $args @return array{svg:string,asset_number:string,page_width_mm:float,page_height_mm:float} */
    private function generateSelectedLabel(ServerRequestInterface $request, array $args): array
    {
        $asset = $this->loadAssetOr404($request, (int) ($args['id'] ?? 0));
        $query = $request->getQueryParams();
        $profileId = filter_var($query['stock_profile_id'] ?? null, FILTER_VALIDATE_INT);
        $templateId = filter_var($query['template_id'] ?? null, FILTER_VALIDATE_INT);
        $copies = filter_var($query['copies'] ?? '1', FILTER_VALIDATE_INT);
        if ($profileId === false || $profileId === null || $profileId < 1
            || $templateId === false || $templateId === null || $templateId < 1
            || $copies === false || $copies === null || $copies < 1 || $copies > 100
            || $this->stockProfiles === null || $this->labelTemplates === null) {
            throw new AssetValidationException(['selection' => 'Choose an active printable stock profile, template and valid copy count.']);
        }

        $profile = (new SelectAssetStockProfileUseCase($this->stockProfiles))->requirePrintable($profileId);
        $template = $this->labelTemplates->find($templateId);
        if ($template === null || ($template['status'] ?? null) !== 'active') {
            throw new AssetValidationException(['template' => 'Choose an active label template.']);
        }
        $settings = $this->settings?->load();
        $organization = $settings === null ? [] : [
            'organization_name' => $settings->orgName(),
            'department' => $settings->departmentName(),
        ];
        $svg = (new AssetLabelSvgRenderer())->render($template, $profile, $asset, $organization, $copies);
        if ($profile['media_type'] === 'sheet') {
            $pageWidth = (float) $profile['sheet_width_mm'];
            $pageHeight = (float) $profile['sheet_height_mm'];
        } else {
            $pageWidth = (float) $profile['roll_width_mm'];
            $feedLength = $profile['roll_feed_direction'] === 'height_first'
                ? (float) $profile['label_width_mm']
                : (float) $profile['label_height_mm'];
            $gap = $profile['roll_continuous_media'] ? 0.0 : (float) $profile['roll_gap_mm'];
            $pageHeight = $copies * $feedLength + max(0, $copies - 1) * $gap;
        }
        return [
            'svg' => $svg,
            'asset_number' => (string) $asset['asset_number'],
            'page_width_mm' => $pageWidth,
            'page_height_mm' => $pageHeight,
        ];
    }

    private function labelPrintError(ResponseInterface $response, string $message, int $status): ResponseInterface
    {
        $response->getBody()->write('<!doctype html><meta charset="utf-8"><title>Label unavailable</title><p>'
            . htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>');
        return $response
            ->withStatus($status)
            ->withHeader('Content-Type', 'text/html; charset=utf-8')
            ->withHeader('Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; sandbox")
            ->withHeader('X-Content-Type-Options', 'nosniff');
    }

    /**
     * @param array{id:int, display_name:string} $actor
     * @param array<string, mixed> $asset
     * @param array<string, string> $errors
     * @param array<string, mixed> $formInput
     */
    private function renderDetail(
        ResponseInterface $response,
        array $actor,
        array $asset,
        string $tab,
        string $panel,
        array $errors,
        array $formInput,
        int $status = 200,
    ): ResponseInterface {
        $assetId = (int) $asset['id'];
        $metrics = EtbMoney::straightLineMetrics(
            (int) $asset['acquisition_cost_cents'],
            (int) $asset['residual_value_cents'],
            (int) $asset['accumulated_depreciation_cents'],
            $asset['depreciation_method'] === 'straight_line' ? ($asset['useful_life_months'] ?? null) : null,
        );

        $endDateEc = null;
        if ($asset['depreciation_method'] === 'straight_line' && !empty($asset['useful_life_months']) && !empty($asset['acquisition_date_ec'])) {
            try {
                $start = EthiopianDate::parse((string) $asset['acquisition_date_ec']);
                $endDateEc = $start->addMonths((int) $asset['useful_life_months'])->formatDisplay();
            } catch (InvalidArgumentException) {
            }
        }

        $canViewCustody = $this->ctx->allows($actor['id'], 'assets:custody', 'view');
        $canViewMaintenance = $this->ctx->allows($actor['id'], 'assets:maintenance', 'view');
        $canViewAudit = $this->ctx->allows($actor['id'], 'assets:audit', 'view');
        $canViewApprovals = $this->ctx->allows($actor['id'], 'assets:approvals', 'view');
        $canViewDocuments = $this->ctx->allows($actor['id'], 'documents:files', 'view');

        $events = $this->assets->findEvents($assetId);
        $requests = $this->assets->findRequests($assetId);
        $auditRows = $canViewAudit ? $this->assets->findAuditTrail($assetId) : [];
        $custodyRecords = $canViewCustody ? $this->custody->findByAsset($assetId) : [];
        $maintenanceRecords = $canViewMaintenance ? $this->maintenance->findByAsset($assetId) : [];
        $assetDocuments = ($canViewDocuments && $this->documents !== null && $tab === 'documents')
            ? $this->documents->listForEntity(DocumentCatalog::TYPE_ASSET, $assetId)
            : [];
        $documentCount = ($canViewDocuments && $this->documents !== null)
            ? ($tab === 'documents' ? count($assetDocuments) : $this->documents->countForEntity(DocumentCatalog::TYPE_ASSET, $assetId))
            : 0;
        $hasPendingDisposal = false;
        foreach ($requests as $req) {
            if ($req['request_type'] === 'disposal' && $req['status'] === 'pending') {
                $hasPendingDisposal = true;
                break;
            }
        }

        $isDisposed = $asset['status'] === AssetStatusWorkflow::STATUS_DISPOSED;
        $canEdit = $this->ctx->allows($actor['id'], 'assets:register', 'edit') && !$isDisposed;
        $canTransition = $this->ctx->allows($actor['id'], 'assets:register', 'transition');
        $canDispose = $this->ctx->allows($actor['id'], 'assets:register', 'dispose_request')
            && !$isDisposed
            && !$hasPendingDisposal;
        $canCustody = $this->ctx->allows($actor['id'], 'assets:custody', 'create') && !$isDisposed;
        $canMaintenance = $this->ctx->allows($actor['id'], 'assets:maintenance', 'create') && !$isDisposed;
        $canDecideApprovals = $this->ctx->allows($actor['id'], 'assets:approvals', 'approve')
            || $this->ctx->allows($actor['id'], 'assets:approvals', 'reject');

        return $this->ctx->renderView(
            $response,
            'assets/detail.php',
            $actor['display_name'],
            'register',
            (string) $asset['name'] . ' · ' . (string) $asset['asset_number'],
            Translator::text('assets.detail_desc'),
            [
                ['label' => Translator::text('common.brand_name'), 'href' => '/asset/dashboard'],
                ['label' => Translator::text('assets.nav_register'), 'href' => '/asset/register'],
                ['label' => (string) $asset['asset_number'], 'href' => null],
            ],
            [
                'asset' => $asset,
                'metrics' => $metrics,
                'endDateEc' => $endDateEc,
                'events' => $events,
                'requests' => $requests,
                'auditRows' => $auditRows,
                'custodyRecords' => $custodyRecords,
                'maintenanceRecords' => $maintenanceRecords,
                'allowedTransitions' => AssetStatusWorkflow::allowedTransitions((string) $asset['status']),
                'disposalMethods' => ManageAssetUseCase::DISPOSAL_METHODS,
                'hasPendingDisposal' => $hasPendingDisposal,
                'canEdit' => $canEdit,
                'canTransition' => $canTransition,
                'canDispose' => $canDispose,
                'canCustody' => $canCustody,
                'canMaintenance' => $canMaintenance,
                'canDecideApprovals' => $canDecideApprovals,
                'canViewCustody' => $canViewCustody,
                'canViewMaintenance' => $canViewMaintenance,
                'canViewAudit' => $canViewAudit,
                'canViewApprovals' => $canViewApprovals,
                'canViewDocuments' => $canViewDocuments,
                'canUploadDocuments' => $this->ctx->allows($actor['id'], 'documents:files', 'upload') && ($this->ctx->allows($actor['id'], 'assets:register', 'edit') || $this->ctx->allows($actor['id'], 'assets:register', 'create')),
                'canDeleteDocuments' => $this->ctx->allows($actor['id'], 'documents:files', 'delete') && !$isDisposed && ($this->ctx->allows($actor['id'], 'assets:register', 'edit') || $this->ctx->allows($actor['id'], 'assets:register', 'create')),
                'documentsLocked' => $isDisposed,
                'assetDocuments' => $assetDocuments,
                'documentCount' => $documentCount,
                'canViewLocations' => $this->ctx->allows($actor['id'], 'assets:locations', 'view'),
                'categories' => $panel === 'edit' ? $this->categories->listAll(false) : [],
                'locations' => $panel === 'edit' ? $this->locations->listAll(false, '', '', 'name_asc') : [],
                'tab' => $tab,
                'panel' => $panel,
                'errors' => $errors,
                'formInput' => $formInput,
                'qrPayload' => QrCodeRenderer::assetPayload((string) $asset['asset_number']),
                'createdEc' => EthiopianCalendar::formatUtcTimestamp((string) $asset['created_at'], true),
            ],
            $status,
            true,
            $panel === 'edit' && $canEdit,
        );
    }

    /** @return array<string, mixed> */
    private function loadAssetOr404(ServerRequestInterface $request, int $id): array
    {
        if ($id < 1) {
            throw new HttpNotFoundException($request);
        }
        $asset = $this->assets->findById($id);
        if ($asset === null) {
            throw new HttpNotFoundException($request);
        }
        return $asset;
    }
}
