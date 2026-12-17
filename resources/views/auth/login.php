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
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#102033">
    <title>Sign in · Qidus Finance &amp; Asset</title>
    <link rel="stylesheet" href="<?= $loginStylesheet ?>">
</head>
<body>
    <main class="login-shell">
        <section class="brand-panel" aria-label="Qidus Finance and Asset">
            <a class="brand" href="/" aria-label="Qidus home">
                <span class="brand-mark" aria-hidden="true">
                    <svg viewBox="0 0 32 32" role="img">
                        <path d="M6 8.5 16 4l10 4.5v7.2c0 6-4.4 10.4-10 12.3-5.6-1.9-10-6.3-10-12.3V8.5Z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/>
                        <path d="M10 17.2h12M12.5 12.5h7M12.5 21.8h7" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                    </svg>
                </span>
                <span class="brand-copy"><strong>QIDUS</strong><span>Finance &amp; Asset</span></span>
            </a>
            <div class="brand-message">
                <span class="eyebrow"><span class="eyebrow-dot"></span> FINANCE · ASSETS · INVENTORY</span>
                <h1>Good decisions<br>start with a<br><span>clear picture.</span></h1>
                <p>One dependable place to manage your organization’s money and resources.</p>
            </div>
            <div class="brand-footer"><span class="footer-line"></span><span>Standalone by design. Ready to work together.</span></div>
            <div class="decor decor-one" aria-hidden="true"></div>
            <div class="decor decor-two" aria-hidden="true"></div>
        </section>

        <section class="form-panel" aria-labelledby="welcome-heading">
            <div class="mobile-brand" aria-hidden="true">
                <span class="brand-mark"><svg viewBox="0 0 32 32"><path d="M6 8.5 16 4l10 4.5v7.2c0 6-4.4 10.4-10 12.3-5.6-1.9-10-6.3-10-12.3V8.5Z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/><path d="M10 17.2h12M12.5 12.5h7M12.5 21.8h7" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></span>
                <span class="brand-copy"><strong>QIDUS</strong><span>Finance &amp; Asset</span></span>
            </div>
            <div class="login-content">
                <div class="form-heading">
                    <span class="eyebrow form-eyebrow">YOUR ORGANIZATION WORKSPACE</span>
                    <h2 id="welcome-heading">Welcome back</h2>
                    <p>Sign in with your Qidus account to continue.</p>
                </div>

                <!-- Presentation scaffold only. Wire this form to the Identity sign-in use case when authentication is implemented. -->
                <?php if (!empty($errorMessage)): ?>
                    <div class="form-alert" role="alert"><?= htmlspecialchars((string)$errorMessage, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></div>
                <?php endif; ?>
                <form class="login-form" method="post" action="/login" autocomplete="on">
                    <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrfToken ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
                    <div class="field">
                        <label for="username">Username</label>
                        <input id="username" name="username" type="text" autocomplete="username" required autofocus maxlength="64" value="<?= htmlspecialchars((string)($usernameValue ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" placeholder="Enter your username">
                    </div>
                    <div class="field">
                        <div class="label-row"><label for="password">Password</label><span class="text-link">Contact your Super Administrator to reset access.</span></div>
                        <input id="password" name="password" type="password" autocomplete="current-password" required placeholder="Enter your password">
                    </div>
                    <button class="submit-button" type="submit">Sign in <span aria-hidden="true">→</span></button>
                </form>

                <div class="security-note">
                    <span class="lock-icon" aria-hidden="true"><svg viewBox="0 0 20 20"><rect x="4.25" y="8.5" width="11.5" height="8" rx="1.8"/><path d="M6.75 8.5V6a3.25 3.25 0 0 1 6.5 0v2.5M10 11.5v2"/></svg></span>
                    <span>Your connection is protected. Access is managed by your organization.</span>
                </div>
            </div>
            <footer class="form-footer"><span>© <?= date('Y') ?> Qidus Finance &amp; Asset</span><span class="footer-separator">·</span><span>Ethiopian calendar</span></footer>
        </section>
    </main>
</body>
</html>
