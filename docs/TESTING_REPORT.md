# Testing report

**Status:** Symfony dependencies are resolved to the PHP 8.3-compatible 7.4 series. WAMP PHP 8.3.37 passed the Composer platform check. The current full suite passes **72 tests and 301 assertions**, and the production frontend build succeeds. Browser testing verified dashboard rendering, synthetic client creation, quotation draft editing/autosave and health display. Broader browser acceptance and production integrations remain unverified.

## Local automated and build checks

| Check | Result | Scope |
|---|---|---|
| `php artisan test` | Passed: 72 tests, 301 assertions | Synthetic in-memory SQLite. Suite covers auth/authorization, catalog/client, quotation/PO workflows and calculations, PDF rendering and private images, resources, settings/audit, SMTP/Redis diagnostic fakes, installation wizard gates/security/retry and benchmark rollback. |
| `composer check-platform-reqs` | Passed | WAMP PHP 8.3.37 with PDO MySQL, SQLite and required extensions. |
| Phase 3 focused tests | Passed: 23 tests, 80 assertions | Settings, redaction, fail-closed mail, TLS pinning behavior and diagnostics with fakes; no network calls. |
| Quotation focused tests | Passed: 6 tests, 31 assertions | Decimal calculation, snapshots, numbering, rate warning/block option, self-approval configuration and series lock. |
| Admin views | Compiled | Laravel Blade view compilation. |
| Admin route list | Present | Settings, audit, queue and health routes. |
| `npm run build` | Passed after final UI integration | Local Vite production build. |
| Catalog synthetic benchmark | See `PERFORMANCE_FINDINGS.md` | 10,000 synthetic rows, SQLite only; transaction rolled back. |
| Installation security tests | Passed: 10 tests, 46 assertions (included in the suite total) | Token expiry and rotation, step replay, optional Redis/SMTP skips, encrypted state, admin staging, completion lock, origin/HTTPS checks and same-database retry. No production setup or Entra login. |
| Hostinger MariaDB connection and migration status | Passed: 8 migrations, 39 tables | User-designated database was empty before migration. MariaDB 11.8.9; certificate verification enabled and TLS cipher confirmed. Seeded 7 roles, 36 permissions, 9 categories and 11 billing units. No client/item business rows. |

## Acceptance not yet exercised

- Browser checks confirmed dashboard, catalog, rate review, category/unit, client, draft, saved quotation, purchase order, resource, source and all administration route surfaces render. A synthetic client and custom-line quotation draft were created in the local preview; its saved state and server-calculated totals were visible. Admin settings groups, users/permissions, roles, health, queue, audit filters, commercial templates and number series rendered without form submission or record changes. Empty lists prevented exercising catalog/rate approval, quotation approval/issue, PO, resource or source record workflows. Responsive breakpoint, keyboard and accessibility acceptance still need verification.
- Real Microsoft Entra login; no tenant credentials or callback registration are configured.
- Concurrent-user behavior, hosting limits or database query plans. Schema creation and synthetic seeding did pass against Hostinger MariaDB 11.8.9.
- Live SMTP or Redis connectivity, email delivery, queue worker operation or real failover.
- Backup creation/restore drill.
- Manual historical migration or source reconciliation. Export files were removed and not opened, parsed, imported, modified or used as fixtures.

## Current verification environment

The suite is configured to use synthetic in-memory SQLite fixtures regardless of the local `.env` connection. WAMP PHP 8.3.37 has `mbstring`, `pdo_mysql` and `pdo_sqlite`; Symfony 7.4 dependencies match the declared PHP `^8.3` requirement. Tests ran with a task-local PHP ini copy that suppresses a missing Xdebug DLL reference; the WAMP configuration itself was not changed. SMTP/Redis diagnostics are injected fakes; automated tests make no external network calls. Browser verification used local synthetic data; one agent's category/unit setup used ignored `.dev/browser-qa.sqlite`. The user-designated fresh Hostinger database was migrated and seeded with synthetic reference/access data; an earlier local browser QA flow also created synthetic client and quotation draft records there. No application deployment, historical data import, SMTP/Redis connection, or real Microsoft Entra test occurred. The callback displayed by the local preview points to port 8000 while its app was served on port 8013; align `APP_URL` with the deployed origin before attempting Entra sign-in.
