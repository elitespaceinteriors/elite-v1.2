# Architecture

**Status:** Implemented locally as a modular Laravel monolith. The user-designated fresh Hostinger MariaDB contains the migrated schema and synthetic reference/access data. Local `.env` connects to that database with server-certificate verification enabled; the application is not deployed.

## Runtime

Laravel 13 / PHP 8.3+, Blade, Livewire 4, Tailwind CSS, Vite and Eloquent. SQLite is used for isolated automated tests; production is expected to use an owner-selected MySQL/MariaDB-compatible database after compatibility checks. Redis is optional for cache only. Database cache fallback is the safe default. Sessions and queue drivers are not dynamically changed by Redis admin settings.

## Modules

- **Identity and access:** Microsoft Entra OIDC, pending user onboarding, role and user permission resolution, administrator protections.
- **MBOQ and clients:** catalog, categories/units, sources, reviewed rates and history, clients and contacts.
- **Quotations:** draft state/versioning, exact-decimal calculation, numbering, immutable revisions, approval, status history, PDF rendering.
- **Purchase orders:** record against an exact quotation revision, private customer attachment, amendment snapshots, and separately stored PO-line reconciliation against the immutable accepted quotation snapshot. Reconciliation writes require PO-detail and quotation access permissions and are read-only after submission.
- **Resources:** private internal reference document listing, upload and download.
- **Operations:** typed settings, encrypted SMTP/Redis secrets, allowlisted diagnostics, safe runtime configuration, audit, queue/health views, request IDs and security headers.

## Dependency direction and state boundaries

Routes and Livewire screens validate and authorize requests. Nontrivial state changes belong in focused services. Eloquent models express relationships; UI visibility is not an access control. Quotation drafts are mutable and versioned; committed revisions and PO amendment snapshots are treated as immutable. Uploaded files are stored on a private disk.

## Authentication and authorization

OIDC uses state, nonce, PKCE, signature/issuer/audience/expiry checks and tenant allowlisting. Entra identity maps by tenant and object ID. Login never auto-grants app roles. Application access resolves account state, non-overridable restrictions, direct Deny, direct Allow, role grants, then default deny. Server-side checks protect record queries, writes and downloads.

## Operational boundaries

SMTP delivery is suppressed unless an administrator has configured a valid, allowlisted endpoint. Stored credentials are encrypted. Diagnostics reject private/reserved addresses and pin a TLS connection to the vetted resolution. Redis cache activation requires a successful test for the same configuration; cache failure trips a persistent retest circuit and fails over to database cache. Neither path has been exercised against a live endpoint.

Audit records exclude secrets. Database and web logs must not include credentials or uploaded content. UI configuration follows `UI_UX_SPECIFICATION.md` and `DESIGN_SYSTEM.md`; changes to either contract require documentation updates.
