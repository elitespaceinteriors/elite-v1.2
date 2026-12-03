# Authorization matrix

## Resolution contract

1. Disabled or unapproved account: deny.
2. Non-overridable security restriction: deny.
3. Explicit user-level Deny: deny.
4. Explicit user-level Allow: allow.
5. Any assigned role grant: allow.
6. Otherwise deny.

Every record query and sensitive route, Livewire action, download, bulk action and background job must enforce server-side authorization. Hidden navigation is presentation only.

## Phase 1 permission registry proposal

| Permission | Module | Intent |
|---|---|---|
| `dashboard.view` | Dashboard | View permitted dashboard content |
| `mboq.items.view` | MBOQ | View catalog prototype/records |
| `mboq.items.create` | MBOQ | Create an item |
| `mboq.items.update` | MBOQ | Edit an item |
| `mboq.items.archive` | MBOQ | Archive an item |
| `mboq.rates.view` | MBOQ | View rates |
| `mboq.rates.edit` | MBOQ | Propose/edit rates |
| `mboq.rates.approve` | MBOQ | Approve a reviewed rate |
| `mboq.rates.unlock` | MBOQ | Unlock a manually locked rate |
| `mboq.sources.review` | Sources | Review source records |
| `quotations.view_own` | Quotations | View own quotations |
| `quotations.view_all` | Quotations | View all authorized quotations |
| `quotations.create` | Quotations | Create draft quotations |
| `quotations.edit_own` | Quotations | Edit own drafts |
| `quotations.edit_all` | Quotations | Edit all authorized drafts |
| `quotations.override_rate` | Quotations | Override a catalog rate in a quote |
| `quotations.review` | Quotations | Review a quotation |
| `quotations.approve` | Quotations | Approve a quotation |
| `quotations.revise` | Quotations | Create a revision |
| `quotations.change_status` | Quotations | Change commercial status |
| `quotations.download` | Quotations | Download an authorized document |
| `purchase_orders.view` | POs | View PO records |
| `purchase_orders.create` | POs | Create PO records |
| `purchase_orders.amend` | POs | Amend PO records |
| `purchase_orders.download` | POs | Download PO record documents |
| `clients.view` | Clients | View clients |
| `clients.manage` | Clients | Create/update clients |
| `administration.users.manage` | Administration | Manage application accounts |
| `administration.roles.manage` | Administration | Manage roles and assignments |
| `administration.permissions.manage` | Administration | Manage permission definitions/overrides |
| `administration.smtp.manage` | Administration | Manage SMTP settings (Phase 3) |
| `administration.redis.manage` | Administration | Manage Redis settings (Phase 3) |
| `administration.audit.view` | Administration | View audit records (Phase 3) |
| `administration.system.manage` | Administration | Manage approved system settings |

## Default role proposal

Super Administrator, Administrator, Manager, Estimator, Reviewer, Member, Viewer are configurable starting roles, not hardcoded authority. Initial assignment grants require explicit bootstrap; no ordinary Entra sign-in auto-assigns privileges.

## Protected administrator invariant

Reject any transaction that disables, demotes, removes required access from, or removes the final active Super Administrator. Recovery must be an explicit documented out-of-band administrative procedure; no hidden bypass.

## Evidence status

This is the proposed contract. Implemented/tested grants and exact role defaults will be listed at the Phase 1 gate.
