# Development progress

**Current phase:** Phases 1, 2 and 3 implemented locally.
**Gate status:** Phases 2 and 3 are implemented locally. Automated and installer security checks pass. Browser checks covered all Phase 2/3 route surfaces, quotation draft editing/autosave, and administrative settings/read-only screens. Empty catalog/rate/PO/resource/source/saved-register states prevented exercising several record-driven flows. Responsive breakpoint, keyboard and accessibility acceptance remain outstanding. No application deployment was performed.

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

- Automated suite: **72 tests, 301 assertions passed** on local synthetic SQLite data, including installation unlock/security, retry, and completion safeguards.
- The user-designated fresh Hostinger MariaDB 11.8.9 database was confirmed empty, migrated successfully, and seeded with synthetic reference/access data: 39 tables; 7 roles, 36 permissions, 9 categories, 11 billing units; no client or MBOQ business records. A certificate-verified TLS connection and Laravel migration status check succeeded.
- Phase 3 focused coverage: 23 tests, 80 assertions; views compiled and admin routes were listed.
- Frontend build passed; the local catalog benchmark is recorded in `PERFORMANCE_FINDINGS.md`.
- No SMTP/Redis endpoints or Microsoft tenant were configured or contacted. The Hostinger database has schema and synthetic seed data only; no app deployment or historical data import occurred.
- Browser checks: dashboard, catalog, rate review, categories/units, clients, drafts, saved quotations, purchase orders, resources, sources, and all admin routes rendered. A synthetic client and custom-line quotation draft were created in the local preview; the draft showed a saved state and server-calculated summary. Admin forms and filters rendered without saving changes. The quotation layout was constrained to prevent page-wide overflow and keep the line table in a local scroller. Empty data prevented exercising catalog/rate approval, quotation approval/issue, PO, resource and source record workflows. Explicit mobile/keyboard/accessibility checks remain outstanding.
- No export file was opened, parsed, imported, modified, or used as a fixture. Historical source field mappings remain unverified.

## Remaining before deployment

Complete browser verification of record-driven workflows with synthetic catalog/rate/PO/resource/source records, responsive layouts, keyboard and accessibility behavior; validate target hosting PHP/runtime behavior, concurrency and query plans; configure and test the approved Entra tenant; validate SMTP/Redis only after authorized endpoint allowlisting; exercise backup restore; and obtain owner review of unresolved commercial details and manual data mappings. Local browser QA used synthetic records only. Deployment and historical data work remain separate actions.
