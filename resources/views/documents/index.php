<?php

declare(strict_types=1);

use App\Modules\Assets\Presentation\Web\AssetWorkspaceContext as Ctx;
use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\Documents\Domain\DocumentCatalog;
use App\Platform\Documents\Domain\DocumentFileValidator;
use App\Platform\I18n\Translator;

/**
 * Shared Document Centre (`/asset/documents`, PRD §5.6, §9.2, AC-19).
 *
 * @var array{total_count:int, total_bytes:int, image_count:int, linked_count:int} $summary
 * @var array{items:list<array<string, mixed>>, total:int, page:int, per_page:int, total_pages:int} $result
 * @var string $search
 * @var string $entityTypeFilter
 * @var string $categoryFilter
 * @var list<string> $allowedViewTypes
 * @var list<string> $allowedWriteTypes
 * @var list<string> $categories
 * @var bool $canUpload
 * @var bool $canDelete
 * @var bool $showUpload
 * @var list<array{entity_type:string, code:string, label:string}> $hints
 * @var array<string, mixed> $formInput
 * @var array<string, string> $errors
 * @var int $maxBytes
 * @var ?array{tone:string, message:string} $flash
 * @var string $csrfToken
 * @var string $iconSprite
 * @var callable(mixed): string $e
 */

$te = static fn (string $k, array $p = []): string => Translator::e($k, $p);
$tm = static fn (string $msg): string => $e(Translator::message($msg));
$val = static fn (string $k, string $default = ''): string => is_string($formInput[$k] ?? null) ? $formInput[$k] : $default;
$maxLabel = DocumentCatalog::formatBytes($maxBytes);
$baseQuery = [
    'q' => $search !== '' ? $search : null,
    'entity_type' => $entityTypeFilter !== '' ? $entityTypeFilter : null,
    'category' => $categoryFilter !== '' ? $categoryFilter : null,
];
$selfReturn = '/asset/documents' . Ctx::queryString([...$baseQuery, 'page' => $result['page'] > 1 ? $result['page'] : null]);
?>

<section class="ap-head">
    <div class="ap-head-main">
        <div>
            <h1 class="ap-title"><?= $te('documents.page_title') ?></h1>
            <p class="ap-subtitle"><?= $te('documents.page_subtitle') ?></p>
        </div>
        <div class="ap-head-actions">
            <?php if ($canUpload && $allowedWriteTypes !== []): ?>
                <?php if ($showUpload): ?>
                    <a class="ad-btn ad-btn-secondary" href="/asset/documents<?= $e(Ctx::queryString($baseQuery)) ?>"><?= $te('common.close') ?></a>
                <?php else: ?>
                    <a class="ad-btn ad-btn-primary" href="/asset/documents<?= $e(Ctx::queryString([...$baseQuery, 'panel' => 'upload'])) ?>">
                        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#plus"></use></svg>
                        <span><?= $te('documents.btn_open_upload') ?></span>
                    </a>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php if ($flash !== null): ?>
    <div class="ap-flash ap-flash-<?= $e($flash['tone']) ?>" role="status">
        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#<?= $flash['tone'] === 'ok' ? 'check-circle' : 'alert' ?>"></use></svg>
        <div><?= $tm($flash['message']) ?></div>
    </div>
<?php endif; ?>

<?php if ($errors !== []): ?>
    <div class="ap-flash ap-flash-danger" role="alert">
        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#alert"></use></svg>
        <div><?= $tm((string) reset($errors)) ?></div>
    </div>
<?php endif; ?>

