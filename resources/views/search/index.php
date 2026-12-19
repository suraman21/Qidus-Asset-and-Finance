<?php

declare(strict_types=1);

use App\Platform\I18n\Translator;
use App\Platform\Search\Domain\AmharicNormalizer;
use App\Platform\Search\Domain\SearchCatalog;
use App\Platform\Search\Domain\SearchHighlighter;
use App\Platform\Search\Domain\SearchResult;
use App\Platform\Search\Domain\TextNormalizerInterface;

/**
 * Shared Amharic-normalized Global Search view (`GET /asset/search`).
 * Strict CSP (`script-src 'none'`, zero inline scripts/styles/handlers).
 *
 * @var SearchResult $result
 * @var TextNormalizerInterface $normalizer
 * @var array<string, string> $formattedDates
 * @var list<string> $authorizedModules
 * @var string $iconSprite
 * @var callable(mixed): string $e
 */
$te = static fn (string $k, array $p = []): string => Translator::e($k, $p);
$query = $result->query;
$hasQuery = !$query->isEmpty();
$currentPage = $result->totalPages > 0 ? max(1, min($result->totalPages, $query->page)) : 1;

$buildUrl = static function (array $overrides = []) use ($query): string {
    $params = [];
    $qVal = array_key_exists('q', $overrides) ? $overrides['q'] : $query->rawQuery;
    if (is_string($qVal) && $qVal !== '') {
        $params['q'] = $qVal;
    }
    $modVal = array_key_exists('module', $overrides) ? $overrides['module'] : $query->module;
    if (is_string($modVal) && $modVal !== '') {
        $params['module'] = $modVal;
    }
    $typeVal = array_key_exists('type', $overrides) ? $overrides['type'] : $query->entityType;
    if (is_string($typeVal) && $typeVal !== '') {
        $params['type'] = $typeVal;
    }
    $pageVal = array_key_exists('page', $overrides) ? $overrides['page'] : 1;
    if (is_int($pageVal) && $pageVal > 1) {
        $params['page'] = (string) $pageVal;
    }
    return '/asset/search' . ($params !== [] ? '?' . http_build_query($params) : '');
};

$statusTone = static function (string $badge): string {
    return match ($badge) {
        'in_service', 'active', 'approved', 'completed', 'received', 'closed', 'receive', 'return', 'returned_ok' => 'ap-srch-tone-ok',
        'under_repair', 'pending', 'submitted', 'in_progress', 'waiting_for_parts', 'partially_received', 'issued', 'ordered', 'draft', 'assign', 'transfer' => 'ap-srch-tone-warn',
        'missing', 'disposed', 'rejected', 'cancelled', 'inactive', 'adjustment_out', 'issue' => 'ap-srch-tone-muted',
        default => 'ap-srch-tone-neutral',
    };
};

$statusLabel = static function (string $badge): string {
    if ($badge === '') {
        return '';
    }
    $key = 'search.status_' . $badge;
    $translated = Translator::text($key);
    return $translated !== $key ? $translated : ucwords(str_replace('_', ' ', $badge));
};

// Highlight tokens include normalized query tokens plus raw hyphenated code fragment if different.
$hlTokens = $query->tokens;
if ($query->normalizedCode !== '' && !in_array($query->normalizedCode, $hlTokens, true)) {
    $hlTokens[] = $query->normalizedCode;
}
?>

<section class="ap-head">
    <div class="ap-head-main">
        <div>
            <h1 class="ap-title"><?= $te('search.heading') ?></h1>
            <p class="ap-subtitle"><?= $te('search.subtitle', ['count' => count($result->authorizedTypes)]) ?></p>
        </div>
    </div>
</section>

<section class="ap-srch-bar-card" aria-label="<?= $te('search.form_aria') ?>">
    <form method="get" action="/asset/search" class="ap-srch-form" role="search">
        <?php if ($query->entityType !== null): ?>
            <input type="hidden" name="type" value="<?= $e($query->entityType) ?>">
        <?php elseif ($query->module !== null): ?>
            <input type="hidden" name="module" value="<?= $e($query->module) ?>">
        <?php endif; ?>
        <div class="ap-srch-input-wrap">
            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#search"></use></svg>
            <input
                type="search"
                name="q"
                value="<?= $e($query->rawQuery) ?>"
                placeholder="<?= $te('search.input_placeholder') ?>"
                aria-label="<?= $te('search.input_aria') ?>"
                maxlength="<?= AmharicNormalizer::MAX_QUERY_LENGTH ?>"
                autocomplete="off"
                autofocus
            >
            <?php if ($query->rawQuery !== ''): ?>
                <a class="ap-srch-clear" href="/asset/search" aria-label="<?= $te('search.clear_aria') ?>" title="<?= $te('search.clear_aria') ?>">
                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#x"></use></svg>
                </a>
            <?php endif; ?>
        </div>
        <button type="submit" class="ap-btn-primary ap-srch-submit">
            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#search"></use></svg>
            <span><?= $te('search.btn_search') ?></span>
        </button>
    </form>

    <div class="ap-srch-hints">
        <span class="ap-srch-hint-item">
            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#globe"></use></svg>
            <span><?= $te('search.hint_amharic') ?></span>
        </span>
        <span class="ap-srch-hint-item">
            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#qr-code"></use></svg>
            <span><?= $te('search.hint_qr') ?></span>
        </span>
        <?php if ($query->hasEthiopic): ?>
            <span class="ap-srch-pill ap-srch-pill-info"><?= $te('search.badge_amharic_active') ?></span>
        <?php endif; ?>
        <?php if ($query->strippedQrType !== null): ?>
            <span class="ap-srch-pill ap-srch-pill-info">
                <?= $te('search.badge_qr_detected', [
                    'type' => Translator::text(SearchCatalog::TYPES[$query->strippedQrType]['label_key']),
                    'code' => $query->effectiveQuery,
                ]) ?>
            </span>
        <?php endif; ?>
    </div>
