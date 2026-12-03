# Project requirements

## Objective

Build a fresh, private Laravel application for Elite Space Interiors' MBOQ catalog, rate review, quotation preparation, saved quotations, and purchase-order record workflows. Use Laravel Blade, Livewire, Alpine.js, Tailwind CSS, Vite, Eloquent, and MySQL/MariaDB, with Microsoft Entra authentication and Laravel-managed RBAC/UBAC.

## Evidence and scope

`../elite-mboq.md` was reviewed in full. It reports only visible UI behavior as observed on 3 December 2026. The existing site's runtime, schema, backend, hosting, and full authorization rules remain unknown. Observed workflow concepts include searchable/filterable MBOQ items, reviewed and historical rates, quote drafts and saved revisions, commercial statuses, PO records, Resources, and a source-import review surface.

## Phase 1 deliverables

1. Fresh Laravel foundation and documented local/runtime prerequisites.
2. Authoritative UI/UX specification, design tokens, and reusable component system.
3. Consistent application shell and interactive synthetic-data prototypes for the twelve requested screens.
4. Microsoft Entra OIDC authentication with tenant allowlisting, pending account provisioning, secure sessions, and authentication logs.
5. Configurable RBAC plus per-user Inherit/Allow/Deny overrides, permission registry, Policies/Gates, and authorization tests.
6. UI showcase available in development and disabled by default in production.
7. Browser verification, screenshots, synchronized documentation, and a Git checkpoint.

## Phase boundaries

Phase 1 only is authorized now. Phase 2 business modules and Phase 3 production administration are not to be implemented until the respective explicit approval gate. No production deployment is included.

## Data restrictions

The actual export files are not inspected, modified, imported, executed, or used as fixtures. Keep the files out of Git and public directories. Use synthetic records only. Actual legacy mapping remains a Phase 3 documentation task based on separately supplied structural metadata or approved access.

## Acceptance evidence

The phase gate requires runnable setup, automated authentication/authorization tests, a browsable UI, accessible component states, and explicit reporting of unresolved Entra credentials/configuration. Any blocked evidence must be labeled pending, not inferred from source code alone.
