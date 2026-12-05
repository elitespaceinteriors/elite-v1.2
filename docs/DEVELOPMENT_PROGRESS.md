# Development progress

**Current phase:** Phases 1, 2 and 3 implemented locally.
**v1.2.6 status:** Source-only local update; no build generated or deployed. MBOQ catalog detail links are explicit in the Code, Item / specification, Category, Unit, Historical and Reviewed cells instead of depending on a positioned row overlay. Focused feature test passes (**1 test, 5 assertions**). Browser verification confirmed all six cell links point to the correct item details route, and clicking Item / specification opened the details page. Production was not contacted.
**v1.2.5 status:** Implemented locally; no build generated or deployed. Includes the MBOQ details-route editor, transaction-bound quotation rate approval/history linkage, row-wide item links without an Actions column, visible resize handles, and category codes with an additive migration and CSV support. Full PHPUnit suite passes (**109 tests, 533 assertions**) using the configured in-memory SQLite test database. All 13 Laravel migrations apply successfully to the user-approved synthetic MariaDB database at `127.0.0.1:3307/elitelocal`. Laravel's MySQL/MariaDB schema engine now defaults to InnoDB so fresh migrations work with the WAMP MariaDB configuration. No production connection was used. Browser-based verification and visual review remain outstanding; no build or deployment was performed.
**v1.2.4 status:** Implemented locally and packaged. Import/export wizard workflows are permission-scoped, use an additive transfer-history migration, and follow the responsive Elite design system. Full automated verification passes (104 tests, 493 assertions) and the Vite production build succeeds. Desktop browser review confirmed the branded layout and import entry flow; the browser tab stalled during the export-mode switch, so the complete export journey and mobile visual review were not confirmed there. Staging, production and existing databases were not contacted.

**v1.2.4 export-step hotfix:** Fixed the 500 encountered when continuing from export field selection. The review-step template referenced `$exportFilters()` as an undefined view variable; the estimated count is now calculated by Livewire and passed explicitly to the view. Regression coverage exercises the transition for all seven supported export modules; focused test passes (1 test, 15 assertions). Not deployed.
**v1.2.3 status:** Implemented and packaged at `build/elite-v1.2.3.zip`. Adds pointer/keyboard-adjustable widths for workspace tables with per-user preferences, a permission-filtered Administration > Data Management hub for supported CSV transfers, and global dismissible 30-second feedback toasts. CSV controls are removed from the MBOQ items, catalog reference, clients, and users pages. No live database or production host was contacted.

**Browser/access limitation:** CSV UI routes and authorization are feature-tested. `/resources` is tested for authorized 200 and unauthorized 403 responses, and the Apache exception is asserted in `.htaccess`; an actual Apache/Hostinger request to `/resources` and browser interaction with CSV controls have not yet been exercised for this release. Keyboard, accessibility and responsive acceptance remain outstanding.

**v1.2.2 browser limitation:** The backup page is verified through an authenticated HTTP feature test and server-side permission checks. A browser preview was attempted against an isolated local SQLite copy, but the browser process could not reach the shell's local PHP server; no live staging/Hostinger browser action was attempted.

**v1.2.3 checks:** The full suite passes **98 tests, 442 assertions** against synthetic SQLite using WAMP PHP 8.3.37 in an isolated temporary copy. Vite production build and archive content checks are performed for this release. Resizing and toast behavior has no dedicated JavaScript test harness; actual browser interaction was not verified. The showcase is now gated by `UI_SHOWCASE_ENABLED` and `administration.system.manage`, rather than the `local` application environment.

**Current deployment finding:** The prior staging Entra connection test reached the callback but failed before code exchange because JWKS validation expected the `/common/` path instead of the tenant-scoped path returned by Microsoft metadata. The validator and synthetic metadata fixture are corrected locally. A successful live sign-in has not yet been verified; rotate the client secret exposed in chat before retrying.

## Phase 1 — Foundation, UI and access control

- Laravel 13 / PHP 8.3+ app with Livewire, Blade, Tailwind, Vite and reusable UI components.
- Microsoft Entra OIDC with tenant allowlist, state/nonce/PKCE checks, pending account approval, session lifecycle and authentication events.
- Role and direct user permission resolution, default deny and final Super Administrator protection.
- Responsive workspace shell and permission-filtered navigation.

## Phase 2 — Commercial workflow

