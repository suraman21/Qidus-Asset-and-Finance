<?php

declare(strict_types=1);

use App\Platform\Calendar\EthiopianCalendar;

/**
 * S-04 Numbering Series (read-only view for Asset department counters).
 *
 * @var list<array<string, mixed>> $series
 * @var string $iconSprite
 * @var callable(mixed): string $e
 */
?>

<section class="ap-head">
    <div class="ap-head-main">
        <div>
            <h1 class="ap-title">Numbering Series</h1>
            <p class="ap-subtitle">Permanent, sequential, gap-free document and asset numbering counters for the Asset department.</p>
        </div>
    </div>
</section>

<section class="ap-card" aria-label="Configured numbering series">
    <header class="ap-card-head">
        <div>
            <h2>Asset department series</h2>
            <p>Counters lock via <code>SELECT ... FOR UPDATE</code> inside the save transaction so concurrent requests never collide.</p>
        </div>
    </header>
    <div class="ap-table-wrap">
        <table class="ap-table">
            <thead>
                <tr>
                    <th>Prefix</th>
                    <th>Series</th>
                    <th>Digits</th>
                    <th>Next number</th>
                    <th>Last issued</th>
                    <th>Last issued at (E.C.)</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($series as $s): ?>
                    <tr>
                        <td><span class="ap-code"><?= $e($s['prefix']) ?></span></td>
                        <td>
                            <strong><?= $e($s['label']) ?></strong>
                            <div class="ap-item-sub"><?= $e($s['description']) ?></div>
                        </td>
                        <td><?= (int) $s['digits'] ?></td>
                        <td><span class="ap-code"><?= $e($s['next_code']) ?></span></td>
                        <td>
                            <?php if ($s['last_issued_code'] !== null): ?>
                                <span class="ap-code"><?= $e($s['last_issued_code']) ?></span>
                            <?php else: ?>
                                <span class="ap-note-muted">None issued yet</span>
                            <?php endif; ?>
                        </td>
                        <td><?= $e(EthiopianCalendar::formatUtcTimestamp($s['last_issued_at'], true)) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<section class="ap-bottom-3" aria-label="Numbering guarantees">
    <article class="ap-card ap-card-pad">
        <div class="ap-label">Never reset</div>
        <p class="ap-note-muted ap-mt-8">Counters increment continuously across Ethiopian calendar years and never reset on 1 Meskerem.</p>
    </article>
    <article class="ap-card ap-card-pad">
        <div class="ap-label">Permanent on save</div>
        <p class="ap-note-muted ap-mt-8">Once issued, a number cannot be edited or reused—even if a disposal request is approved or an asset is retired.</p>
    </article>
    <article class="ap-card ap-card-pad">
        <div class="ap-label">Concurrency-safe</div>
        <p class="ap-note-muted ap-mt-8">Numbers are reserved inside the same InnoDB transaction as the record insert; failed saves roll back without skipping codes.</p>
    </article>
</section>
