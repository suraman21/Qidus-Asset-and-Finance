<?php

declare(strict_types=1);

/**
 * Shared Asset & Inventory department workspace shell (closing markup).
 *
 * @var string $footerLeft
 * @var string $footerRight
 * @var ?string $datepickerScript
 * @var callable(mixed): string $e
 */
?>
            <footer class="ad-footer">
                <span><?= $e($footerLeft) ?></span>
                <span><?= $e($footerRight) ?></span>
            </footer>
        </main>
    </div>
</div>
<?php if (is_string($datepickerScript ?? null) && $datepickerScript !== ''): ?>
<script src="<?= $datepickerScript ?>" defer></script>
<?php endif; ?>
</body>
</html>