<?php if ($showUpload && $allowedWriteTypes !== []): ?>
    <?php
    $selType = $val('entity_type', DocumentCatalog::TYPE_GENERAL);
    if (!in_array($selType, $allowedWriteTypes, true)) {
        $selType = $allowedWriteTypes[0];
    }
    $selCat = $val('category', DocumentCatalog::defaultCategoryForType($selType));
    ?>
    <section class="ap-card ap-panel-card" aria-label="<?= $te('documents.upload_panel_title') ?>">
        <header class="ap-card-head">
            <div>
                <h2><?= $te('documents.upload_panel_title') ?></h2>
                <p><?= $te('documents.upload_panel_sub', ['max' => $maxLabel]) ?></p>
            </div>
        </header>
        <form method="post" action="/asset/documents" enctype="multipart/form-data" class="ap-card-pad">
            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
            <input type="hidden" name="return_to" value="/asset/documents">
            <div class="ap-form-grid">
                <div class="ap-field">
                    <label class="ap-label" for="doc-type"><?= $te('documents.field_entity_type') ?></label>
                    <select id="doc-type" name="entity_type" class="ap-select ap-select-full">
                        <?php foreach ($allowedWriteTypes as $wt): ?>
                            <option value="<?= $e($wt) ?>"<?= $selType === $wt ? ' selected' : '' ?>><?= $te('documents.type_' . $wt) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['entity_type'])): ?><span class="ap-err"><?= $tm($errors['entity_type']) ?></span><?php endif; ?>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="doc-ref"><?= $te('documents.field_entity_code') ?></label>
                    <input id="doc-ref" type="text" name="entity_code" class="ap-input ap-input-full" list="doc-ref-hints" maxlength="40" value="<?= $e($val('entity_code')) ?>" placeholder="<?= $te('documents.ph_entity_code') ?>">
                    <span class="ap-help"><?= $te('documents.help_entity_code') ?></span>
                    <?php if (isset($errors['entity_code'])): ?><span class="ap-err"><?= $tm($errors['entity_code']) ?></span><?php endif; ?>
                    <?php if ($hints !== []): ?>
                        <datalist id="doc-ref-hints">
                            <?php foreach ($hints as $h): ?>
                                <option value="<?= $e($h['code']) ?>"><?= $e(Translator::text('documents.type_' . $h['entity_type']) . ' · ' . $h['label']) ?></option>
                            <?php endforeach; ?>
                        </datalist>
                    <?php endif; ?>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="doc-file"><?= $te('documents.field_file') ?> <span class="ap-req">*</span></label>
                    <input id="doc-file" type="file" name="file" class="ap-input ap-input-full ap-doc-file-input" accept="<?= $e(DocumentFileValidator::ACCEPT_ATTR) ?>" required>
                    <span class="ap-help"><?= $te('documents.help_file', ['max' => $maxLabel]) ?></span>
                    <?php if (isset($errors['file'])): ?><span class="ap-err"><?= $tm($errors['file']) ?></span><?php endif; ?>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="doc-cat"><?= $te('documents.field_category') ?></label>
                    <select id="doc-cat" name="category" class="ap-select ap-select-full">
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= $e($cat) ?>"<?= $selCat === $cat ? ' selected' : '' ?>><?= $te('documents.cat_' . $cat) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (isset($errors['category'])): ?><span class="ap-err"><?= $tm($errors['category']) ?></span><?php endif; ?>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="doc-title"><?= $te('documents.field_title') ?></label>
                    <input id="doc-title" type="text" name="title" class="ap-input ap-input-full" maxlength="180" value="<?= $e($val('title')) ?>" placeholder="<?= $te('documents.ph_title') ?>">
                    <?php if (isset($errors['title'])): ?><span class="ap-err"><?= $tm($errors['title']) ?></span><?php endif; ?>
                </div>
                <div class="ap-field">
                    <label class="ap-label" for="doc-notes"><?= $te('documents.field_notes') ?></label>
                    <input id="doc-notes" type="text" name="notes" class="ap-input ap-input-full" maxlength="500" value="<?= $e($val('notes')) ?>" placeholder="<?= $te('documents.ph_notes') ?>">
                    <?php if (isset($errors['notes'])): ?><span class="ap-err"><?= $tm($errors['notes']) ?></span><?php endif; ?>
                </div>
            </div>
            <div class="ap-actions ap-mt-16">
                <button type="submit" class="ad-btn ad-btn-primary"><?= $te('documents.btn_upload') ?></button>
                <a class="ad-btn ad-btn-secondary" href="/asset/documents<?= $e(Ctx::queryString($baseQuery)) ?>"><?= $te('common.cancel') ?></a>
            </div>
        </form>
    </section>