- MBOQ categories, billing units, searchable catalog, historical and reviewed rates, source review, rate approval/locks and audit history.
- Client directory, contacts and stable legacy identifiers.
- Quotation drafts with decimal-safe calculations, optimistic save versions, first-committed-save numbering, immutable revisions, custom columns/images, approval and commercial status history.
- Commercial terms templates and configurable number series.
- PDF quotation output, purchase-order records, private customer PO attachments and additive amendments.
- Private reference document library.

## Phase 3 — Administration and operations

- Typed, audited application settings; SMTP secrets encrypted at rest and suppressed mail when configuration is invalid.
- SMTP/Redis diagnostics restricted to configured approved endpoints; validated public DNS results and pinned TLS connections.
- Redis cache failover to the database store, with a persisted circuit state requiring an administrative retest after a cache failover. Session and queue drivers are not changed by these settings.
- Searchable audit events, queue and system health screens, request correlation IDs and security headers.

## v1.2.4 — Data transfer wizard

- Import is add-only and CSV-only. Mapping, row validation and duplicate detection run before the explicit final confirmation. MBOQ items still enter pending rate review; user imports do not accept credentials or access assignments.
- Export is CSV-only and uses permission-scoped query builders. Saved quotations and purchase orders are export-only to protect committed numbering, relationships and history. User exports omit Entra identifiers, roles and permission overrides.
- Transfer history uses the additive `data_transfer_runs` migration and local private storage for generated exports and temporary staging files.
- **Verification:** WAMP PHP 8.3.37 with synthetic SQLite: 104 tests and 493 assertions pass. Vite production build succeeds. Desktop visual inspection covered the main wizard and import entry; browser automation stalled when the native confirmation interrupted switching to export mode. Export wizard workflow is covered by feature tests, but its full browser journey and mobile visual review remain unverified. Do not deploy or apply migrations to a production database as part of this task.
- Backup/restore and manual migration guidance documented; no production restore drill or data import performed.

## Confirmed commercial policy

- A quotation number is allocated on its first committed save, not while it is only a draft.
- Tax is added to subtotal.
- Creator self-approval is configurable and disabled by default.
- Unapproved catalog rates may proceed to quotation approval/issue with a clear warning by default; administrators can configure a hard stop.

## Verification and limits

- Automated suite: **73 tests, 305 assertions passed** on local synthetic SQLite data, including installer security and the quotation editor save/commit regression.
- At initial migration time, the user-designated fresh Hostinger MariaDB 11.8.9 database was confirmed empty, migrated, and seeded with synthetic reference/access data: 39 tables; 7 roles, 36 permissions, 9 categories, 11 billing units. A certificate-verified TLS connection and migration status check succeeded.
- Phase 3 focused coverage: 23 tests, 80 assertions; views compiled and admin routes were listed.
- Frontend build passed; the local catalog benchmark is recorded in `PERFORMANCE_FINDINGS.md`.
- No SMTP/Redis endpoints or Microsoft tenant were configured or contacted. No app deployment or historical data import occurred.
- Isolated port-8014 browser checks exercised synthetic client/item/source creation, source approval, reviewed-rate proposal/approval, quotation commit with number allocation, review submission, default self-approval denial, configurable self-approval and restoration to default-off, commercial status, PO recording/amendment, resource creation, commercial template/number-series creation, and admin route rendering. Quote calculation showed subtotal 1,250.00 + tax 62.50 = 1,312.50. Dashboard spacing and quotation overflow were visually checked. Explicit mobile/keyboard/accessibility checks remain outstanding.
- An earlier port-8013 browser QA pass used an incorrect assumption that the server pointed to `.dev/browser-qa.sqlite`; that file had no corresponding records. Some synthetic QA writes may have reached the configured Hostinger database. The owner asked that it remain unchanged; no further remote DB access or cleanup was attempted. See `TESTING_REPORT.md` for details and uncertainty.
- No export file was opened, parsed, imported, modified, or used as a fixture. Historical source field mappings remain unverified.

## Remaining before deployment

Complete responsive, keyboard and accessibility browser acceptance; validate target hosting PHP/runtime behavior, concurrency and query plans; configure and test the approved Entra tenant; validate SMTP/Redis only after authorized endpoint allowlisting; exercise backup restore; and obtain owner review of unresolved commercial details and manual data mappings. Deployment and historical data work remain separate actions.

