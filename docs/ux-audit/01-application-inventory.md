# 01 — Application Inventory

Elite MBOQ v1.3.30 · audited 30 December 2026 · audit only, no application code changed

The app has 87 application routes, 24 Livewire components and one shared page shell. All modules are reachable by a full administrator.

## Architecture

- Laravel 13, PHP 8.3, Livewire 4, Blade, Alpine, Tailwind 4 and Vite 8.
- Catalogue, editor, RA workspace and administration are Livewire. Quotation register and detail, purchase orders and the RA list are mostly Blade with forms.
- Access is enforced with permission gates and module switches. The menu hides what a user cannot open.
- The active shell is `resources/views/components/layouts/app.blade.php`. A second file, `resources/views/layouts/app.blade.php`, appears unused.

## Modules and routes

"Isolated" means the synthetic copy. "Live" means opened read-only on the running app.

| Module | Route | Main UI | Evaluated |
|---|---|---|---|
| Sign-in | /login, /administrator/login | Sign-in options | /login used in isolated copy; administrator form read in code only |
| Dashboard | /dashboard | Cards, recent lists | Isolated and live |
| Profile | /profile | Form | Isolated, viewed |
| MBOQ catalogue | /mboq/items, /mboq/items/{id} | Filters, table, form, dialogs, rate history | Isolated; list also live |
| Rate review | /mboq/rate-review | Two forms, decisions, locks | Isolated and live |
| Categories and units | /admin/catalog-reference | Two forms and tables | Isolated, viewed |
| Quotation editor | /quotations/create, /quotations/drafts/{id} | Autosave form, line grid, catalogue | Isolated only: opening it writes a draft |
| Quotation register | /quotations/saved | Filters, table, bulk delete | Isolated and live |
| Quotation detail | /quotations/{revision} | Details, workflow, inline edit, history | Isolated |
| Quotation correction | /quotations/{revision}/correct | Creates a draft, then opens the editor | Code only: the link itself writes |
| Record PO | /quotations/{revision}/record-purchase-order | PO form | Not exercised: the tested quotation already had a PO, so the route returned 409. The same shared form was tested through Edit PO |
| PO register | /purchase-orders | Search, table | Isolated and live |
| PO detail | /purchase-orders/{id} | Comparison, Edit dialog, amendment | Isolated |
| RA register | /invoices | Search, table | Isolated and live |
| New RA bill | /invoices/create | PO chooser | Isolated |
| RA workspace | /invoices/{raBill} | Items, measurements, dialogs, sheets | Isolated only: opening it can write billing data |
| Resources | /resources | List | Isolated, viewed |
| Clients | /clients | List, form | Isolated; list also live |
| Sources | /sources | Form, review list | Isolated; also live |
| Users / Roles / Modules | /admin/users, /admin/roles, /admin/modules | Permission and field editors | Isolated, viewed; saves not run |
| Data management | /admin/data-management | Four-step import/export | Isolated, step 1 and mode switch only |
| Utility tools | /admin/utility-tools | List, form | Isolated, viewed |
| Templates / Numbering | /admin/commercial/templates, /admin/commercial/quotation-number-series | List, form | Isolated, viewed |
| Settings / My company | /admin/operations/settings, /admin/my-company | Grouped settings | Isolated, viewed; connection tests not run |
| Health / Backups / Queue / Audit | /admin/health, /admin/backups, /admin/queue, /admin/audit | Status and logs | Isolated, viewed; health and audit also fetched live |
| Component showcase | /__dev/components | Developer page | Isolated, viewed |
| Installer | /install | Setup wizard | Not accessible: the app is already installed |

The remaining routes are form submissions, file downloads and CSV links. They were not called on the live app.

## Roles

| Role | Result |
|---|---|
| Full administrator | All modules shown |
| Viewer (synthetic) | Menu shows Dashboard, Items, All Quotations and Purchase Orders. Rate review, new quotation, RA bills, clients, resources, users and health returned 403 |
| Estimator, Manager, Member, Reviewer, Administrator | Exist but were not signed in to; behaviour is not confirmed |

## Shared parts

- **Components:** `ui-button`, `ui-badge`, `ui-input`, `ui-panel`, each duplicated under `ui/`; `csv-tools`, `data-module-icon`, `app-version`.
- **Scripts:** toasts, decimal formatting and column resizing, all applied globally.
- **Styles:** `app.css` (older blue and slate rules) overridden by `elite-burgundy.css` (current tokens).
- **Dialogs:** 16 custom, one native. **Tables:** one resize script and two pagination templates.
