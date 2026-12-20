<?php

declare(strict_types=1);

namespace App\Modules\Assets\Presentation\Web;

use App\Modules\Assets\Application\UseCases\ManageAssetStockProfilesUseCase;
use App\Modules\Assets\Domain\AssetValidationException;
use App\Modules\Assets\Infrastructure\Repositories\AssetStockProfileRepository;
use App\Platform\I18n\Translator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** Administers named printer-independent label stock profiles. */
final class AssetStockProfileController
{
    public function __construct(
        private readonly AssetWorkspaceContext $ctx,
        private readonly AssetStockProfileRepository $profiles,
        private readonly ManageAssetStockProfilesUseCase $useCase,
    ) {
    }

    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->ctx->requireAccess('assets:settings', 'view');
        $query = $request->getQueryParams();
        $editId = max(0, (int) ($query['edit'] ?? 0));
        $editing = $editId > 0 ? $this->profiles->find($editId) : null;
        if (($editing['status'] ?? null) === 'retired') {
            $editing = null;
        }
        return $this->render($response, $actor, $editing ?? [], [], 200, $editing !== null ? $editId : 0);
    }

    public function submit(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];
        $action = trim((string) ($body['action'] ?? ''));
        $actor = $this->ctx->requireAccess('assets:settings', 'edit');
        if (!$this->ctx->validCsrf($body['_csrf'] ?? null)) {
            $this->ctx->flash('danger', Translator::text('assets.flash_detail_csrf'));
            return $this->ctx->redirect($response, '/asset/settings/stock-profiles');
        }

        $id = max(0, (int) ($body['id'] ?? 0));
        try {
            if ($action === 'create') {
                $this->useCase->createDraft($body, $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('assets.stock_profile_created'));
            } elseif ($action === 'update') {
                $this->useCase->update($id, $body, $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('assets.stock_profile_updated'));
            } elseif ($action === 'activate') {
                $this->useCase->activate($id, $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('assets.stock_profile_activated'));
            } elseif ($action === 'retire') {
                $this->useCase->retire($id, $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('assets.stock_profile_retired'));
            } else {
                throw new AssetValidationException(['action' => 'Choose a valid stock-profile action.']);
            }
            return $this->ctx->redirect($response, '/asset/settings/stock-profiles');
        } catch (AssetValidationException $e) {
            if ($id > 0) {
                $existing = $this->profiles->find($id);
                if ($existing !== null) {
                    $body['status'] = $existing['status'];
                }
            }
            return $this->render($response, $actor, $body, $e->errors(), 422, $id);
        }
    }

    /** @param array{id:int,display_name:string} $actor
     *  @param array<string,mixed> $formInput
     *  @param array<string,string> $errors */
    private function render(
        ResponseInterface $response,
        array $actor,
        array $formInput,
        array $errors,
        int $status,
        int $editingId = 0,
    ): ResponseInterface {
        return $this->ctx->renderView(
            response: $response,
            viewFile: 'assets/stock-profiles.php',
            actorDisplay: $actor['display_name'],
            activeNav: 'settings',
            pageTitle: Translator::text('assets.stock_profiles_title'),
            pageDescription: Translator::text('assets.stock_profiles_desc'),
            breadcrumbs: [
                ['label' => Translator::text('common.brand_name'), 'href' => '/asset/dashboard'],
                ['label' => Translator::text('assets.nav_settings'), 'href' => '/asset/settings'],
                ['label' => Translator::text('assets.stock_profiles_title'), 'href' => null],
            ],
            vars: [
                'profiles' => $this->profiles->listAll(),
                'formInput' => $formInput,
                'errors' => $errors,
                'editingId' => $editingId,
                'canEdit' => $this->ctx->allows($actor['id'], 'assets:settings', 'edit'),
            ],
            status: $status,
            useShell: true,
            includeDatepickerJs: false,
        );
    }
}
