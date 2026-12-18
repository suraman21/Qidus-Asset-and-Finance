<?php

declare(strict_types=1);

use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\Documents\Domain\DocumentCatalog;
use App\Platform\Documents\Domain\DocumentFileValidator;
use App\Platform\I18n\Translator;

/**
 * Reusable attachment list, inline raster photo preview strip, and upload/delete
 * panel for any linked record (asset, maintenance, disposal, location, inventory item,
 * purchase request, purchase order, goods receipt). Strict-CSP safe (no inline JS/CSS).
 *
 * Expected variables:
 * @var string $docEntityType
 * @var int $docEntityId
 * @var string $docReturnTo
 * @var list<array<string, mixed>> $docItems
 * @var bool $docCanUpload
 * @var bool $docCanDelete
 * @var string $csrfToken
 * @var string $iconSprite
 * @var callable(mixed): string $e
 * Optional:
 * @var bool $docLocked
 * @var bool $docEmbedded
 * @var bool $docTopMargin
 * @var string $docHeadingKey
 */

$_docTe = static fn (string $k, array $p = []): string => Translator::e($k, $p);
$_docLocked = !empty($docLocked);
$_docEmbedded = !empty($docEmbedded);
$_docTopMargin = $docTopMargin ?? !$_docEmbedded;
$_docHeadingKey = (isset($docHeadingKey) && is_string($docHeadingKey) && $docHeadingKey !== '') ? $docHeadingKey : 'documents.panel_title';
$_docItems = is_array($docItems ?? null) ? $docItems : [];
$_docImages = array_values(array_filter($_docItems, static fn (array $r): bool => !empty($r['is_image'])));
$_docUid = 'dp-' . preg_replace('/[^a-z0-9_-]/i', '', (string) $docEntityType) . '-' . (int) $docEntityId;
$_docDefaultCat = DocumentCatalog::defaultCategoryForType((string) $docEntityType);
$_docMaxLabel = DocumentCatalog::formatBytes(DocumentFileValidator::MAX_BYTES);
?>
<?php if ($_docEmbedded): ?>
<div class="ap-doc-embedded ap-border-top ap-mt-16" aria-label="<?= $_docTe($_docHeadingKey) ?>">
    <div class="ap-doc-embedded-head">
        <div>
            <h3><?= $_docTe($_docHeadingKey) ?> <span class="ap-tab-count"><?= count($_docItems) ?></span></h3>
            <?php if ($_docLocked): ?>
                <p class="ap-muted"><?= $_docTe('documents.retention_locked_note') ?></p>
            <?php endif; ?>
        </div>
        <a class="ap-btn-sm" href="/asset/documents?entity_type=<?= rawurlencode((string) $docEntityType) ?>"><?= $_docTe('documents.open_centre') ?></a>
    </div>
<?php else: ?>
<section class="ap-card<?= $_docTopMargin ? ' ap-mt-16' : '' ?>" aria-label="<?= $_docTe($_docHeadingKey) ?>">
    <header class="ap-card-head">
        <div>
            <h2><?= $_docTe($_docHeadingKey) ?> <span class="ap-tab-count"><?= count($_docItems) ?></span></h2>
            <p><?= $_docTe($_docLocked ? 'documents.retention_locked_note' : 'documents.panel_sub') ?></p>
        </div>
        <a class="ap-btn-sm" href="/asset/documents?entity_type=<?= rawurlencode((string) $docEntityType) ?>"><?= $_docTe('documents.open_centre') ?></a>
    </header>
<?php endif; ?>

<?php if ($_docImages !== []): ?>
    <div class="ap-doc-thumbs<?= $_docEmbedded ? '' : ' ap-card-pad' ?>">
        <?php foreach ($_docImages as $_img): ?>
            <figure class="ap-doc-thumb">
                <a href="/asset/documents/<?= (int) $_img['id'] ?>/download" title="<?= $e($_img['original_filename']) ?>">
                    <img class="ap-doc-thumb-img" src="/asset/documents/<?= (int) $_img['id'] ?>/download?inline=1" alt="<?= $e($_img['title']) ?>" loading="lazy">
                </a>
                <figcaption>
                    <strong class="ap-doc-thumb-title"><?= $e($_img['title']) ?></strong>
                    <span class="ap-muted"><?= $e(DocumentCatalog::formatBytes((int) $_img['size_bytes'])) ?></span>
                </figcaption>
            </figure>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ($_docItems === []): ?>
    <div class="<?= $_docEmbedded ? 'ap-doc-empty' : 'ap-card-pad' ?>">
        <p class="ap-note-muted"><?= $_docTe('documents.empty_record') ?></p>
    </div>
