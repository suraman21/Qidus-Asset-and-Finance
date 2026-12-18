<?php

declare(strict_types=1);

/**
 * Shared permission-gated sub-navigation tabs for Inventory & Consumables views.
 *
 * @var string $invTab Active tab: 'catalogue' | 'movements' | 'adjustments' | 'stocktakes'
 * @var ?array<string, bool> $navPerms
 * @var callable(string, array<string, mixed>): string $te
 */
$canInv = static fn (string $k): bool => $navPerms === null || !empty($navPerms[$k]);
?>
<nav class="ap-tabs ap-inv-tabs" aria-label="<?= $te('inventory.tabs_aria', []) ?>">
    <?php if ($canInv('inventory_items')): ?>
        <a class="ap-tab<?= $invTab === 'catalogue' ? ' is-active' : '' ?>" href="/asset/inventory"<?= $invTab === 'catalogue' ? ' aria-current="page"' : '' ?>><?= $te('inventory.tab_catalogue', []) ?></a>
    <?php endif; ?>
    <?php if ($canInv('inventory_movements')): ?>
        <a class="ap-tab<?= $invTab === 'movements' ? ' is-active' : '' ?>" href="/asset/inventory/movements"<?= $invTab === 'movements' ? ' aria-current="page"' : '' ?>><?= $te('inventory.tab_movements', []) ?></a>
    <?php endif; ?>
    <?php if ($canInv('inventory_adjustments')): ?>
        <a class="ap-tab<?= $invTab === 'adjustments' ? ' is-active' : '' ?>" href="/asset/inventory/adjustments"<?= $invTab === 'adjustments' ? ' aria-current="page"' : '' ?>><?= $te('inventory.tab_adjustments', []) ?></a>
    <?php endif; ?>
    <?php if ($canInv('inventory_stocktakes')): ?>
        <a class="ap-tab<?= $invTab === 'stocktakes' ? ' is-active' : '' ?>" href="/asset/inventory/stocktakes"<?= $invTab === 'stocktakes' ? ' aria-current="page"' : '' ?>><?= $te('inventory.tab_stocktakes', []) ?></a>
    <?php endif; ?>
</nav>
