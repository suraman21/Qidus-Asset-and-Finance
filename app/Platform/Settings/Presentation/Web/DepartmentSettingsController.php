<?php

declare(strict_types=1);

namespace App\Platform\Settings\Presentation\Web;

use App\Modules\Assets\Presentation\Web\AssetWorkspaceContext;
use App\Platform\I18n\Translator;
use App\Platform\Settings\Application\SaveDepartmentSettingsUseCase;
use App\Platform\Settings\Domain\DepartmentSettingsCatalog;
use App\Platform\Settings\Infrastructure\PlatformSettingsRepository;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Handles `/asset/settings` — Asset & Inventory department settings (PRD §7.2, §14, AST-03).
 *
 * Strict Casbin RBAC (`assets:settings:view` for read-only inspection, `assets:settings:edit`
 * for saving). Super Administrators are blocked. Strict CSP (`script-src 'none'`).
 */
final class DepartmentSettingsController
{
    public function __construct(
        private readonly AssetWorkspaceContext $ctx,
        private readonly PlatformSettingsRepository $repository,
        private readonly SaveDepartmentSettingsUseCase $useCase,
    ) {
    }

    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->ctx->requireAccess('assets:settings', 'view');
        $snapshot = $this->repository->load();
        return $this->render(
            $response,
            $actor,
            DepartmentSettingsCatalog::toFormInput($snapshot->values, DepartmentSettingsCatalog::departmentKeys()),
            [],
            $snapshot->lastUpdatedAt,
            $snapshot->lastUpdatedBy,
            200,
        );
    }

    public function submit(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->ctx->requireAccess('assets:settings', 'edit');
        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];

        if (!$this->ctx->validCsrf($body['_csrf'] ?? null)) {
            $this->ctx->flash('danger', Translator::text('assets.flash_detail_csrf'));
            return $this->ctx->redirect($response, '/asset/settings');
        }

        $result = $this->useCase->save($body, $actor['id'], $actor['display_name']);
        if (!$result['ok']) {
            $snapshot = $this->repository->load();
            return $this->render(
                $response,
                $actor,
                $this->normalizePostedInput($body),
                $result['errors'],
                $snapshot->lastUpdatedAt,
                $snapshot->lastUpdatedBy,
                422,
            );
        }

        $changedCount = count($result['changed']);
        if ($changedCount === 0) {
            $this->ctx->flash('ok', Translator::text('assets.set_flash_unchanged'));
        } else {
            $this->ctx->flash('ok', Translator::text('assets.set_flash_saved', [
                'count' => number_format($changedCount),
            ]));
        }
        return $this->ctx->redirect($response, '/asset/settings');
    }

    /**
     * @param array{id:int, display_name:string} $actor
     * @param array<string, string> $formInput
     * @param array<string, string> $errors
     */
    private function render(
        ResponseInterface $response,
        array $actor,
        array $formInput,
        array $errors,
        ?string $lastUpdatedAt,
        ?string $lastUpdatedBy,
        int $status,
    ): ResponseInterface {
        $canEdit = $this->ctx->allows($actor['id'], 'assets:settings', 'edit');
        $counts = $this->repository->relatedCounts();

        return $this->ctx->renderView(
            response: $response,
            viewFile: 'assets/settings.php',
            actorDisplay: $actor['display_name'],
            activeNav: 'settings',
            pageTitle: Translator::text('assets.set_title'),
            pageDescription: Translator::text('assets.set_desc'),
            breadcrumbs: [
                ['label' => Translator::text('common.brand_name'), 'href' => $this->ctx->allows($actor['id'], 'assets:dashboard', 'view') ? '/asset/dashboard' : null],
                ['label' => Translator::text('assets.group_workspace'), 'href' => null],
                ['label' => Translator::text('assets.nav_settings'), 'href' => null],
            ],
            vars: [
                'formInput' => $formInput,
                'errors' => $errors,
                'canEdit' => $canEdit,
                'conditions' => DepartmentSettingsCatalog::CONDITIONS,
                'depreciationMethods' => DepartmentSettingsCatalog::DEPRECIATION_METHODS,
                'lastUpdatedAt' => $lastUpdatedAt,
                'lastUpdatedBy' => $lastUpdatedBy,
                'counts' => $counts,
                'canNumbering' => $this->ctx->allows($actor['id'], 'assets:numbering', 'view'),
                'canCategories' => $this->ctx->allows($actor['id'], 'assets:categories', 'view'),
                'canLocations' => $this->ctx->allows($actor['id'], 'assets:locations', 'view'),
                'canSuppliers' => $this->ctx->allows($actor['id'], 'procurement:suppliers', 'view'),
                'canAudit' => $this->ctx->allows($actor['id'], 'assets:audit', 'view'),
                'canReports' => $this->ctx->allows($actor['id'], 'assets:register', 'view')
                    || $this->ctx->allows($actor['id'], 'assets:locations', 'view')
                    || $this->ctx->allows($actor['id'], 'assets:approvals', 'view')
                    || $this->ctx->allows($actor['id'], 'inventory:items', 'view')
                    || $this->ctx->allows($actor['id'], 'procurement:requests', 'view')
                    || $this->ctx->allows($actor['id'], 'procurement:orders', 'view')
                    || $this->ctx->allows($actor['id'], 'procurement:receipts', 'view'),
            ],
            status: $status,
            useShell: true,
            includeDatepickerJs: false,
        );
    }

    /**
     * @param array<string, mixed> $body
     * @return array<string, string>
     */
    private function normalizePostedInput(array $body): array
    {
        $out = [];
        foreach (DepartmentSettingsCatalog::departmentKeys() as $key) {
            $def = DepartmentSettingsCatalog::DEFINITIONS[$key];
            $field = $def['field'];
            if ($def['type'] === 'bool') {
                $out[$field] = !empty($body[$field]) ? '1' : '0';
            } else {
                $out[$field] = is_scalar($body[$field] ?? null) ? (string) $body[$field] : '';
            }
        }
        return $out;
    }
}
