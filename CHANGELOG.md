# Changelog

## v1.2.1 — 2026-12-04

- Added permission-checked CSV export, sample-template downloads, and row-validated imports for MBOQ items, catalog categories, billing units, clients, and users.
- MBOQ CSV imports create items with pending rate approval and do not import rate values or approval state.
- User CSV imports create pending, roleless accounts and do not accept passwords, Entra identities, roles, or permission overrides.
- Added per-row import summaries for imported, failed, and skipped rows, including duplicate handling and actionable validation errors.
- Fixed the root Apache rewrite rule so `/resources` reaches its authenticated Laravel route while source files beneath `resources/` remain denied.
- Added the application version at the lower right of workspace and installation pages.
- Added `APP_TIMEZONE` support for consistent application-local dates; fresh installations default to `Asia/Kolkata`.
