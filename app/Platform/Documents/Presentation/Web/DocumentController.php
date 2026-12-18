<?php

declare(strict_types=1);

namespace App\Platform\Documents\Presentation\Web;

use App\Core\Security\AccessDeniedException;
use App\Modules\Assets\Presentation\Web\AssetWorkspaceContext;
use App\Platform\Documents\Application\ManageDocumentsUseCase;
use App\Platform\Documents\Domain\DocumentCatalog;
use App\Platform\Documents\Domain\DocumentFileValidator;
use App\Platform\Documents\Domain\DocumentValidationException;
use App\Platform\Documents\Infrastructure\DocumentRepository;
use App\Platform\I18n\Translator;
use App\Platform\Storage\FileStorageInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;
use Slim\Exception\HttpNotFoundException;
use Slim\Psr7\Stream;
use Throwable;

/**
 * Shared Document Centre & private file delivery controller (PRD §5.6, §9.2, §12.4, AC-19).
 *
 * Enforces:
 * - authentication + documents:files:* Casbin check + super_admin technical isolation
 * - object-level parent-entity Casbin view/write checks on every list, upload, download, and delete
 * - CSRF protection on all state-changing POST endpoints
 * - strict download security headers (nosniff, sandbox CSP, no-store, RFC 5987 Content-Disposition)
 * - inline rendering allowed strictly for verified raster images (jpg/png/webp)
 */
final class DocumentController
{
    public function __construct(
        private readonly AssetWorkspaceContext $ctx,
        private readonly DocumentRepository $repository,
        private readonly FileStorageInterface $storage,
        private readonly ManageDocumentsUseCase $useCase,
        private readonly DocumentFileValidator $validator,
    ) {
    }

    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->ctx->requireAccess('documents:files', 'view');
        $q = $request->getQueryParams();
        $panel = is_string($q['panel'] ?? null) && $q['panel'] === 'upload' ? 'upload' : '';
        $prefillType = is_string($q['entity_type'] ?? null) ? trim($q['entity_type']) : '';
        $prefillCode = is_string($q['entity_code'] ?? null) ? trim($q['entity_code']) : '';

