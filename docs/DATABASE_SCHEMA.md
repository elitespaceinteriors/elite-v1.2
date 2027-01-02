# Database schema

**Status:** Implemented locally and migrated to the user-designated fresh Hostinger MariaDB 11.8.9 database. The database was empty before migration and contains synthetic access/reference seed data only, with no client or MBOQ records. No application deployment occurred.

## Table groups

| Group | Tables | Key relationships and purpose |
|---|---|---|
| Identity and access | `users`, `roles`, `permissions`, `role_user`, `permission_role`, `user_permission_overrides`, `authentication_events` | Entra identity maps to internal users; roles grant registry permissions and user overrides allow/deny directly. |
| MBOQ and clients | `mboq_categories`, `billing_units`, `clients`, `client_contacts`, `item_sources`, `source_review_records`, `mboq_items`, `item_rate_history` | Items reference category/unit/source and retain historical/reviewed rates and rate history. Clients own contacts. |
| Quotations | `quotation_number_series`, `quotation_sequences`, `quotation_families`, `quotation_revisions`, `quotation_drafts`, `quotation_lines`, `quotation_custom_columns`, `quotation_custom_values`, `quotation_status_histories`, `commercial_templates` | Families hold numbered histories; revisions snapshot client and commercial content; drafts are mutable until committed. |
| Purchase orders | `purchase_orders`, `purchase_order_amendments` | A PO references client and exact quotation revision; amendments preserve before/after snapshots. |
| Resources and operations | `resource_documents`, `website_blog_texts`, `system_settings`, `audit_events`, `operational_checks`, plus Laravel `jobs`, `job_batches`, `failed_jobs`, `cache`, `sessions` | Private reference files, typed/encrypted settings, audit trail and sanitized connectivity checks; standard queue/cache/session tables. |
| Elite Marketing | `marketing_lists`, `marketing_contacts`, `marketing_suppressions`, `marketing_campaigns`, `marketing_attachments`, `marketing_recipients`, `marketing_api_logs` | Starting a campaign copies its contacts to recipients, which are also the send queue. Opt-outs apply per channel across all lists. |

## Main relationship map

```mermaid
erDiagram
  USERS ||--o{ ROLE_USER : assigned
  ROLES ||--o{ ROLE_USER : contains
  ROLES ||--o{ PERMISSION_ROLE : grants
  PERMISSIONS ||--o{ PERMISSION_ROLE : assigned
  USERS ||--o{ USER_PERMISSION_OVERRIDES : overrides
  MBOQ_CATEGORIES ||--o{ MBOQ_ITEMS : categorizes
  BILLING_UNITS ||--o{ MBOQ_ITEMS : measures
  MBOQ_ITEMS ||--o{ ITEM_RATE_HISTORY : tracks
  ITEM_SOURCES ||--o{ MBOQ_ITEMS : supports
  CLIENTS ||--o{ CLIENT_CONTACTS : has
  CLIENTS ||--o{ QUOTATION_FAMILIES : receives
  QUOTATION_FAMILIES ||--o{ QUOTATION_REVISIONS : versions
  QUOTATION_REVISIONS ||--o{ QUOTATION_LINES : contains
  QUOTATION_REVISIONS ||--o{ QUOTATION_STATUS_HISTORIES : records
  QUOTATION_LINES ||--o{ QUOTATION_CUSTOM_VALUES : extends
  QUOTATION_CUSTOM_COLUMNS ||--o{ QUOTATION_CUSTOM_VALUES : defines
  CLIENTS ||--o{ PURCHASE_ORDERS : issues
  QUOTATION_REVISIONS ||--o{ PURCHASE_ORDERS : accepted_revision
  PURCHASE_ORDERS ||--o{ PURCHASE_ORDER_AMENDMENTS : amends
```

## Integrity and data rules

- Foreign keys use cascade, restrict, or null-on-delete according to record ownership. Number sequences are unique by series and financial year; revision numbers are unique within a family; PO normalized numbers are unique per client.
- Client, source, and resource records support soft deletion where appropriate. Quotation revisions and PO amendments are immutable snapshots in the application workflow.
- Decimal storage uses `DECIMAL`, with calculation services using exact decimal arithmetic. Never use binary floating point for money.
- Stored upload paths are private disk paths. Do not expose storage paths directly or serve the storage directory publicly.
- Audit and authentication events intentionally omit secrets and business payloads unless an explicitly reviewed audit field is needed.
- `legacy_identifier` fields are optional crosswalk keys; actual historical mappings have not been inspected or verified.

## Operational considerations

SQLite is used for automated tests; MariaDB 11.8.9 schema creation and synthetic seeding were also verified. Still validate concurrent locking behavior, query plans, decimal behavior under application traffic, hosting limits and backup/restore before operational use. The export files were not opened or used.

## Mobile additions

- `mobile_access_tokens`: hashed one-time codes and access tokens for the Android app, with expiry and last use.
- `ra_measurements.uuid` (unique) and `ra_measurements.revision`: identify a line created on a phone and detect that someone else changed it.
