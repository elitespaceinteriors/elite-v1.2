# Testing report

## v1.2.3 release checks

- Full PHPUnit suite: **98 tests passed, 442 assertions** on synthetic in-memory SQLite using WAMP PHP 8.3.37 from an isolated temporary application copy. The copy excluded `.env`, runtime storage, historical exports, and workspace tooling.
- Data Management feature coverage verifies unauthenticated redirect, denial without module access, and available transfer actions for a Super Administrator.
- UI showcase feature coverage verifies it is disabled by default, remains permission-gated when enabled, and renders for a Super Administrator.
- `npm run build` and `git diff --check` passed. The release ZIP audit verifies required source/assets and excludes `.env`, installation lock, database files, and historical exports.
- Column-resize interactions, Livewire toast updates, screen reader output, and browser responsiveness were not tested in a browser. No live site, database, mail, or storage service was contacted.

## v1.2.1 release checks

- Full PHPUnit suite: **86 tests passed, 398 assertions**. It ran under WAMP PHP 8.3.37 on an isolated temporary code copy with synthetic SQLite fixtures. The copy explicitly excluded the workspace `.env`, SQLite database, runtime storage, and historical export files.
- CSV coverage includes template downloads and importing each actual sample file; exports; rate-field visibility; row validation; duplicate skip behavior; import summaries; pending/roleless user imports; and independent import/export permissions.
- Resource coverage verifies a `resources.view` user receives 200, a user without it receives 403, and the root Apache rule routes the exact application path before continuing to deny source files.
- `npm run build`, PHP syntax checks for the new controller/service/tests, and `git diff --check` passed.
- No Hostinger database, live site, SMTP, Redis, or Entra connection was contacted. The Apache rewrite was inspected and asserted in a feature test but was not exercised through an Apache server; CSV controls were not browser-tested for this release.

**Status:** Symfony dependencies are resolved to the PHP 8.3-compatible 7.4 series. WAMP PHP 8.3.37 passed the Composer platform check. The final suite passes **73 tests and 305 assertions**, and the production frontend build succeeds. An explicitly isolated port-8014 SQLite browser pass exercised representative Phase 2 and Phase 3 record workflows. Entra, SMTP, Redis, responsive-breakpoint, keyboard and accessibility acceptance remain unverified.

## Local automated and build checks

| Check | Result | Scope |
|---|---|---|
| `php artisan test` | Passed: 73 tests, 305 assertions | Synthetic in-memory SQLite. Suite covers auth/authorization, catalog/client, quotation/PO workflows and calculations, PDF rendering and private images, resources, settings/audit, SMTP/Redis diagnostic fakes, installation wizard gates/security/retry, Livewire quotation save/commit and benchmark rollback. |
| `composer check-platform-reqs` | Passed | WAMP PHP 8.3.37 with PDO MySQL, SQLite and required extensions. |
| Phase 3 focused tests | Passed: 23 tests, 80 assertions | Settings, redaction, fail-closed mail, TLS pinning behavior and diagnostics with fakes; no network calls. |
| Quotation focused tests | Passed: 6 tests, 31 assertions | Decimal calculation, snapshots, numbering, rate warning/block option, self-approval configuration and series lock. |
| Admin views | Compiled | Laravel Blade view compilation. |
| Admin route list | Present | Settings, audit, queue and health routes. |
| `npm run build` | Passed after final UI integration | Local Vite production build. |
| Catalog synthetic benchmark | See `PERFORMANCE_FINDINGS.md` | 10,000 synthetic rows, SQLite only; transaction rolled back. |
| Installation security tests | Passed: 10 tests, 46 assertions (included in the suite total) | Token expiry and rotation, step replay, optional Redis/SMTP skips, encrypted state, admin staging, completion lock, origin/HTTPS checks and same-database retry. No production setup or Entra login. |
| Isolated browser database migrations | Passed: 9 migrations plus synthetic reference/access seed | New workspace-local `.dev/phase23-browser-20261203.sqlite`, explicitly forced with process-scoped SQLite overrides; preview ran on port 8014. |
| Hostinger MariaDB connection and migration status | Passed: 8 migrations, 39 tables | User-designated database was empty before migration. MariaDB 11.8.9; certificate verification enabled and TLS cipher confirmed. Seeded 7 roles, 36 permissions, 9 categories and 11 billing units. No client/item business rows. |

## Acceptance not yet exercised

- Isolated browser checks covered dashboard, catalog, source and rate approval, clients, quotation draft/commit/revision, submission, approval policy, commercial status, PO record/amendment, resources, templates, numbering, users/permissions, roles, settings, health, queue and audit pages. The quote `QT-26-27-001-R0` committed at subtotal 1,250.00 + 62.50 tax = 1,312.50; default creator self-approval returned 403; enabling it locally allowed the test and was restored to default-off. A synthetic customer PO and amendment and a dummy `.test` resource reference were recorded in the isolated DB. No real documents or external integrations were used.
- Real Microsoft Entra login; no tenant credentials or callback registration are configured.
- Concurrent-user behavior, hosting limits or database query plans. Schema creation and synthetic seeding did pass against Hostinger MariaDB 11.8.9.
- Live SMTP or Redis connectivity, email delivery, queue worker operation or real failover.
- Backup creation/restore drill.
- Manual historical migration or source reconciliation. Export files were removed and not opened, parsed, imported, modified or used as fixtures.

## Current verification environment

## v1.2.2 backup acceptance

- WAMP PHP 8.3.37 synthetic SQLite suite: **93 tests, 423 assertions passed**. This includes schedule order/local-time checks, schedule and retention validation boundaries, admin page permission/render coverage, all three generated ZIPs, `.env` presence in the full-directory snapshot, successful uploads to a fake remote disk, and proof that a failed destination does not block a valid destination.
- PHP syntax checks passed for all new backup services, models, migration, Livewire admin screen and tests. `npm run build` passed after the backup UI changes.
- No real S3/FTP/SFTP endpoint, SMTP delivery, production database, production backup, or restore drill was contacted or exercised. The test's external disks and database are synthetic.
- Browser preview was attempted against the isolated local SQLite copy, but the computer-use browser could not reach the temporary PHP server; browser visuals remain unverified.
- A scheduler provider must invoke `php artisan schedule:run` each minute. The scheduler integration was unit-tested through schedule eligibility and ordering; no live host cron was configured.
- The server must have ZipArchive enabled. The installer now checks this extension.

The automated suite uses synthetic in-memory SQLite fixtures regardless of `.env`. WAMP PHP 8.3.37 has `mbstring`, `pdo_mysql` and `pdo_sqlite`; Symfony 7.4 matches PHP `^8.3`. Tests ran with a task-local PHP ini copy that suppresses a missing Xdebug DLL reference; WAMP itself was not changed. SMTP/Redis diagnostics are injected fakes; automated tests make no external network calls. The port-8014 browser pass was isolated to the new workspace-local SQLite file. An earlier port-8013 browser pass was mistakenly assumed isolated; `.dev/browser-qa.sqlite` remained empty while the browser displayed records. The admin QA agent reports it created a temporary role, template, numbering series and company-profile setting, then restored some values; the commercial agent reports a synthetic client, catalog item, source/rate review and draft quote. The actual target and final state of those writes are unverified. The user asked that the Hostinger database remain unchanged, so no cleanup or further remote access was attempted. No application deployment, historical data import, SMTP/Redis connection, or real Microsoft Entra test occurred. Align `APP_URL` with the deployed origin before Entra sign-in.
