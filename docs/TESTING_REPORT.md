# Testing report

**Status:** The last complete implementation check passed 60 tests and 242 assertions, and the latest Vite build passed. WAMP PHP 8.3.37 has `mbstring` and `pdo_mysql`, but the installed Composer lock resolves Symfony 8.2 packages requiring PHP >= 8.4.1, so Artisan and PHPUnit stop at Composer's platform check. The lock and the `composer.json` PHP `^8.3` declaration are inconsistent. A read-only TLS connection attempt using WAMP PHP could not resolve the provided database hostname. Browser acceptance and production integrations remain unverified.

## Local automated and build checks

| Check | Result | Scope |
|---|---|---|
| `php artisan test` | Passed: 60 tests, 242 assertions | Synthetic in-memory SQLite. Suite covers auth/authorization, catalog/client, quotation/PO workflows and calculations, PDF rendering and private images, resources, settings/audit, SMTP/Redis diagnostic fakes, security middleware and benchmark rollback. |
| Phase 3 focused tests | Passed: 23 tests, 80 assertions | Settings, redaction, fail-closed mail, TLS pinning behavior and diagnostics with fakes; no network calls. |
| Quotation focused tests | Passed: 6 tests, 31 assertions | Decimal calculation, snapshots, numbering, rate warning/block option, self-approval configuration and series lock. |
| Admin views | Compiled | Laravel Blade view compilation. |
| Admin route list | Present | Settings, audit, queue and health routes. |
| `npm run build` | Passed after final UI integration | Local Vite production build. |
| Catalog synthetic benchmark | See `PERFORMANCE_FINDINGS.md` | 10,000 synthetic rows, SQLite only; transaction rolled back. |
| Hostinger MariaDB migration | Passed: 8 migration files, 41 tables | User-designated database was empty before migration. MariaDB 11.8.9; seeded 7 roles, 36 permissions, 9 categories and 11 billing units. No client/item business rows. Local `.env` has since been reset to SQLite; verified TLS reconnection remains pending. |

## Acceptance not yet exercised

- Browser verification and screenshots for login, dashboard, each business workflow, admin screens, responsive layouts, keyboard and accessibility behavior. The browser reached `/login`, but the web PHP SAPI could not load `pdo_mysql` for the database-backed session query. WAMP CLI has the driver, but cannot load the app because of the Composer platform mismatch; no successful browser run is claimed.
- Real Microsoft Entra login; no tenant credentials or callback registration are configured.
- Concurrent-user behavior, hosting limits or database query plans. Schema creation and synthetic seeding did pass against Hostinger MariaDB 11.8.9.
- Live SMTP or Redis connectivity, email delivery, queue worker operation or real failover.
- Backup creation/restore drill.
- Manual historical migration or source reconciliation. Export files were removed and not opened, parsed, imported, modified or used as fixtures.

## Current verification environment

The suite is configured to use synthetic in-memory SQLite fixtures regardless of the local `.env` connection. WAMP PHP 8.3.37 has required `mbstring` and `pdo_mysql`, but the generated Composer platform check rejects the locked Symfony 8.2 dependencies, which require PHP >= 8.4.1. Application data, settings and audit tests do not use production records. SMTP/Redis diagnostics are injected fakes; the automated suite does not make external network connections. Only schema migrations and synthetic seeders were applied to the user-designated fresh Hostinger database; the Laravel app was not deployed.
