<?php

declare(strict_types=1);

/**
 * Shared permission-gated sub-navigation tabs for Procurement views (PRD §5.4).
 *
 * @var string $procTab Active tab: 'requests' | 'orders' | 'receipts' | 'suppliers'
 * @var ?array<string, bool> $navPerms
 * @var callable(string, array<string, mixed>): string $te
 */
$canProc = static fn (string $k): bool => $navPerms === null || !empty($navPerms[$k]);
?>
<nav class="ap-tabs ap-inv-tabs" aria-label="<?= $te('procurement.tabs_aria', []) ?>">
    <?php if ($canProc('procurement_requests')): ?>
        <a class="ap-tab<?= $procTab === 'requests' ? ' is-active' : '' ?>" href="/asset/procurement"<?= $procTab === 'requests' ? ' aria-current="page"' : '' ?>><?= $te('procurement.tab_requests', []) ?></a>
    <?php endif; ?>
    <?php if ($canProc('procurement_orders')): ?>
        <a class="ap-tab<?= $procTab === 'orders' ? ' is-active' : '' ?>" href="/asset/procurement/orders"<?= $procTab === 'orders' ? ' aria-current="page"' : '' ?>><?= $te('procurement.tab_orders', []) ?></a>
    <?php endif; ?>
    <?php if ($canProc('procurement_receipts')): ?>
        <a class="ap-tab<?= $procTab === 'receipts' ? ' is-active' : '' ?>" href="/asset/procurement/receipts"<?= $procTab === 'receipts' ? ' aria-current="page"' : '' ?>><?= $te('procurement.tab_receipts', []) ?></a>
    <?php endif; ?>
    <?php if ($canProc('procurement_suppliers')): ?>
        <a class="ap-tab<?= $procTab === 'suppliers' ? ' is-active' : '' ?>" href="/asset/procurement/suppliers"<?= $procTab === 'suppliers' ? ' aria-current="page"' : '' ?>><?= $te('procurement.tab_suppliers', []) ?></a>
    <?php endif; ?>
</nav>
