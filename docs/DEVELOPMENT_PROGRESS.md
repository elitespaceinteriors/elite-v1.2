# Development progress

**Current phase:** Phases 1, 2 and 3 implemented locally.
**Gate status:** Implementation and local automated checks are complete. A local browser smoke check reached the sign-in screen and synthetic demo dashboard. Full workflow/browser acceptance and production-runtime checks remain outstanding; no deployment was performed.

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
- Backup/restore and manual migration guidance documented; no production restore drill or data import performed.

## Confirmed commercial policy

- A quotation number is allocated on its first committed save, not while it is only a draft.
- Tax is added to subtotal.
- Creator self-approval is configurable and disabled by default.
- Unapproved catalog rates may proceed to quotation approval/issue with a clear warning by default; administrators can configure a hard stop.

## Verification and limits

- Automated suite: **60 tests, 242 assertions passed** on local synthetic SQLite data.
- The user-designated fresh Hostinger MariaDB 11.8.9 database was confirmed empty, migrated successfully, and seeded with synthetic reference/access data: 39 tables; 7 roles, 36 permissions, 9 categories, 11 billing units; no client or MBOQ business records. A certificate-verified TLS connection and Laravel migration status check succeeded.
- Phase 3 focused coverage: 23 tests, 80 assertions; views compiled and admin routes were listed.
- Frontend build passed; the local catalog benchmark is recorded in `PERFORMANCE_FINDINGS.md`.
- No SMTP/Redis endpoints or Microsoft tenant were configured or contacted. The Hostinger database has schema and synthetic seed data only; no app deployment or historical data import occurred.
- Browser login and synthetic demo dashboard rendered successfully on the local preview. Full browser acceptance across business workflows and responsive/accessibility checks remains outstanding.
- No export file was opened, parsed, imported, modified, or used as a fixture. Historical source field mappings remain unverified.

## Remaining before deployment

Complete browser verification across business workflows, responsive layouts, keyboard and accessibility behavior; validate target hosting PHP/runtime behavior, concurrency and query plans; configure and test the approved Entra tenant; validate SMTP/Redis only after authorized endpoint allowlisting; exercise backup restore; and obtain owner review of unresolved commercial details and manual data mappings. The Hostinger schema and synthetic seeding are verified, but deployment and historical data work remain separate actions.