        return $this->renderIndex($response, $actor, $q, $panel, [
            'entity_type' => DocumentCatalog::isValidEntityType($prefillType) ? $prefillType : DocumentCatalog::TYPE_GENERAL,
            'entity_code' => $prefillCode,
        ], [], 200);
    }

    public function upload(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->ctx->requireAccess('documents:files', 'upload');
        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];
        $files = $request->getUploadedFiles();

        $q = $request->getQueryParams();
        $returnTo = DocumentCatalog::safeReturnPath($body['return_to'] ?? $q['return_to'] ?? null, '/asset/documents');
        $fromHub = ($returnTo === '/asset/documents' || str_starts_with($returnTo, '/asset/documents?'));

        // Handle PHP post_max_size overflow where $_POST and $_FILES arrive completely empty.
        $contentLength = (int) $request->getHeaderLine('Content-Length');
        $contentType = strtolower($request->getHeaderLine('Content-Type'));
        if ($body === [] && $files === [] && $contentLength > 0 && str_contains($contentType, 'multipart/form-data')) {
            $msg = 'The selected file exceeds the maximum allowed upload size.';
            if ($fromHub) {
                return $this->renderIndex($response, $actor, [], 'upload', [], ['file' => $msg], 422);
            }
            $this->ctx->flash('danger', Translator::message($msg));
            return $this->ctx->redirect($response, $returnTo);
        }

        if (!$this->ctx->validCsrf($body['_csrf'] ?? null)) {
            $this->ctx->flash('danger', Translator::text('documents.flash_csrf'));
            return $this->ctx->redirect($response, $returnTo);
        }

        $entityType = trim((string) ($body['entity_type'] ?? DocumentCatalog::TYPE_GENERAL));
        $allows = fn (string $res, string $act): bool => $this->ctx->allows($actor['id'], $res, $act);
        if (DocumentCatalog::isValidEntityType($entityType) && !DocumentCatalog::canWriteEntityType($entityType, $allows)) {
            throw new AccessDeniedException('You do not have permission to attach documents to this record type.');
        }

        $uploaded = $files['file'] ?? null;
        if (!$uploaded instanceof UploadedFileInterface) {
            $err = ['file' => 'Choose a file to upload.'];
            if ($fromHub) {
                return $this->renderIndex($response, $actor, [], 'upload', $body, $err, 422);
            }
            $this->ctx->flash('danger', Translator::message($err['file']));
            return $this->ctx->redirect($response, $returnTo);
        }

        $uploadErr = DocumentFileValidator::mapUploadError($uploaded->getError());
        if ($uploadErr !== null) {
            $err = ['file' => $uploadErr];
            if ($fromHub) {
                return $this->renderIndex($response, $actor, [], 'upload', $body, $err, 422);
            }
            $this->ctx->flash('danger', Translator::message($uploadErr));
            return $this->ctx->redirect($response, $returnTo);
        }

        $staged = tempnam(sys_get_temp_dir(), 'qidus_up_');
        if ($staged === false) {
            $this->ctx->flash('danger', Translator::text('documents.flash_stage_err'));
            return $this->ctx->redirect($response, $returnTo);
        }

        try {
            $uploaded->moveTo($staged);
            $clientName = (string) ($uploaded->getClientFilename() ?? 'document');
            $doc = $this->useCase->upload($staged, $clientName, $body, $actor['id'], $actor['display_name']);
            $this->ctx->flash('ok', Translator::text('documents.flash_uploaded', [
                'code' => (string) $doc['document_number'],
                'title' => (string) $doc['title'],
            ]));
            return $this->ctx->redirect($response, $returnTo);
        } catch (DocumentValidationException $e) {
            if ($fromHub) {
                return $this->renderIndex($response, $actor, [], 'upload', $body, $e->errors(), 422);
            }
            $this->ctx->flash('danger', Translator::message($e->firstError()));
            return $this->ctx->redirect($response, $returnTo);
        } catch (Throwable $e) {
            error_log('QIDUS document upload failure: ' . $e->getMessage());
            $this->ctx->flash('danger', Translator::text('documents.flash_upload_failed'));
            return $this->ctx->redirect($response, $returnTo);
        } finally {
            @unlink($staged);
        }
    }

    /** @param array<string, string> $args */
    public function download(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $actor = $this->ctx->requireAccess('documents:files', 'view');
        $id = (int) ($args['id'] ?? 0);
        if ($id < 1) {
            throw new HttpNotFoundException($request);
        }

        $doc = $this->repository->findById($id);
        if ($doc === null) {
            throw new HttpNotFoundException($request);
        }

        $allows = fn (string $res, string $act): bool => $this->ctx->allows($actor['id'], $res, $act);
        if (!DocumentCatalog::canViewEntityType((string) $doc['entity_type'], $allows)) {
            throw new AccessDeniedException('You do not have permission to access this document.');
        }

        $stream = $this->storage->readStream((string) $doc['storage_key']);
        if ($stream === null) {
            throw new HttpNotFoundException($request);
        }

        $q = $request->getQueryParams();
        $inline = (($q['inline'] ?? '') === '1') && (bool) $doc['is_image'];

        if (!$inline) {
            try {
                $this->useCase->recordDownload($doc, $actor['id'], $actor['display_name']);
            } catch (Throwable) {
                // Do not block authorized downloads if audit logging fails transiently.
            }
        }

        $disposition = DocumentFileValidator::contentDisposition((string) $doc['original_filename'], $inline);

        return $response
            ->withStatus(200)
            ->withHeader('Content-Type', (string) $doc['mime_type'])
            ->withHeader('Content-Disposition', $disposition)
            ->withHeader('Content-Length', (string) $doc['size_bytes'])
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('Content-Security-Policy', "default-src 'none'; sandbox")
            ->withHeader('Cache-Control', 'no-store, private')
            ->withHeader('X-Robots-Tag', 'noindex, nofollow')
            ->withBody(new Stream($stream));
    }

    /** @param array<string, string> $args */
    public function delete(ServerRequestInterface $request, ResponseInterface $response, array $args): ResponseInterface
    {
        $actor = $this->ctx->requireAccess('documents:files', 'delete');
        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];
        $returnTo = DocumentCatalog::safeReturnPath($body['return_to'] ?? null, '/asset/documents');

        if (!$this->ctx->validCsrf($body['_csrf'] ?? null)) {
            $this->ctx->flash('danger', Translator::text('documents.flash_csrf'));
            return $this->ctx->redirect($response, $returnTo);
        }

        $id = (int) ($args['id'] ?? 0);
        if ($id < 1) {
            throw new HttpNotFoundException($request);
        }

        $doc = $this->repository->findById($id);
        if ($doc === null) {
            throw new HttpNotFoundException($request);
        }

        $allows = fn (string $res, string $act): bool => $this->ctx->allows($actor['id'], $res, $act);
        $entityType = (string) $doc['entity_type'];
        if (!DocumentCatalog::canViewEntityType($entityType, $allows) || !DocumentCatalog::canWriteEntityType($entityType, $allows)) {
            throw new AccessDeniedException('You do not have permission to delete documents for this record type.');
        }

        try {
            $reason = is_string($body['reason'] ?? null) ? $body['reason'] : null;
            $this->useCase->delete($doc, $reason, $actor['id'], $actor['display_name']);
            $this->ctx->flash('ok', Translator::text('documents.flash_deleted', [
                'code' => (string) $doc['document_number'],
            ]));
        } catch (DocumentValidationException $e) {
            $this->ctx->flash('danger', Translator::message($e->firstError()));
        }

        return $this->ctx->redirect($response, $returnTo);
    }

    /**
     * @param array{id:int, display_name:string} $actor
     * @param array<string, mixed> $query
     * @param array<string, mixed> $formInput
     * @param array<string, string> $errors
     */
    private function renderIndex(
        ResponseInterface $response,
        array $actor,
        array $query,
        string $panel,
        array $formInput,
        array $errors,
        int $status,
    ): ResponseInterface {
        $allows = fn (string $res, string $act): bool => $this->ctx->allows($actor['id'], $res, $act);
        $allowedViewTypes = DocumentCatalog::allowedViewTypes($allows);
        $canUpload = $this->ctx->allows($actor['id'], 'documents:files', 'upload');
        $canDelete = $this->ctx->allows($actor['id'], 'documents:files', 'delete');
        $allowedWriteTypes = ($canUpload || $canDelete) ? DocumentCatalog::allowedWriteTypes($allows) : [];
        $deletableTypes = $canDelete ? $allowedWriteTypes : [];

        $search = is_string($query['q'] ?? null) ? trim($query['q']) : '';
        $entityTypeFilter = is_string($query['entity_type'] ?? null) ? trim($query['entity_type']) : '';
        if ($entityTypeFilter !== '' && !in_array($entityTypeFilter, $allowedViewTypes, true)) {
            $entityTypeFilter = '';
        }
        $categoryFilter = is_string($query['category'] ?? null) ? trim($query['category']) : '';
        if ($categoryFilter !== '' && !DocumentCatalog::isValidCategory($categoryFilter)) {
            $categoryFilter = '';
        }
        $page = max(1, (int) ($query['page'] ?? 1));

        $summary = $this->repository->summary($allowedViewTypes);
        $result = $this->repository->search($allowedViewTypes, [
            'q' => $search,
            'entity_type' => $entityTypeFilter,
            'category' => $categoryFilter,
        ], $page, DocumentRepository::DEFAULT_PER_PAGE);

        // Compute per-row retention/delete permission for the visible page.
        $rows = [];
        foreach ($result['items'] as $row) {
            $rowType = (string) $row['entity_type'];
            $row['can_delete'] = in_array($rowType, $deletableTypes, true);
            $rows[] = $row;
        }
        $result['items'] = $rows;

        $showUpload = $canUpload && ($panel === 'upload');
        $hints = ($showUpload && $allowedWriteTypes !== [])
            ? $this->repository->listRecentReferenceHints($allowedWriteTypes, 12)
            : [];

        return $this->ctx->renderView(
            response: $response,
            viewFile: 'documents/index.php',
            actorDisplay: $actor['display_name'],
            activeNav: 'documents',
            pageTitle: Translator::text('documents.page_title'),
            pageDescription: Translator::text('documents.page_desc'),
            breadcrumbs: [
                ['label' => Translator::text('common.brand_name'), 'href' => '/asset/dashboard'],
                ['label' => Translator::text('assets.nav_document_centre'), 'href' => null],
            ],
            vars: [
                'summary' => $summary,
                'result' => $result,
                'search' => $search,
                'entityTypeFilter' => $entityTypeFilter,
                'categoryFilter' => $categoryFilter,
                'allowedViewTypes' => $allowedViewTypes,
                'allowedWriteTypes' => $allowedWriteTypes,
                'categories' => DocumentCatalog::CATEGORIES,
                'canUpload' => $canUpload,
                'canDelete' => $canDelete,
                'showUpload' => $showUpload,
                'hints' => $hints,
                'formInput' => $formInput,
                'errors' => $errors,
                'maxBytes' => $this->validator->maxBytes(),
            ],
            status: $status,
        );
    }
}