<?php endif; ?>

<section class="ap-kpi-band" aria-label="<?= $te('documents.kpi_aria') ?>">
    <div class="ap-kpi-cell ap-kpi-hero">
        <span class="ap-kpi-label"><?= $te('documents.kpi_total') ?></span>
        <div class="ap-kpi-value"><?= number_format($summary['total_count']) ?></div>
        <span class="ap-kpi-sub"><?= $te('documents.kpi_total_sub') ?></span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('documents.kpi_storage') ?></span>
        <div class="ap-kpi-value"><?= $e(DocumentCatalog::formatBytes($summary['total_bytes'])) ?></div>
        <span class="ap-kpi-sub"><?= $te('documents.kpi_storage_sub') ?></span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('documents.kpi_linked') ?></span>
        <div class="ap-kpi-value"><?= number_format($summary['linked_count']) ?></div>
        <span class="ap-kpi-sub"><?= $te('documents.kpi_linked_sub', ['general' => number_format(max(0, $summary['total_count'] - $summary['linked_count']))]) ?></span>
    </div>
    <div class="ap-kpi-cell">
        <span class="ap-kpi-label"><?= $te('documents.kpi_images') ?></span>
        <div class="ap-kpi-value"><?= number_format($summary['image_count']) ?></div>
        <span class="ap-kpi-sub"><?= $te('documents.kpi_images_sub') ?></span>
    </div>
</section>

