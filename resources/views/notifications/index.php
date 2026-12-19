<?php
/** @var callable $e */
/** @var list<array{id:int,type:string,title:string,body:string,action_path:?string,is_read:bool,created_at:string}> $notifications */
?>
<section class="ap-panel" aria-labelledby="ap-notifications-title">
    <header class="ap-panel-head">
        <div>
            <h2 id="ap-notifications-title"><?= $e(\App\Platform\I18n\Translator::text('assets.notifications_title')) ?></h2>
            <p><?= $e(\App\Platform\I18n\Translator::text('assets.notifications_unread', ['count' => (string)$unreadCount])) ?></p>
        </div>
    </header>
    <?php if ($notifications === []): ?>
        <div class="ap-empty-state"><p><?= $e(\App\Platform\I18n\Translator::text('assets.notifications_empty')) ?></p></div>
    <?php else: ?>
        <div class="ap-srch-list">
        <?php foreach ($notifications as $notification): ?>
            <article class="ap-srch-card">
                <div class="ap-srch-card-main">
                    <h3><?= $e($notification['title']) ?><?php if (!$notification['is_read']): ?> <span class="ap-pill"><?= $e(\App\Platform\I18n\Translator::text('assets.notifications_new')) ?></span><?php endif; ?></h3>
                    <?php if ($notification['body'] !== ''): ?><p><?= nl2br($e($notification['body'])) ?></p><?php endif; ?>
                    <p class="ap-muted"><?= $e($notification['created_at']) ?></p>
                </div>
                <div class="ap-srch-card-actions">
                    <?php if ($notification['action_path'] !== null): ?><a class="ap-btn ap-btn-secondary" href="<?= $e($notification['action_path']) ?>"><?= $e(\App\Platform\I18n\Translator::text('assets.notifications_open')) ?></a><?php endif; ?>
                    <?php if (!$notification['is_read']): ?>
                    <form method="post" action="/asset/notifications/<?= (int)$notification['id'] ?>/read">
                        <input type="hidden" name="_csrf" value="<?= $e($csrfToken) ?>">
                        <button class="ap-btn ap-btn-secondary" type="submit"><?= $e(\App\Platform\I18n\Translator::text('assets.notifications_mark_read')) ?></button>
                    </form>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
