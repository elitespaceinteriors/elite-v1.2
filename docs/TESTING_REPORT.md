# Testing report

**Status:** Symfony dependencies are now resolved to the PHP 8.3-compatible 7.4 series. WAMP PHP 8.3.37 passed the Composer platform check and the full test suite (60 tests, 242 assertions). A certificate-verified TLS connection and Laravel migration status check succeeded against the user-designated Hostinger database. The local browser smoke check rendered sign-in and the synthetic demo dashboard; full workflow acceptance and production integrations remain unverified.

## Local automated and build checks

| Check | Result | Scope |
|---|---|---|
| `php artisan test` | Passed: 60 tests, 242 assertions | Synthetic in-memory SQLite. Suite covers auth/authorization, catalog/client, quotation/PO workflows and calculations, PDF rendering and private images, resources, settings/audit, SMTP/Redis diagnostic fakes, security middleware and benchmark rollback. |
| `composer check-platform-reqs` | Passed | WAMP PHP 8.3.37 with PDO MySQL, SQLite and required extensions. |
| Phase 3 focused tests | Passed: 23 tests, 80 assertions | Settings, redaction, fail-closed mail, TLS pinning behavior and diagnostics with fakes; no network calls. |
| Quotation focused tests | Passed: 6 tests, 31 assertions | Decimal calculation, snapshots, numbering, rate warning/block option, self-approval configuration and series lock. |
| Admin views | Compiled | Laravel Blade view compilation. |
| Admin route list | Present | Settings, audit, queue and health routes. |
| `npm run build` | Passed after final UI integration | Local Vite production build. |
| Catalog synthetic benchmark | See `PERFORMANCE_FINDINGS.md` | 10,000 synthetic rows, SQLite only; transaction rolled back. |
| Hostinger MariaDB connection and migration status | Passed: 8 migrations, 39 tables | User-designated database was empty before migration. MariaDB 11.8.9; certificate verification enabled and TLS cipher confirmed. Seeded 7 roles, 36 permissions, 9 categories and 11 billing units. No client/item business rows. |

## Acceptance not yet exercised

- Full browser verification and screenshots for each business workflow, admin screens, responsive layouts, keyboard and accessibility behavior. A local smoke check successfully rendered `/login` and the synthetic demo dashboard.
- Real Microsoft Entra login; no tenant credentials or callback registration are configured.
- Concurrent-user behavior, hosting limits or database query plans. Schema creation and synthetic seeding did pass against Hostinger MariaDB 11.8.9.
- Live SMTP or Redis connectivity, email delivery, queue worker operation or real failover.
- Backup creation/restore drill.
- Manual historical migration or source reconciliation. Export files were removed and not opened, parsed, imported, modified or used as fixtures.

## Current verification environment

The suite is configured to use synthetic in-memory SQLite fixtures regardless of the local `.env` connection. WAMP PHP 8.3.37 has `mbstring`, `pdo_mysql` and `pdo_sqlite`; Symfony 7.4 dependencies now match the declared PHP `^8.3` requirement. Tests ran with a task-local PHP ini copy that suppresses a missing Xdebug DLL reference; the WAMP configuration itself was not changed. Application data, settings and audit tests do not use production records. SMTP/Redis diagnostics are injected fakes; the automated suite does not make external network connections. Only schema migrations and synthetic seeders were applied to the user-designated fresh Hostinger database; the Laravel app was not deployed.
