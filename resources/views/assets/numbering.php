<?php

declare(strict_types=1);

use App\Platform\Calendar\EthiopianCalendar;
use App\Platform\I18n\Translator;

/**
 * S-04 Numbering Series (read-only view for Asset department counters).
 *
 * @var list<array<string, mixed>> $series
 * @var string $iconSprite
 * @var callable(mixed): string $e
 */

$te = static fn (string $k, array $p = []): string => Translator::e($k, $p);
$tm = static fn (string $msg): string => $e(Translator::message($msg));
?>

<section class="ap-head">
    <div class="ap-head-main">
        <div>
            <h1 class="ap-title"><?= $te('assets.num_title') ?></h1>
            <p class="ap-subtitle"><?= $te('assets.num_subtitle') ?></p>
        </div>
    </div>
</section>

<section class="ap-card" aria-label="<?= $te('assets.num_table_aria') ?>">
    <header class="ap-card-head">
        <div>
            <h2><?= $te('assets.num_card_title') ?></h2>
            <p><?= $te('assets.num_card_sub_before') ?> <code>SELECT ... FOR UPDATE</code> <?= $te('assets.num_card_sub_after') ?></p>
        </div>
    </header>
    <div class="ap-table-wrap">
        <table class="ap-table">
            <thead>
                <tr>
                    <th><?= $te('assets.col_prefix') ?></th>
                    <th><?= $te('assets.col_series') ?></th>
                    <th><?= $te('assets.col_digits') ?></th>
                    <th><?= $te('assets.col_next_num') ?></th>
                    <th><?= $te('assets.col_last_issued') ?></th>
                    <th><?= $te('assets.col_last_issued_at') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($series as $s): ?>
                    <tr>
                        <td><span class="ap-code"><?= $e($s['prefix']) ?></span></td>
                        <td>
                            <?php
                            $sPrefix = (string) $s['prefix'];
                            $sLabelKey = 'assets.series_' . $sPrefix . '_label';
                            $sDescKey = 'assets.series_' . $sPrefix . '_desc';
                            $sLabel = Translator::text($sLabelKey);
                            $sDesc = Translator::text($sDescKey);
                            ?>
                            <strong><?= $sLabel !== $sLabelKey ? $e($sLabel) : $tm((string) $s['label']) ?></strong>
                            <div class="ap-item-sub"><?= $sDesc !== $sDescKey ? $e($sDesc) : $tm((string) $s['description']) ?></div>
                        </td>
                        <td><?= (int) $s['digits'] ?></td>
                        <td><span class="ap-code"><?= $e($s['next_code']) ?></span></td>
                        <td>
                            <?php if ($s['last_issued_code'] !== null): ?>
                                <span class="ap-code"><?= $e($s['last_issued_code']) ?></span>
                            <?php else: ?>
                                <span class="ap-note-muted"><?= $te('assets.fact_none_issued') ?></span>
                            <?php endif; ?>
                        </td>
                        <td><?= $e(EthiopianCalendar::formatUtcTimestamp($s['last_issued_at'], true)) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="ap-bottom-3" aria-label="<?= $te('assets.num_guarantees_aria') ?>">
    <article class="ap-card ap-card-pad">
        <div class="ap-label"><?= $te('assets.num_g1_title') ?></div>
        <p class="ap-note-muted ap-mt-8"><?= $te('assets.num_g1_body') ?></p>
    </article>
    <article class="ap-card ap-card-pad">
        <div class="ap-label"><?= $te('assets.num_g2_title') ?></div>
        <p class="ap-note-muted ap-mt-8"><?= $te('assets.num_g2_body') ?></p>
    </article>
    <article class="ap-card ap-card-pad">
        <div class="ap-label"><?= $te('assets.num_g3_title') ?></div>
        <p class="ap-note-muted ap-mt-8"><?= $te('assets.num_g3_body') ?></p>
    </article>
</section>
