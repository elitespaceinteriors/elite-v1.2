# Testing report

**Status:** Local implementation checks are green. Browser acceptance and production integrations remain unverified.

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

## Acceptance not yet exercised

- Browser verification and screenshots for login, dashboard, each business workflow, admin screens, responsive layouts, keyboard and accessibility behavior. The local browser reached `/login` but Laravel failed on the SQLite-backed session query because the web PHP SAPI could not load SQLite PDO. The integrated app has not had a successful browser run.
- Real Microsoft Entra login; no tenant credentials or callback registration are configured.
- MySQL/MariaDB behavior, concurrent users, hosting limits or database query plans.
- Live SMTP or Redis connectivity, email delivery, queue worker operation or real failover.
- Backup creation/restore drill.
- Manual historical migration or source reconciliation. Export files were removed and not opened, parsed, imported, modified or used as fixtures.

## Test environment

PHPUnit runs against synthetic SQLite fixtures. Application data, settings and audit tests do not use production records. SMTP/Redis diagnostics are injected fakes; the automated suite does not make external network connections. Deployment remains planning only.
