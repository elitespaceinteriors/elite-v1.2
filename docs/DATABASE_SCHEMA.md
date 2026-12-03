# Database schema and relationships

**Phase 1 scope:** identity and authorization foundation only. Business entities belong to Phase 2 and must not be created from export files.

## Planned foundation

- `users`: internal ID, display name, normalized email, `entra_tenant_id`, `entra_object_id`, account status (`pending`, `active`, `disabled`), last successful login, timestamps, soft-delete only if a recovery requirement is established. Unique identity constraint on tenant/object pair.
- `roles`: unique stable key, editable display name, description, protected/system flag, timestamps.
- `permissions`: unique stable key, module, label, description, non-overridable security flag.
- `role_user`: user/role foreign keys, unique pair, assigner and timestamp.
- `permission_role`: role/permission foreign keys and unique pair.
- `user_permission_overrides`: user/permission unique pair, `allow` or `deny`, reason, actor and timestamp. No row means Inherit.
- `authentication_events`: actor/user when known, event type, timestamp, correlation ID and sanitized provider/tenant metadata; never store tokens or secrets.

Names are logical targets and will be reconciled to framework conventions in migrations. Foreign keys, unique constraints, and indexes are required. Email must not substitute for immutable Entra identity. Account status and override values use explicit validated enums/constraints.

## Relationships

`users` many-to-many `roles`; `roles` many-to-many `permissions`; `users` one-to-many direct permission overrides and authentication events. Authorization is computed from active account state, security restrictions, direct override, and role grants; do not persist a potentially stale effective permission as authority.

## Phase 2/3 boundary

Clients, MBOQ items, rate history/reviews, quotations/revisions/lines, PO records/amendments, resources, source records, settings and audit logs are deferred. Design those tables only after Phase 2 approval and detailed business rules. No schema inferred from the export files is represented here.
