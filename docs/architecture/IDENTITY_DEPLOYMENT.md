# Identity Foundation — Deployment Preconditions

This is a development foundation, not a production deployment guide or release approval.

## Runtime / document root

- Use a supported PHP 8.5+ runtime with PDO MySQL and mbstring, and a compatible MariaDB version.
- Configure the web document root to `public/` only. Application source, Composer files, config, migrations, private sessions, logs, backups, and uploaded documents must remain outside the document root.
- Build `vendor/` in a controlled environment and deploy the resolved, audited dependency set. The repository does not yet contain a Composer lock file.
- Require HTTPS in production. The application rejects production HTTP requests, sets secure session cookies, and emits HSTS when the request is directly seen as HTTPS. Verify HTTPS detection on the target cPanel/Apache host before enabling production mode.

## Required protected environment configuration

Provide these values through the host's protected configuration mechanism, not Git or a public file:

- `APP_ENV=production`
- `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`
- `QIDUS_INSTALL_KEY`: unique, high-entropy value of at least 32 bytes for the one-time web bootstrap
- `QIDUS_RATE_LIMIT_KEY`: independent high-entropy value of at least 32 bytes

The initial administrator setup form requires the installation key. The key is never accepted in a URL. After installation, the setup route redirects to login and cannot create another initial account. Keep the key protected and remove/rotate its active value after the initial setup according to the deployment owner’s recovery plan.

## Private writable paths

`storage/sessions/` must be writable by PHP and outside the public document root. The application fails closed if the directory is missing or not writable. Logs and all future private data paths need the same private-root access review.

## Initial schema

The one-time installer creates the identity schema from `database/schema/identity.sql` after validating the operator key. The corresponding Phinx migration is included for versioned schema management. Test both a fresh setup and an upgrade on a disposable database before production.

## Open operational gate

A recovery procedure for the only Super Administrator is not yet implemented or owner-approved. Do not rely on leaving the installer key active as a permanent recovery mechanism. Define a controlled hosting-owner recovery procedure (with independent approval and audit evidence) before production.