**v1.2.7 status:** Applied the supplied Elite Burgundy stylesheet and design tokens globally across the authenticated workspace, shared app layout, sign-in and installation views. Follow-up fixes removed the sidebar footer and Historical listing column, eliminated duplicate inline role/user notices, and added confirmed per-user permission switches with reason logging. Compact sidebar sizing/alignment, state-aware toggle icon/label and burgundy primary-link contrast are corrected. The reference's illustrative metrics and extra actions were excluded; app data, routes, permission checks and supported functionality remain sourced from the existing implementation. Local verification completed with WAMP PHP 8.3.37 and isolated in-memory SQLite: 111 tests and 549 assertions passed. Vite production build succeeded; local catalog, role and user permission pages were visually checked, including both sidebar states. No staging or production deployment occurred.
**v1.2.7 local follow-up:** Added Administration → Modules controls for module availability, built-in form field configuration, and supported custom fields. MBOQ item creation and permission-scoped CSV imports can propose a rate into pending review; quote editor updates include typeahead client selection/creation, revised remarks fields and an Add-action catalog table. Rate review is a catalog action rather than a sidebar link. Browser review covered Modules, MBOQ item add/import, and quotation editor without saving records. Fixed the MBOQ module card to show its full supported column list, including `proposed_rate` for rate editors. The three additive migrations were applied to the approved synthetic localhost database at `127.0.0.1:3307/elitelocal`; no production database, build, or deployment was used for this follow-up.
**v1.2.7 navigation follow-up:** Consolidated the existing Items, quotation, purchase-order and Resources links into a single permission-filtered **MBOQ and Quotations** sidebar group in both Blade layouts. Categories & units is no longer a sidebar entry; its existing link on the catalog page and route remain. No route, permission, or record behavior changed. Local browser smoke checks loaded all six destinations successfully; no build or deployment was performed.
**v1.2.7 menu search follow-up:** Added an expandable sidebar search that filters links as the user types, expands matching groups, shows an empty result message, and restores the menu on Escape or close. Search behavior was verified in the local browser. The frontend asset bundle was rebuilt for local use; no release archive or deployment was produced.
**v1.2.7 catalog-code follow-up:** Removed category-code and MBOQ item-code inputs from their respective forms. Category codes are generated from category names (`Civil Works` → `CW`, `Electrical` → `ELE`, multiword names use up to three initials). New items and items moved to another category get a category prefix and a three-digit sequence; sequence allocation is transactional and feature tests cover creation, sequence progression and category changes. Menu search now appears directly in the expanded sidebar. Local browser checks confirmed menu filtering, the code-free item form, and the live category-code preview. Vite build and changed-file PHP syntax checks pass; full PHPUnit suite passes (126 tests, 622 assertions). The additive sequence migration was applied to the approved synthetic MariaDB database at `127.0.0.1:3307/elitelocal`. No build archive or deployment was created.

**v1.2.7 responsiveness follow-up:** Local MariaDB profiling found that the item editor performed 12 application-module schema checks and 12 repeated reads for the same module metadata in a lifecycle. The form render/save itself measured about 57–207 ms and 132 ms respectively on localhost, but the 53-statement save path could amplify latency on a hosted database. Added request-scoped module metadata reuse, with immediate cache refresh on admin configuration writes, and a regression test that checks one module-row lookup across repeated form/validation reads. A local browser automation attempt timed out before a post-fix visual interaction; browser verification and remote-host latency profiling are still outstanding. No production system was contacted and no release build was created.

**v1.2.7 production package:** Built `build/elite-v1.2.7.zip` with the current application source, Composer dependencies and Vite assets. Archive inspection confirmed the installable entry points are present and local `.env`, `installed.lock`, database exports, temporary QA copies and runtime data are absent. SHA-256: `7E8064980CB4DAAE412F18A9FC1576EE7E0497256ED57CF5606DFB73CCEBC4E8`. No deployment was performed.

**v1.2.8 staging responsiveness investigation:** Hostinger confirms the site runs PHP 8.3.37 with OPcache enabled, while the provided stage DB host was the remote `srvNNNN.hstgr.io` endpoint. Hostinger's same-account application/database path is `127.0.0.1:3306`; the remote hostname is intended for off-host connections. This configuration is a strong likely source of added database round-trip latency, but a live before/after stage timing was unavailable and no stage data was accessed. Local code also performed repeated settings table and row lookups during request boot, and forced the database cache store when optional Redis was skipped. Settings reads now reuse request-scoped table/row state, and cache configuration preserves the configured file/database/array fallback. Installer/deployment guidance documents the correct same-host route. Tests: 70 focused tests / 299 assertions passed on PHP 8.3.37 with in-memory SQLite; synthetic editor stress checks completed with all writes rolled back. No production/stage database write, migration, or deployment was performed.
