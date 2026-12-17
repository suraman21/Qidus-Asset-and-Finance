# cPanel shared-hosting deployment runbook

This runbook assumes the repository is cloned outside the public web root and the subdomain's document root points to this checkout's `public/` directory. Do not point a domain at the repository root.

## Before deploying

- Confirm the hosting account provides PHP 8.5 (the project Composer platform requirement is PHP 8.5 or newer), `pdo_mysql`, `mbstring`, and the required PHP extensions shown by `composer check-platform-reqs`.
- Confirm the host provides a MariaDB/MySQL version compatible with the schema (InnoDB, utf8mb4, CHECK constraints, JSON, and fractional-second timestamps).
- Confirm HTTPS works on the subdomain and PHP sees it in `$_SERVER['HTTPS']`. Production requests are rejected unless PHP detects HTTPS; do not weaken that check to work around a proxy configuration.
- Have a tested backup/restore procedure and an owner-approved recovery plan for the only Super Administrator. The installer secret is not an account recovery mechanism.
- CI runs against a disposable MariaDB service in GitHub Actions. No test database is created on cPanel, and production data must never be used for automated tests.

## 1. Create the subdomain and database in cPanel

1. Create the subdomain and set its document root to the checkout's `public/` directory (for example, `/home/CPANEL_USER/qidus/public`). Keep `app/`, `config/`, `database/`, `docs/`, `resources/`, `storage/`, `tests/`, `vendor/`, Composer files, and the Git metadata outside the document root. Do not flatten the repository into the web root.
2. CSS and SVG files under `/assets/` are intentionally public browser assets; they contain presentation only and must never contain credentials or private data. Protect account and business data with server-side authorization, not by hiding CSS. The application adds a SHA-256 fingerprint to asset URLs, so browsers/CDNs fetch changed asset contents under a new URL.
3. In **MySQL Databases**, create a dedicated database and a dedicated application user; use cPanel's displayed prefixed names exactly.
4. Grant the application user the privileges needed for initial schema creation (`CREATE`, `ALTER`, `INDEX`, `INSERT`, `SELECT`, `UPDATE`, `DELETE`, and `REFERENCES` as supported). The one-time installer creates tables, so bootstrap privileges are required. After successful installation, reduce privileges to the minimum needed at runtime where the host allows it; do not grant global privileges.
5. Enable a valid TLS certificate for the subdomain and force HTTPS using cPanel's supported HTTPS redirect setting.

## 2. Clone and install dependencies outside `public/`

From cPanel Terminal, in a private directory under the account home:

```sh
cd "$HOME"
git clone <repository-url> qidus
cd "$HOME/qidus"
```

Use the intended release branch/tag. Do not run application source from a directory writable by other hosting accounts. The intended deployment is a clone containing the committed `vendor/` tree, so cPanel does not need Composer to fetch packages. Update dependencies only in the development/CI release process, and commit `composer.lock` and the matching vendor tree together.

`composer.lock` and the matching production-only `vendor/` tree (built on PHP 8.5 with `--no-dev --prefer-dist --optimize-autoloader`, without `--classmap-authoritative`) are committed in this repository and verified against `composer.lock` by CI (`identity-auth.yml`). Whenever `composer.json` changes, regenerate and commit `composer.lock` and the matching `--no-dev` `vendor/` tree together so cPanel deploys remain reproducible.

If an existing cPanel checkout already contains an older *untracked* `vendor/` directory from a manual upload, move it aside before the first pull (leaving `config/local.php` and `storage/sessions` untouched): `mv vendor vendor.bak && rm -f composer.lock && git pull origin main`. Subsequent pulls update `vendor/` automatically; remove `vendor.bak` once verified.

## 3. Configure protected settings

On the server, copy the example and edit the private file:

```sh
cd "$HOME/qidus"
cp config/local.example.php config/local.php
chmod 600 config/local.php
```

Edit `config/local.php` with actual cPanel DB host/database/user/password. Generate independent random values for `QIDUS_INSTALL_KEY` and `QIDUS_RATE_LIMIT_KEY` (at least 32 random bytes each; do not reuse them). The local config is ignored by Git and is outside `public/`; never paste secrets into chat, commit them, or put them in a URL. Verify that file ownership and permissions are private to the hosting account.

If PHP runs through a different release path or the host uses symlinked deployment directories, confirm the effective configuration file is the one under the active release checkout.

## 4. Prepare writable private session storage

The session directory is `$HOME/qidus/storage/sessions`, outside the document root. Ensure it is owned by the cPanel account and writable by the PHP handler, without making it world-writable. For example, start with `chmod 700 storage/sessions` and verify a request can create a session. The application deliberately fails closed if session storage is unavailable.

## 5. Bootstrap the first administrator

1. Visit `https://<subdomain>/install`.
2. Enter the install key from the private server configuration, plus the first technical administrator's username, display name, and password. Keep the password in a password manager.
3. Confirm the page redirects to login and sign in with that account.
4. Confirm `/install` no longer offers account creation.
5. Immediately remove the active `QIDUS_INSTALL_KEY` value from `config/local.php` (set it to an empty string) after successful installation. Keep no copy in shell history or a URL. An empty/deleted key makes the installer unable to authorize a future bootstrap.
6. Revoke schema-creation privileges from the application DB user if the host permits; retain only the permissions required at runtime.
7. Verify direct HTTPS, login, logout, session expiration, admin account management, CSRF protection, and that users without explicit Casbin policy are denied.

Do not perform these checks by running tests on production. Validate changes in CI and, if available, a separate staging deployment with its own data and secrets.

## Application error references

Application-generated 4xx/5xx error pages show a unique reference such as `QIDUS-APP-<id>`. The matching server-side PHP error-log entry includes the exception class, diagnostic message, source file/line, request method, and path; exception details are not sent to the browser. Use the reference to correlate a user report with the hosting error log. Never paste secrets from configuration or logs into support chat.

When deploying new PHP classes with a Composer autoloader generated using classmap-authoritative mode, regenerate the matching autoloader/build artifact as part of the same release. Do not copy only the view/controller files and leave the app source or `vendor/composer` metadata from a different release.

## Updating the application

Do not `git pull` over a live release without a rollback plan. Back up code/config/data as appropriate; deploy a reviewed commit that passed CI; install exactly the locked dependencies; apply reviewed schema migrations; verify health and HTTPS; and retain the previous release for rollback. Database schema changes require a separately tested, backward-compatible migration and a database backup. No automated cPanel deployment is configured by this repository yet.

## Release blockers / operational limitations

- Keep the committed `composer.lock` and `--no-dev` `vendor/` tree reviewed and regenerated together whenever `composer.json` changes.
- A supported and tested cPanel PHP version/extension set and MariaDB version must be confirmed.
- Recovery of the sole Super Administrator is not implemented; define and rehearse an owner-controlled, audited recovery procedure.
- Confirm PHP HTTPS detection and session behavior on the actual cPanel handler before production.
- Ensure security audit retention, log handling, backups, monitoring, and incident response are owned operationally.
