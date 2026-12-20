<?php

declare(strict_types=1);

namespace App\Modules\Assets\Presentation\Web;

use App\Modules\Assets\Application\UseCases\ManageAssetLabelTemplatesUseCase;
use App\Modules\Assets\Domain\AssetLabelTemplateDefinition;
use App\Modules\Assets\Domain\AssetValidationException;
use App\Modules\Assets\Infrastructure\Repositories\AssetLabelTemplateRepository;
use App\Platform\I18n\Translator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/** Administer versioned safe label-template definitions. */
final class AssetLabelTemplateController
{
    public function __construct(
        private readonly AssetWorkspaceContext $ctx,
        private readonly AssetLabelTemplateRepository $templates,
        private readonly ManageAssetLabelTemplatesUseCase $useCase,
    ) {
    }

    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->ctx->requireAccess('assets:settings', 'view');
        $query = $request->getQueryParams();
        $id = max(0, (int) ($query['edit'] ?? 0));
        $editing = $id > 0 ? $this->templates->find($id) : null;
        if ($editing === null || ($editing['status'] ?? null) === 'retired') {
            $editing = null;
            $id = 0;
        }
        return $this->render($response, $actor, $editing, [], [], 200, $id);
    }

    public function submit(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];
        $actor = $this->ctx->requireAccess('assets:settings', 'edit');
        if (!$this->ctx->validCsrf($body['_csrf'] ?? null)) {
            $this->ctx->flash('danger', Translator::text('assets.flash_detail_csrf'));
            return $this->ctx->redirect($response, '/asset/settings/label-templates');
        }

        $action = is_string($body['action'] ?? null) ? $body['action'] : '';
        $id = max(0, (int) ($body['id'] ?? 0));
        $definition = $this->decodeDefinition($body['definition_json'] ?? null);
        try {
            if ($action !== 'retire' && $definition === null) {
                throw new AssetValidationException(['definition_json' => 'The template definition is not valid JSON.']);
            }
            if ($action === 'create') {
                $this->useCase->create((string) ($body['template_key'] ?? ''), $definition, $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('assets.label_template_created'));
            } elseif ($action === 'update') {
                $this->useCase->update(
                    $id,
                    max(0, (int) ($body['row_version'] ?? 0)),
                    $definition,
                    $actor['id'],
                    $actor['display_name'],
                );
                $this->ctx->flash('ok', Translator::text('assets.label_template_updated'));
            } elseif ($action === 'retire') {
                $this->useCase->retire($id, $actor['id'], $actor['display_name']);
                $this->ctx->flash('ok', Translator::text('assets.label_template_retired'));
            } else {
                throw new AssetValidationException(['action' => 'Choose a valid template action.']);
            }
            return $this->ctx->redirect($response, '/asset/settings/label-templates');
        } catch (AssetValidationException $e) {
            $existing = $id > 0 ? $this->templates->find($id) : null;
            return $this->render($response, $actor, $existing, $definition ?? [], $e->errors(), 422, $id, $body);
        }
    }

    /** @param array{id:int,display_name:string} $actor
     *  @param ?array<string,mixed> $editing
     *  @param array<string,mixed> $definition
     *  @param array<string,string> $errors
     *  @param array<string,mixed> $formInput */
    private function render(
        ResponseInterface $response,
        array $actor,
        ?array $editing,
        array $definition,
        array $errors,
        int $status,
        int $editingId,
        array $formInput = [],
    ): ResponseInterface {
        $canEdit = $this->ctx->allows($actor['id'], 'assets:settings', 'edit');
        if ($definition === []) {
            $definition = $editing['definition'] ?? AssetLabelTemplateDefinition::standardDualCode();
            if ($editing === null) {
                $definition['name'] = '';
            }
        } else {
            $rawName = is_string($definition['name'] ?? null) ? $definition['name'] : '';
            $mode = in_array($definition['mode'] ?? null, ['standard_dual', 'compact_qr'], true)
                ? $definition['mode']
                : 'standard_dual';
            $normalized = AssetLabelTemplateDefinition::normalize($definition)['definition'];
            if (!is_array($normalized['components'] ?? null) || $normalized['components'] === []) {
                $normalized = $mode === 'compact_qr'
                    ? AssetLabelTemplateDefinition::compactQr()
                    : AssetLabelTemplateDefinition::standardDualCode();
            }
            $normalized['mode'] = $mode;
            $normalized['width_mm'] = $mode === 'compact_qr' ? 50.0 : 100.0;
            $normalized['height_mm'] = $mode === 'compact_qr' ? 30.0 : 50.0;
            if ($rawName !== '') {
                $normalized['name'] = $rawName;
            }
            $definition = $normalized;
        }
        $out = $this->ctx->renderView(
            response: $response,
            viewFile: 'assets/label-templates.php',
            actorDisplay: $actor['display_name'],
            activeNav: 'settings',
            pageTitle: Translator::text('assets.label_templates_title'),
            pageDescription: Translator::text('assets.label_templates_desc'),
            breadcrumbs: [
                ['label' => Translator::text('common.brand_name'), 'href' => '/asset/dashboard'],
                ['label' => Translator::text('assets.nav_settings'), 'href' => '/asset/settings'],
                ['label' => Translator::text('assets.label_templates_title'), 'href' => null],
            ],
            vars: [
                'templates' => $this->templates->listAll(),
                'editing' => $editing,
                'editingId' => $editingId,
                'definition' => $definition,
                'formInput' => $formInput,
                'errors' => $errors,
                'canEdit' => $canEdit,
                'csrfToken' => $this->ctx->csrfToken(),
                'standardPreset' => AssetLabelTemplateDefinition::standardDualCode(),
                'compactPreset' => AssetLabelTemplateDefinition::compactQr(),
            ],
            status: $status,
            useShell: true,
            includeDatepickerJs: false,
        );
        return $out->withHeader(
            'Content-Security-Policy',
            "default-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'; object-src 'none'; script-src 'self'; style-src 'self'; img-src 'self'; connect-src 'self'",
        );
    }

    /** @return ?array<string,mixed> */
    private function decodeDefinition(mixed $raw): ?array
    {
        if (!is_string($raw) || strlen($raw) > 100_000) {
            return null;
        }
        try {
            $definition = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
        return is_array($definition) ? $definition : null;
    }
}