<?php else: ?>
    <div class="ap-table-wrap">
        <table class="ap-table">
            <thead>
                <tr>
                    <th><?= $_docTe('documents.col_code') ?></th>
                    <th><?= $_docTe('documents.col_title') ?></th>
                    <th><?= $_docTe('documents.col_category') ?></th>
                    <th><?= $_docTe('documents.col_file') ?></th>
                    <th><?= $_docTe('documents.col_uploaded') ?></th>
                    <th><?= $_docTe('common.actions') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($_docItems as $_d): ?>
                    <?php $_dId = (int) $_d['id']; ?>
                    <tr>
                        <td><span class="ap-code"><?= $e($_d['document_number']) ?></span></td>
                        <td>
                            <strong><?= $e($_d['title']) ?></strong>
                            <div class="ap-item-sub"><?= $e($_d['original_filename']) ?></div>
                            <?php if (!empty($_d['notes'])): ?>
                                <div class="ap-item-sub"><?= $e($_d['notes']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td><span class="ap-pill ap-pill-muted"><?= $_docTe('documents.cat_' . (string) $_d['category']) ?></span></td>
                        <td>
                            <span class="ap-doc-ext"><?= $e(strtoupper((string) $_d['extension'])) ?></span>
                            <span class="ap-muted"><?= $e(DocumentCatalog::formatBytes((int) $_d['size_bytes'])) ?></span>
                        </td>
                        <td>
                            <div><?= $e($_d['uploaded_by_name']) ?></div>
                            <div class="ap-item-sub"><?= $e(EthiopianCalendar::formatUtcTimestamp((string) $_d['uploaded_at'], true)) ?></div>
                        </td>
                        <td>
                            <div class="ap-actions">
                                <a class="ap-btn-sm" href="/asset/documents/<?= $_dId ?>/download">
                                    <svg aria-hidden="true"><use href="<?= $iconSprite ?>#download"></use></svg>
                                    <span><?= $_docTe('documents.btn_download') ?></span>
                                </a>
                                <?php if (!empty($docCanDelete) && !$_docLocked): ?>
                                    <form method="post" action="/asset/documents/<?= $_dId ?>/delete" class="ap-doc-inline-form">
                                        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                                        <input type="hidden" name="return_to" value="<?= $e($docReturnTo) ?>">
                                        <button type="submit" class="ap-btn-sm ap-btn-danger" aria-label="<?= $_docTe('documents.btn_delete_aria', ['code' => (string) $_d['document_number']]) ?>">
                                            <?= $_docTe('documents.btn_delete') ?>
                                        </button>
                                    </form>
                                <?php elseif ($_docLocked): ?>
                                    <span class="ap-pill ap-pill-info"><?= $_docTe('documents.badge_retained') ?></span>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<?php if (!empty($docCanUpload)): ?>
    <form method="post" action="/asset/documents?return_to=<?= rawurlencode((string) $docReturnTo) ?>" enctype="multipart/form-data" class="ap-doc-upload<?= $_docEmbedded ? '' : ' ap-card-pad ap-border-top' ?>">
        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
        <input type="hidden" name="entity_type" value="<?= $e($docEntityType) ?>">
        <input type="hidden" name="entity_id" value="<?= (int) $docEntityId ?>">
        <input type="hidden" name="return_to" value="<?= $e($docReturnTo) ?>">
        <div class="ap-form-grid">
            <div class="ap-field">
                <label class="ap-label" for="<?= $e($_docUid) ?>-file"><?= $_docTe('documents.field_file') ?> <span class="ap-req">*</span></label>
                <input id="<?= $e($_docUid) ?>-file" type="file" name="file" class="ap-input ap-input-full ap-doc-file-input" accept="<?= $e(DocumentFileValidator::ACCEPT_ATTR) ?>" required>
                <span class="ap-help"><?= $_docTe('documents.help_file', ['max' => $_docMaxLabel]) ?></span>
            </div>
            <div class="ap-field">
                <label class="ap-label" for="<?= $e($_docUid) ?>-cat"><?= $_docTe('documents.field_category') ?></label>
                <select id="<?= $e($_docUid) ?>-cat" name="category" class="ap-select ap-select-full">
                    <?php foreach (DocumentCatalog::CATEGORIES as $_cat): ?>
                        <option value="<?= $e($_cat) ?>"<?= $_cat === $_docDefaultCat ? ' selected' : '' ?>><?= $_docTe('documents.cat_' . $_cat) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="ap-field">
                <label class="ap-label" for="<?= $e($_docUid) ?>-title"><?= $_docTe('documents.field_title') ?></label>
                <input id="<?= $e($_docUid) ?>-title" type="text" name="title" class="ap-input ap-input-full" maxlength="180" placeholder="<?= $_docTe('documents.ph_title') ?>">
            </div>
            <div class="ap-field">
                <label class="ap-label" for="<?= $e($_docUid) ?>-notes"><?= $_docTe('documents.field_notes') ?></label>
                <input id="<?= $e($_docUid) ?>-notes" type="text" name="notes" class="ap-input ap-input-full" maxlength="500" placeholder="<?= $_docTe('documents.ph_notes') ?>">
            </div>
        </div>
        <div class="ap-actions ap-mt-12">
            <button type="submit" class="ad-btn ad-btn-primary">
                <svg aria-hidden="true"><use href="<?= $iconSprite ?>#plus"></use></svg>
                <span><?= $_docTe('documents.btn_upload') ?></span>
            </button>
        </div>
    </form>
<?php endif; ?>

<?php if ($_docEmbedded): ?>
</div>
<?php else: ?>
</section>
<?php endif; ?>
<?php
unset($docLocked, $docEmbedded, $docTopMargin, $docHeadingKey, $_docTe, $_docLocked, $_docEmbedded, $_docTopMargin, $_docHeadingKey, $_docItems, $_docImages, $_docUid, $_docDefaultCat, $_docMaxLabel);
