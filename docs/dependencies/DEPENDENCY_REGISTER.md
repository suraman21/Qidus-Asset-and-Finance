# Dependency Register — Identity Foundation

**Status:** provisional; not production-approved. The application targets PHP 8.5+. The Architecture Baseline requires dependency resolution, license/security review, and host validation before lock approval.

| Package | Purpose in this slice | State | Verification still required |
|---|---|---|---|
| `slim/slim` 4.x | Web routes and PSR-7 request handling | Declared in `composer.json` | Resolve exact version and test on PHP 8.5 and target cPanel |
| `slim/psr7` 1.x | PSR-7 implementation | Declared | Resolve exact version and verify integration |
| `php-di/php-di` 7.x | Dependency container | Declared | Resolve exact version and review plugin/runtime behavior |
| `laminas/laminas-authentication` 2.x | Authentication adapter/result contract; Qidus uses a custom username-only PDO adapter | Declared | Resolve exact version; verify adapter contract and component license |
| `casbin/casbin` 4.x | Server-side authorization policy evaluation | Declared | Resolve exact version; test MariaDB adapter, policy model and behavior |
| `robmorgan/phinx` 0.x | Versioned schema migrations | Declared | Resolve exact version and validate cPanel-safe migration procedure |
| `phpunit/phpunit` 12.x | Unit and MariaDB integration tests | Dev dependency | Resolve exact version and confirm CI runtime |

No `composer.lock` or `vendor/` tree is included yet because PHP/Composer are not installed in this coding environment, so the dependency graph has not been resolved or tested here. The repository no longer ignores `vendor/`, as requested, so a reviewed dependency tree can be checked in. Do not create or commit a vendor tree by hand: generate it with Composer on PHP 8.5, commit the matching lockfile and vendor tree together, then run CI, Composer audit, license review, and host validation before production.