</section>

<?php if (!$hasQuery): ?>
    <section class="ap-srch-empty-card" aria-label="<?= $te('search.domains_aria') ?>">
        <div class="ap-srch-empty-head">
            <h2><?= $te('search.domains_heading') ?></h2>
            <p><?= $te('search.domains_desc') ?></p>
        </div>
        <div class="ap-srch-domain-grid">
            <?php foreach ($result->authorizedTypes as $etype): ?>
                <?php $meta = SearchCatalog::TYPES[$etype]; ?>
                <a class="ap-srch-domain-tile" href="<?= $e($meta['list_url']) ?>">
                    <span class="ap-srch-domain-icon" aria-hidden="true">
                        <svg><use href="<?= $iconSprite ?>#<?= $e($meta['icon']) ?>"></use></svg>
                    </span>
                    <span class="ap-srch-domain-copy">
                        <strong><?= $te($meta['plural_key']) ?></strong>
                        <small><?= $te('search.module_' . $meta['module']) ?></small>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>
        <p class="ap-srch-rbac-note">
            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#info"></use></svg>
            <span><?= $te('search.rbac_note') ?></span>
        </p>
    </section>
<?php else: ?>
    <section class="ap-srch-meta" aria-live="polite">
        <p class="ap-srch-summary">
            <?php if ($result->total === 0): ?>
                <?= $te('search.summary_none', ['query' => $query->rawQuery]) ?>
            <?php elseif ($query->entityType !== null || $query->module !== null): ?>
                <?= $te('search.summary_filtered', [
                    'shown' => number_format($result->totalFiltered),
                    'total' => number_format($result->total),
                    'query' => $query->rawQuery,
                ]) ?>
            <?php else: ?>
                <?= $e(Translator::choice('search.summary_one', 'search.summary_many', $result->total, ['query' => $query->rawQuery])) ?>
            <?php endif; ?>
        </p>
        <?php if ($query->entityType !== null || $query->module !== null): ?>
            <a class="ap-srch-reset-link" href="<?= $e($buildUrl(['module' => null, 'type' => null, 'page' => 1])) ?>">
                <?= $te('search.show_all_types', ['total' => number_format($result->total)]) ?>
            </a>
        <?php endif; ?>
    </section>

    <?php if (count($authorizedModules) > 1 || count($result->authorizedTypes) > 1): ?>
        <nav class="ap-srch-facets" aria-label="<?= $te('search.filters_aria') ?>">
            <div class="ap-srch-chips">
                <a class="ap-srch-chip<?= ($query->module === null && $query->entityType === null) ? ' is-active' : '' ?>" href="<?= $e($buildUrl(['module' => null, 'type' => null, 'page' => 1])) ?>">
                    <span><?= $te('search.filter_all') ?></span>
                    <span class="ap-srch-chip-cnt"><?= number_format($result->total) ?></span>
                </a>
                <?php if (count($authorizedModules) > 1): ?>
                    <?php foreach ($authorizedModules as $mod): ?>
                        <?php $mCnt = (int) ($result->countsByModule[$mod] ?? 0); ?>
                        <?php if ($mCnt === 0 && $query->module !== $mod): continue; endif; ?>
                        <a class="ap-srch-chip<?= ($query->module === $mod && $query->entityType === null) ? ' is-active' : '' ?>" href="<?= $e($buildUrl(['module' => $mod, 'type' => null, 'page' => 1])) ?>">
                            <span><?= $te('search.module_' . $mod) ?></span>
                            <span class="ap-srch-chip-cnt"><?= number_format($mCnt) ?></span>
                        </a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <?php
            $visibleTypes = [];
            foreach ($result->authorizedTypes as $etype) {
                $tCnt = (int) ($result->countsByType[$etype] ?? 0);
                if ($tCnt > 0 || $query->entityType === $etype) {
                    $visibleTypes[$etype] = $tCnt;
                }
            }
            ?>
            <?php if ($visibleTypes !== []): ?>
                <div class="ap-srch-chips ap-srch-chips-sub">
                    <?php foreach ($visibleTypes as $etype => $tCnt): ?>
                        <?php $meta = SearchCatalog::TYPES[$etype]; ?>
                        <a class="ap-srch-chip ap-srch-chip-sm<?= $query->entityType === $etype ? ' is-active' : '' ?>" href="<?= $e($buildUrl(['module' => null, 'type' => $etype, 'page' => 1])) ?>">
                            <svg aria-hidden="true"><use href="<?= $iconSprite ?>#<?= $e($meta['icon']) ?>"></use></svg>
                            <span><?= $te($meta['plural_key']) ?></span>
                            <span class="ap-srch-chip-cnt"><?= number_format($tCnt) ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </nav>
    <?php endif; ?>

    <?php if ($result->hits === []): ?>
        <section class="ap-srch-no-results">
            <div class="ap-srch-no-icon" aria-hidden="true">
                <svg><use href="<?= $iconSprite ?>#search"></use></svg>
            </div>
            <h2><?= $te('search.no_results_title') ?></h2>
            <p><?= $te('search.no_results_desc') ?></p>
            <ul class="ap-srch-tips">
                <li><?= $te('search.tip_code') ?></li>
                <li><?= $te('search.tip_amharic') ?></li>
                <li><?= $te('search.tip_fewer') ?></li>
            </ul>
        </section>
    <?php else: ?>
        <ol class="ap-srch-list" start="<?= (($currentPage - 1) * $query->perPage) + 1 ?>">
            <?php foreach ($result->hits as $hit): ?>
                <?php
                $meta = SearchCatalog::TYPES[$hit->entityType];
                $dateKey = $hit->entityType . ':' . $hit->entityId;
                $dateEc = $formattedDates[$dateKey] ?? '';
                $titleHtml = SearchHighlighter::highlight($hit->title, $hlTokens, $normalizer);
                $codeHtml = $hit->code !== '' ? SearchHighlighter::highlight($hit->code, $hlTokens, $normalizer) : '';
                $subHtml = $hit->subtitle !== '' ? SearchHighlighter::highlight($hit->subtitle, $hlTokens, $normalizer) : '';
                ?>
                <li class="ap-srch-item">
                    <a class="ap-srch-card" href="<?= $e($hit->urlPath) ?>">
                        <span class="ap-srch-item-icon" aria-hidden="true">
                            <svg><use href="<?= $iconSprite ?>#<?= $e($meta['icon']) ?>"></use></svg>
                        </span>
                        <div class="ap-srch-item-body">
                            <div class="ap-srch-item-top">
                                <span class="ap-srch-type-tag"><?= $te($meta['label_key']) ?></span>
                                <?php if ($codeHtml !== ''): ?>
                                    <span class="ap-code ap-srch-code"><?= $codeHtml ?></span>
                                <?php endif; ?>
                                <?php if ($hit->statusBadge !== ''): ?>
                                    <span class="ap-srch-status <?= $e($statusTone($hit->statusBadge)) ?>"><?= $e($statusLabel($hit->statusBadge)) ?></span>
                                <?php endif; ?>
                            </div>
                            <h2 class="ap-srch-item-title"><?= $titleHtml ?></h2>
                            <?php if ($subHtml !== ''): ?>
                                <p class="ap-srch-item-sub"><?= $subHtml ?></p>
                            <?php endif; ?>
                        </div>
                        <div class="ap-srch-item-aside">
                            <span class="ap-srch-item-mod"><?= $te('search.module_' . $hit->module) ?></span>
                            <?php if ($dateEc !== ''): ?>
                                <time class="ap-srch-item-date"><?= $e($dateEc) ?></time>
                            <?php endif; ?>
                        </div>
                    </a>
                </li>
            <?php endforeach; ?>
        </ol>

        <?php if ($result->totalPages > 1): ?>
            <nav class="ap-srch-pager" aria-label="<?= $te('search.pager_aria') ?>">
                <?php if ($currentPage > 1): ?>
                    <a class="ap-btn-sm" href="<?= $e($buildUrl(['page' => $currentPage - 1])) ?>">
                        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#arrow-left"></use></svg>
                        <span><?= $te('search.prev_page') ?></span>
                    </a>
                <?php else: ?>
                    <span class="ap-srch-pager-spacer"></span>
                <?php endif; ?>
                <span class="ap-srch-pager-info">
                    <?= $te('search.page_of', ['page' => $currentPage, 'total' => $result->totalPages]) ?>
                </span>
                <?php if ($currentPage < $result->totalPages): ?>
                    <a class="ap-btn-sm" href="<?= $e($buildUrl(['page' => $currentPage + 1])) ?>">
                        <span><?= $te('search.next_page') ?></span>
                        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#arrow-right"></use></svg>
                    </a>
                <?php else: ?>
                    <span class="ap-srch-pager-spacer"></span>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
<?php endif; ?>
