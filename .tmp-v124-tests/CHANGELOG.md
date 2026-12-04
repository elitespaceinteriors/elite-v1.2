# Changelog

## v1.2.3 — 2026-12-04

- Added adjustable column widths to application data tables with accessible resize controls and user-scoped preferences.
- Added an Administration > Data Management hub for the supported CSV modules, preserving module-specific authorization.
- Removed import/export controls from the MBOQ items, catalog reference, clients, and users pages; data transfer is managed centrally.
- Added global, dismissible 30-second error, warning, success, and informational toasts, including messages added during Livewire updates.

## v1.2.2 — 2026-12-04

- Added administrative daily, weekly, and monthly backup scheduling with independent retention limits and strict-retention mode.
- Added private MySQL/MariaDB or SQLite logical database ZIP, full application-directory ZIP, and combined ZIP generation with checksums and archive integrity checks.
- Added multiple independently validated external destinations backed by installed, deployment-configured remote Laravel filesystem disks.
- Added per-destination upload/revalidation, failure notifications, scheduled execution, and recent run status.
- Added the backup management page, browser-based pending-migration action, and setup-wizard check for PHP ZipArchive.
- Added `docs/BACKUP_RETENTION_BEHAVIOR.md` and updated backup/restore guidance.
- Security note: full-directory ZIPs include `.env`; protect them as secrets and enable destination encryption at rest.

## v1.2.1 — 2026-12-04

- Added permission-checked CSV export, sample-template downloads, and row-validated imports for MBOQ items, catalog categories, billing units, clients, and users.
- MBOQ CSV imports create items with pending rate approval and do not import rate values or approval state.
- User CSV imports create pending, roleless accounts and do not accept passwords, Entra identities, roles, or permission overrides.
- Added per-row import summaries for imported, failed, and skipped rows, including duplicate handling and actionable validation errors.
- Fixed the root Apache rewrite rule so `/resources` reaches its authenticated Laravel route while source files beneath `resources/` remain denied.
- Added the application version at the lower right of workspace and installation pages.
- Added `APP_TIMEZONE` support for consistent application-local dates; fresh installations default to `Asia/Kolkata`.

