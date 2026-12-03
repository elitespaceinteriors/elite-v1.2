# Architecture

**Status:** Phase 1 target architecture; package versions and implementation evidence will be recorded after bootstrap.

## Runtime shape

Use a modular monolith on Laravel 13, PHP 8.3+, Blade, Livewire 4, Tailwind CSS, Vite, and Eloquent. Laravel 13 is selected because the current PHP 8.4 runtime meets its supported minimum and it is the current stable framework release. Start with a relational MySQL/MariaDB datastore; SQLite may be used only for isolated tests if behavior is compatible. No production connection is configured.

## Module boundaries

- Authentication: Entra OIDC callback, tenant/object identity, provisioning state, session lifecycle, sign-out, authentication audit events.
- Authorization: permission registry, role assignment, user overrides, resolver, policies, gates, and authorization tests.
- UI foundation: app shell, reusable Blade components, focused Livewire screens, development-only component showcase.
- Business modules: MBOQ, rates, quotations, clients, POs, resources and sources are reserved for Phase 2; do not implement them in Phase 1 beyond synthetic UI prototypes.
- Production administration: SMTP, Redis, queue monitoring, system health, hardening and backup operations are reserved for Phase 3.

## Dependency direction

HTTP routes and Livewire components validate and authorize input, then delegate nontrivial operations to focused services/actions. Policies/Gates and query scopes enforce record visibility. Views render presentation state and contain no business rules. Identity-provider claims are mapped to an internal user using `(tenant_id, object_id)`; email is a mutable contact/notification attribute, not the identity key.

## Authentication flow

Use server-side OAuth 2.0 authorization-code flow with OIDC discovery/validation, exact state correlation, nonce validation, and PKCE when supported by the chosen endpoint/library. Restrict issuer/tenant to configured allowlisted tenant IDs. Request minimum `openid profile email` scopes only if verified as necessary. Callback validates signature, issuer, audience, expiry, nonce/state, tenant and object ID. Provisioned active accounts may sign in; new, disabled, or unapproved users remain denied/pending. Regenerate session after successful authentication, log only safe identity metadata, and invalidate session on logout.

The chosen implementation must be evaluated for OAuth/OIDC support and maintenance before adding dependencies. Avoid depending on email-only account matching or arbitrary tenant endpoints.

## Authorization resolution

Apply in order: account enabled and approved; non-overridable security restriction; direct user Deny; direct user Allow; any assigned role grants; otherwise deny. Permissions are named registry entries and are enforced in routes/actions and record queries. Protect final active Super Administrator invariants transactionally. Do not cache authorization until invalidation and failure semantics are explicitly tested; correctness must not depend on Redis.

## Security boundaries

Entra proves identity, not application entitlement. The application owns permission decisions. All mutations use server-side validation and authorization. No business record is available to the browser merely because a link is hidden. Secrets are environment-managed; no credentials are committed or logged. The development showcase is disabled in production by default.

## Operational status

The workspace begins without Composer, configured extensions, SQL service, Laravel skeleton, or existing Git history. Bootstrap remains pending until Composer/package download is available. PHP 8.4.28, Node 24.21.0, npm 11.19.0, Git 2.55.0, and local PHP extension DLLs were observed on 3 December 2026.
