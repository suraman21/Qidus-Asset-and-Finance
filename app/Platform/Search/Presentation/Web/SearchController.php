<?php

declare(strict_types=1);

namespace App\Platform\Search\Presentation\Web;

use App\Core\Security\AccessDeniedException;
use App\Modules\Assets\Presentation\Web\AssetWorkspaceContext;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\I18n\Translator;
use App\Platform\Search\Application\GlobalSearchUseCase;
use App\Platform\Search\Domain\SearchCatalog;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Shared Amharic-normalized Global Search controller (`GET /asset/search`).
 *
 * Blocks unauthenticated visitors and technical/Super Admin accounts (via
 * `requireBusinessUser()`), and requires at least one searchable entity `*:view`
 * permission. Strict CSP (`script-src 'none'`).
 */
final class SearchController
{
    public function __construct(
        private readonly AssetWorkspaceContext $ctx,
        private readonly GlobalSearchUseCase $useCase,
    ) {
    }

    public function index(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $actor = $this->ctx->requireBusinessUser();
        $allows = fn (string $res, string $act): bool => $this->ctx->allows($actor['id'], $res, $act);
        $authorizedTypes = SearchCatalog::authorizedTypes($allows);
        if ($authorizedTypes === []) {
            throw new AccessDeniedException('You do not have permission to search department records.');
        }

        $q = $request->getQueryParams();
        $rawQuery = is_string($q['q'] ?? null) ? $q['q'] : '';
        $rawModule = is_string($q['module'] ?? null) ? trim($q['module']) : '';
        $rawType = is_string($q['type'] ?? null) ? trim($q['type']) : '';
        $page = max(1, (int) ($q['page'] ?? 1));

        $result = $this->useCase->execute(
            rawQuery: $rawQuery,
            rawModule: $rawModule !== '' ? $rawModule : null,
            rawEntityType: $rawType !== '' ? $rawType : null,
            page: $page,
            allows: $allows,
        );

        $formattedDates = [];
        foreach ($result->hits as $hit) {
            $key = $hit->entityType . ':' . $hit->entityId;
            $formattedDates[$key] = $hit->sourceUpdatedAt !== ''
                ? EthiopianCalendar::formatUtcTimestamp($hit->sourceUpdatedAt, false)
                : '';
        }

        $title = $result->query->rawQuery !== ''
            ? Translator::text('search.page_title_query', ['query' => $result->query->rawQuery])
            : Translator::text('search.page_title');

        return $this->ctx->renderView(
            response: $response,
            viewFile: 'search/index.php',
            actorDisplay: $actor['display_name'],
            activeNav: 'search',
            pageTitle: $title,
            pageDescription: Translator::text('search.page_desc'),
            breadcrumbs: [
                ['label' => Translator::text('search.crumb_workspace'), 'href' => '/asset/dashboard'],
                ['label' => Translator::text('search.crumb_search'), 'href' => null],
            ],
            vars: [
                'result' => $result,
                'normalizer' => $this->useCase->normalizer(),
                'formattedDates' => $formattedDates,
                'authorizedModules' => SearchCatalog::authorizedModules($authorizedTypes),
                'searchBarQuery' => $result->query->rawQuery,
            ],
            status: 200,
            useShell: true,
            includeDatepickerJs: false,
        );
    }
}
