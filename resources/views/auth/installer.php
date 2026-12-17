<?php
$loginStylesheet = htmlspecialchars(
    \App\Core\Http\AssetUrl::versioned('/assets/css/login.css', dirname(__DIR__, 3) . '/public'),
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#102033"><title>Initial setup · Qidus</title>
    <link rel="stylesheet" href="<?= $loginStylesheet ?>">
</head>
<body>
<main class="login-shell">
    <section class="brand-panel" aria-label="Qidus Finance and Asset">
        <a class="brand" href="/login"><span class="brand-mark" aria-hidden="true">Q</span><span class="brand-copy"><strong>QIDUS</strong><span>Finance &amp; Asset</span></span></a>
        <div class="brand-message"><span class="eyebrow"><span class="eyebrow-dot"></span> ONE-TIME INITIAL SETUP</span><h1>Start with a<br><span>secure foundation.</span></h1><p>Create the first technical administrator for this installation. This setup becomes unavailable after completion.</p></div>
        <div class="brand-footer"><span class="footer-line"></span><span>One organization · Standalone by design</span></div>
    </section>
    <section class="form-panel" aria-labelledby="setup-heading">
        <div class="login-content">
            <div class="form-heading"><span class="eyebrow form-eyebrow">INSTALLATION</span><h2 id="setup-heading">Create Super Administrator</h2><p>This account can manage identities and platform access. It does not receive Finance, Asset, Inventory, Procurement, approval, or business-report access.</p></div>
            <?php if (!empty($error)): ?><div class="form-alert" role="alert"><?= htmlspecialchars($error, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></div><?php endif; ?>
            <form class="login-form" method="post" action="/install" autocomplete="off">
                <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
                <div class="field"><label for="install_key">One-time installation key</label><input id="install_key" name="install_key" type="password" required autocomplete="new-password"></div>
                <div class="field"><label for="display_name">Administrator name</label><input id="display_name" name="display_name" type="text" required maxlength="160" autocomplete="name"></div>
                <div class="field"><label for="username">Username</label><input id="username" name="username" type="text" required maxlength="64" autocomplete="username"></div>
                <div class="field"><label for="email">Email <span class="optional-label">(optional; not used to sign in)</span></label><input id="email" name="email" type="email" maxlength="254" autocomplete="email"></div>
                <div class="field"><label for="password">Password <span class="optional-label">(at least 12 characters)</span></label><input id="password" name="password" type="password" required minlength="12" autocomplete="new-password"></div>
                <div class="field"><label for="password_confirmation">Confirm password</label><input id="password_confirmation" name="password_confirmation" type="password" required minlength="12" autocomplete="new-password"></div>
                <button class="submit-button" type="submit">Complete setup <span aria-hidden="true">→</span></button>
            </form>
            <div class="security-note"><span class="lock-icon" aria-hidden="true">●</span><span>Keep the installation key outside the public web root. Setup is permanently disabled after the first administrator is created.</span></div>
        </div>
        <footer class="form-footer"><span>Qidus Finance &amp; Asset</span><span class="footer-separator">·</span><span>Initial setup</span></footer>
    </section>
</main>
</body>
</html>