<section class="ap-card" aria-label="<?= $te('documents.table_aria') ?>">
    <div class="ap-toolbar">
        <form method="get" action="/asset/documents" class="ap-filters">
            <input type="search" name="q" class="ap-input" value="<?= $e($search) ?>" placeholder="<?= $te('documents.search_ph') ?>" aria-label="<?= $te('documents.search_aria') ?>" maxlength="120">
            <select name="entity_type" class="ap-select" aria-label="<?= $te('documents.filter_type_aria') ?>">
                <option value=""><?= $te('documents.all_types') ?></option>
                <?php foreach ($allowedViewTypes as $vt): ?>
                    <option value="<?= $e($vt) ?>"<?= $entityTypeFilter === $vt ? ' selected' : '' ?>><?= $te('documents.type_' . $vt) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="category" class="ap-select" aria-label="<?= $te('documents.filter_cat_aria') ?>">
                <option value=""><?= $te('documents.all_categories') ?></option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= $e($cat) ?>"<?= $categoryFilter === $cat ? ' selected' : '' ?>><?= $te('documents.cat_' . $cat) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="ap-btn-sm ap-btn-primary-sm"><?= $te('common.filter') ?></button>
            <?php if ($search !== '' || $entityTypeFilter !== '' || $categoryFilter !== ''): ?>
                <a class="ap-btn-sm" href="/asset/documents"><?= $te('common.reset') ?></a>
            <?php endif; ?>
        </form>
        <span class="ap-muted"><?= $te('documents.security_badge') ?></span>
    </div>

    <?php if ($result['items'] === []): ?>
        <div class="ap-empty">
            <span class="ap-empty-icon" aria-hidden="true"><svg aria-hidden="true"><use href="<?= $iconSprite ?>#folder"></use></svg></span>
            <h3><?= $te('documents.empty_title') ?></h3>
            <p><?= $te('documents.empty_body') ?></p>
        </div>
    <?php else: ?>
        <div class="ap-table-wrap">
            <table class="ap-table">
                <thead>
                    <tr>
                        <th><?= $te('documents.col_code') ?></th>
                        <th><?= $te('documents.col_title') ?></th>
                        <th><?= $te('documents.col_linked') ?></th>
                        <th><?= $te('documents.col_category') ?></th>
                        <th><?= $te('documents.col_file') ?></th>
                        <th><?= $te('documents.col_uploaded') ?></th>
                        <th><?= $te('common.actions') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($result['items'] as $row): ?>
                        <?php $dId = (int) $row['id']; ?>
                        <tr>
                            <td><span class="ap-code"><?= $e($row['document_number']) ?></span></td>
                            <td>
                                <div class="ap-doc-row-main">
                                    <?php if (!empty($row['is_image'])): ?>
                                        <img class="ap-doc-mini-thumb" src="/asset/documents/<?= $dId ?>/download?inline=1" alt="" loading="lazy">
                                    <?php endif; ?>
                                    <div>
                                        <strong><?= $e($row['title']) ?></strong>
                                        <div class="ap-item-sub"><?= $e($row['original_filename']) ?></div>
                                        <?php if (!empty($row['notes'])): ?>
                                            <div class="ap-item-sub"><?= $e($row['notes']) ?></div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="ap-pill ap-pill-muted"><?= $te('documents.type_' . (string) $row['entity_type']) ?></span>
                                <?php if (!empty($row['entity_code']) && !empty($row['entity_url'])): ?>
                                    <div class="ap-item-sub"><a class="ap-code-link" href="<?= $e($row['entity_url']) ?>"><?= $e($row['entity_code']) ?></a></div>
                                <?php elseif (!empty($row['entity_code'])): ?>
                                    <div class="ap-item-sub"><span class="ap-code"><?= $e($row['entity_code']) ?></span></div>
                                <?php endif; ?>
                            </td>
                            <td><span class="ap-pill ap-pill-info"><?= $te('documents.cat_' . (string) $row['category']) ?></span></td>
                            <td>
                                <span class="ap-doc-ext"><?= $e(strtoupper((string) $row['extension'])) ?></span>
                                <span class="ap-muted"><?= $e(DocumentCatalog::formatBytes((int) $row['size_bytes'])) ?></span>
                            </td>
                            <td>
                                <div><?= $e($row['uploaded_by_name']) ?></div>
                                <div class="ap-item-sub"><?= $e(EthiopianCalendar::formatUtcTimestamp((string) $row['uploaded_at'], true)) ?></div>
                            </td>
                            <td>
                                <div class="ap-actions">
                                    <a class="ap-btn-sm" href="/asset/documents/<?= $dId ?>/download">
                                        <svg aria-hidden="true"><use href="<?= $iconSprite ?>#download"></use></svg>
                                        <span><?= $te('documents.btn_download') ?></span>
                                    </a>
                                    <?php if (!empty($row['can_delete'])): ?>
                                        <form method="post" action="/asset/documents/<?= $dId ?>/delete" class="ap-doc-inline-form">
                                            <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                                            <input type="hidden" name="return_to" value="<?= $e($selfReturn) ?>">
                                            <button type="submit" class="ap-btn-sm ap-btn-danger" aria-label="<?= $te('documents.btn_delete_aria', ['code' => (string) $row['document_number']]) ?>">
                                                <?= $te('documents.btn_delete') ?>
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($result['total_pages'] > 1): ?>
            <div class="ap-pager">
                <span><?= $te('common.page_of', ['page' => $result['page'], 'total' => $result['total_pages']]) ?></span>
                <div class="ap-pager-links">
                    <?php if ($result['page'] > 1): ?>
                        <a class="ap-btn-sm" href="/asset/documents<?= $e(Ctx::queryString([...$baseQuery, 'page' => $result['page'] - 1])) ?>"><?= $te('common.previous') ?></a>
                    <?php endif; ?>
                    <?php if ($result['page'] < $result['total_pages']): ?>
                        <a class="ap-btn-sm" href="/asset/documents<?= $e(Ctx::queryString([...$baseQuery, 'page' => $result['page'] + 1])) ?>"><?= $te('common.next') ?></a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</section>
