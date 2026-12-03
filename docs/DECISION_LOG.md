# Decision log

## D-001 — Clean Laravel redevelopment

- **Decision:** Start a new application; do not convert or reuse the existing site's architecture.
- **Reason:** The master prompt defines a clean redevelopment, and the reference does not expose implementation details.
- **State:** Accepted.

## D-002 — Laravel 13 baseline

- **Decision:** Target Laravel 13 on PHP 8.3+, with the available PHP 8.4.28 runtime.
- **Reason:** Laravel's official current release notes list Laravel 13 and PHP 8.3 minimum; local PHP 8.4 satisfies it.
- **State:** Proposed; verify package and deployment compatibility during bootstrap.

## D-003 — Functional prototype is not the production module

- **Decision:** Phase 1 interactive screens use labeled synthetic preview data; Phase 2 implements commercial behavior.
- **Reason:** The user requested UI evaluation before complete business backend.
- **State:** Accepted.

## D-004 — Account onboarding is approval-gated

- **Decision:** Entra authentication never automatically grants workspace access; pending users require administrator approval.
- **Reason:** Explicit master prompt requirement.
- **State:** Accepted.

## D-005 — Tenant allowlist source

- **Decision needed:** Select the approved Entra tenant ID(s) and administrator bootstrap mechanism.
- **Options to evaluate:** One configured tenant (default recommendation); explicit allowlist of organization-controlled tenant IDs.
- **State:** Pending user/Entra administrator configuration; use no tenant until configured.

## D-006 — Deployment runtime

- **Decision needed:** Confirm production hosting plan/server PHP version, database engine/version, scheduled task and queue support before deployment planning.
- **State:** Pending; no production assumptions or changes.

## D-007 — Phase gate

- **Decision:** Stop after Phase 1 deliverables and request explicit Phase 2 approval.
- **State:** Accepted.
