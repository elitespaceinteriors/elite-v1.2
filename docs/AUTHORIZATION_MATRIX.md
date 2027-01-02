# Authorization matrix

## Resolution contract

1. Disabled or unapproved account: deny.
2. Non-overridable security restriction: deny.
3. Explicit user-level Deny: deny.
4. Explicit user-level Allow: allow.
5. Any assigned role grant: allow.
6. Otherwise deny.

Route middleware and application services enforce permissions server-side. Record visibility is scoped in queries/services. Hiding a link is not authorization. Downloads and administrative writes require their own permission and record checks.

## Permission registry

| Permission | Scope |
|---|---|
| `dashboard.view` | Dashboard and permitted summary data |
| `mboq.items.view`, `mboq.items.create`, `mboq.items.update`, `mboq.items.archive` | MBOQ catalog |
| `mboq.rates.view`, `mboq.rates.edit`, `mboq.rates.approve`, `mboq.rates.unlock` | Rate visibility and lifecycle |
| `mboq.sources.review` | Source and source review actions |
| `resources.view`, `resources.manage` | Private resource listing/download and resource administration |
| `clients.view`, `clients.manage` | Client and contact records |
| CSV transfers | MBOQ export: `mboq.items.view` (rate columns additionally require `mboq.rates.view`); MBOQ import: `mboq.items.create`; catalog-reference transfers: `administration.system.manage`; client export/import: `clients.view` / `clients.manage`; user export/import: `administration.users-or-permissions.manage` / `administration.users.manage` |
| `quotations.view_own`, `quotations.view_all` | Quotation register and record scope |
| `quotations.create`, `quotations.edit_own`, `quotations.edit_all` | Draft creation and edit scope |
| `quotations.override_rate` | Nonstandard rate override |
| `quotations.review`, `quotations.approve`, `quotations.revise`, `quotations.change_status` | Quotation workflow actions |
| `quotations.download` | Authorized quotation PDF/image downloads |
| `purchase_orders.view`, `purchase_orders.create`, `purchase_orders.amend`, `purchase_orders.download` | PO record actions and downloads |
| `administration.users.manage` | User approval, status and role assignment |
| `administration.roles.manage` | Role and permission assignment |
| `administration.permissions.manage` | Direct user permission overrides |
| `administration.smtp.manage`, `administration.redis.manage` | Mail and cache settings/diagnostics |
| `administration.audit.view` | Audit event search |
| `administration.system.manage` | Approved application settings, system administration, and utility tool catalog management |
| Personal utility tools | Any active signed-in user may create, update, hide, or remove only the links stored under that user's own settings key. Administrator-managed catalog entries remain read-only in the launcher. |

## High-risk checks

- Blog: `blog.view` lists posts, `blog.write` creates and edits drafts, `blog.publish` is also required to publish or change a post that is already live, and `blog.delete` moves posts to Trash. All are checked in the Livewire components as well as on the routes. Changing the API key requires `administration.system.manage`.
- Elite Marketing: `marketing.view` (campaigns and results), `marketing.contacts.view`, `marketing.contacts.manage`, `marketing.contacts.export`, `marketing.campaigns.edit` (drafts only), `marketing.campaigns.send` (start, pause, resume, stop, retry, review), `marketing.logs.view` and `marketing.settings.manage` (sending accounts, tests, log deletion). Checked on routes and on every Livewire request and service write. Super Administrator receives all; other roles receive none until granted. Unsubscribe links work without signing in.

- The final active Super Administrator is protected from demotion/removal/deactivation.
- Settings writes authorize in the service and audit before/after values; secret values are encrypted and redacted.
- SMTP and Redis tests use deployment allowlists and reject private/reserved DNS addresses. Connections are pinned to the checked IP with TLS peer-name verification.
- Unapproved rate warnings are visible in quotation review/issue flow. The hard-stop behavior is configurable; creator self-approval is configurable and disabled by default.
- Files remain private. Controllers check download permission and record access before streaming and record a safe audit event.
- CSV routes authorize downloads and imports independently. CSV import creates new records only; duplicates are skipped. User imports always create pending accounts with no Entra identity, role, password supplied by the file, or permission override. Item imports never set rate values or approval state.
- Automated feature coverage includes identity, permission resolution, settings, resources, and quotation workflows. Continue expanding route-level denial coverage for PDFs, custom images, and PO attachments before production acceptance.

## Default role policy

Configured role names are starting roles, not hardcoded authority. An administrator must explicitly assign grants. Ordinary Entra sign-in never auto-assigns privileges. Keep unknown permissions denied.

## Mobile API

Android (`/api/mobile/v1`, token) and iPhone (`/invoices/app/api`, session) use the same controllers. Every bill route also checks access to that bill's quotation.

| Endpoint | Permission |
|---|---|
| `GET me` | Signed-in user, module on |
| `GET bills`, `GET bills/{id}`, `GET bills/{id}/sheets/{name}` | `invoices.view` |
| `GET purchase-orders`, `POST bills` | `invoices.create` |
| `PUT`, `DELETE bills/{id}/measurements/{uuid}` | `invoices.edit` (own draft) or `invoices.edit_all` |
| `GET bills/{id}/download/{pdf or xlsx}` | `invoices.view` and `invoices.download` |
| `POST bills/{id}/submit` | `invoices.view` and `invoices.submit` |
