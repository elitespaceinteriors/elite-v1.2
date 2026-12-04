# Project requirements

## Objective

Build a clean, private Laravel application for Elite Space Interiors' MBOQ, rate review, quotation preparation, client records, purchase orders, internal resources and operational administration.

## Scope and evidence

`elite-mboq.md` is a functional workflow reference only. It is not an architecture, schema or policy source. The historical export files were removed and were not inspected. Use synthetic data only; actual legacy mappings remain unknown and must be prepared manually in a separate, reviewed work area.

## Implemented scope

1. Laravel application shell, documented UI specification and design system, Blade/Livewire screens and Vite build.
2. Entra OIDC identity flow, tenant allowlist and pending-account approval.
3. Role-based and direct user permission resolution with server-side authorization.
4. MBOQ catalog, category/unit configuration, source review, historical/reviewed rates, approval/locking and rate history.
5. Client/company and contact directory.
6. Quotation drafts, decimal calculations, numbering, revisions, approval and status history, PDF rendering, terms templates, custom columns and private images.
7. Purchase-order records linked to a quotation revision, private customer attachments and amendment snapshots.
8. Private reference document library.
9. Typed administration settings, encrypted secrets, SMTP/Redis diagnostics, safe cache fallback, audit, health and queue screens.
10. Automated tests and operational/data-handling documentation.
11. v1.2.2 backup management for scheduled database/application snapshots, external destinations, per-schedule retention, failure notifications, and run history.
12. v1.2.3 adjustable data-table columns and a permission-checked centralized Data Management area for supported CSV transfers.

## Gates and limits

The user explicitly approved Phases 2 and 3. A user-designated fresh Hostinger MariaDB database was migrated and seeded with synthetic reference/access data only; no client/item business rows exist. The user-managed staging application has been deployed and a Microsoft Entra connection attempt was made, but successful sign-in was not verified. The local v1.2.1 release has not been deployed. No SMTP/Redis communication, historical import, production database change, or backup restore was performed for v1.2.1. Browser verification for its CSV controls remains outstanding; do not claim unverified external integrations as complete.

## Acceptance evidence

The local automated test suite, build, migrations, view compilation and synthetic benchmark are recorded in `TESTING_REPORT.md` and `PERFORMANCE_FINDINGS.md`. Before launch, verify the actual browser flow, target database/hosting compatibility, Entra setup, operational services, restore procedure, commercial configuration and manual mappings. Deployment is a separate action.
