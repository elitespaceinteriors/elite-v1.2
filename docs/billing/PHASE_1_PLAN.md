# Invoices & RA Billing — Phase 1 (delivered contract)

Phase 1 lays the module, access-control surface and financial schema for RA (running-account) billing. It is deliberately a foundation: it does **not** implement measurement, cumulative/PO-cap control, tax, retention, certification, tax invoices, receipts, or the full approval workflow. Those are later phases; their permission keys are registered now so authorization is coherent, but their tables and commercial rules are not built (AGENTS.md: do not invent material commercial policy).

Owner decisions behind this phase: **D-043** (module identity), **D-044** (Client + approved PO, no Project entity), **D-045** (billable source = PO's accepted quotation lines + frozen commercial snapshot; billing only from an approved PO), **D-046** (scope = foundation + RA-bill schema).

## Delivered

### Module + access control (RBAC & UBAC)
- `ModuleConfigurationService::MODULES['invoices']` — label "Invoices", path `/invoices`. The global `EnsureApplicationModuleEnabled` middleware 404s `/invoices/*` when the module is disabled.
- `PermissionCatalog` gains the `invoices.*` set under module "Invoices". Because both the role UI (`RoleManager`) and the per-user override UI (`UserManager`) read the catalog, the keys appear in **both** RBAC and UBAC screens with no extra code.
- Migration `2026_12_30_000001_register_invoices_permissions.php` idempotently inserts the keys into the `permissions` table and grants super-admin the base keys only.
- `PermissionRoleSeeder` grants super-admin the base keys and **excludes** the granular / separation-of-duties keys (`invoices.approve`, `invoices.self_approve`, `invoices.certify`, `invoices.invoice_issue`, `invoices.receipt_entry`, `invoices.manage_settings`) from the auto-grant — admins assign those to real staff.

| Key | Phase 1 status |
| --- | --- |
| `invoices.view` | Enforced (register, show) |
| `invoices.create` | Enforced (draft from approved PO) |
| `invoices.edit`, `invoices.edit_all` | Enforced (edit own draft / any draft; composite gate `invoices.edit-draft`) |
| `invoices.submit` | Enforced (draft → submitted) |
| `invoices.download` | Registered (attachment/PDF download — later) |
| `invoices.review`, `invoices.approve`, `invoices.self_approve` | Registered; enforced when the review/approve workflow lands |
| `invoices.certify`, `invoices.invoice_issue`, `invoices.receipt_entry` | Registered for later phases |
| `invoices.manage_settings` | Registered (billing settings — later) |

### Schema (billing-owned only — migration `2026_12_30_000002_create_ra_billing_tables.php`)
Decimal convention: `DECIMAL(18,4)` for quantities/rates, `DECIMAL(18,2)` for amounts.
- `ra_bills` — header: `client_id`, `purchase_order_id`, `quotation_revision_id`, `ra_number` + `normalized_ra_number`, `sequence` (per PO), `status` (`draft`/`submitted` in Phase 1, sized for the full lifecycle), snapshotted `project_name`/`location`, nullable `subtotal`/`tax_amount`/`total`, `created_by`/`submitted_by`/`submitted_at`, `lock_version`. Unique `(client_id, normalized_ra_number)` and `(purchase_order_id, sequence)`.
- `ra_bill_items` — `ra_bill_id`, nullable `quotation_line_id`/`mboq_item_id` (traceability, null-on-delete), `display_order`, immutable `source_snapshot` JSON `{item_code, title, description, unit, approved_qty, rate, amount, source_revision}`, `this_bill_quantity`, `this_bill_amount`.
- `ra_bill_attachments` — private file metadata (`path`, `original_name`, `mime`, `size`, `uploaded_by`).
- `ra_bill_number_sequences` — per financial-year counter.
- `ra_bill_status_histories` — `from_status`/`to_status`/`changed_by`/`remark` audit trail.

### Models, numbering, service
- `RaBill`, `RaBillItem`, `RaBillAttachment`, `RaBillStatusHistory`, `RaBillNumberSequence` with decimal/array casts and relationships. `PurchaseOrder::raBills()` is **read-only** (hasMany); billing adds no PO write surface.
- `RaBillNumberingService::allocate()` mirrors quotation numbering (FY sequence, `lockForUpdate`, bounded collision loop; provisional format `RA-<FY>-NNNN`).
- `RaBillService`:
  - `createDraftFromPurchaseOrder()` — asserts `invoices.create`, PO `status === 'approved'`, and `QuotationAccessService::assertMayView` on the PO's revision; freezes each snapshot line into `ra_bill_items`; allocates the RA number and per-PO sequence; records status history and an audit event. All within `DB::transaction` with the PO row locked.
  - `updateItems()` — saves decimal-normalized this-bill quantities, recomputes amounts decimal-safely from the frozen rate (`brick/math`, half-up), under `lock_version` optimistic locking; draft-only.
  - `submit()` — `invoices.submit`-gated draft → submitted; requires at least one billed quantity.

### Routes / UI
- `routes/invoices.php` (`auth`+`approved`, prefix `invoices`, each route `can:invoices.*`-gated), required from `routes/web.php`.
- `RaBillController` (index, create-from-PO, store, show, updateItems, submit) and `invoices/{index,create,show}` Blade views following the design system.
- Nav entry under "MBOQ and Quotations", gated by `@can('invoices.view')`.

## Verification
`php artisan test` (in-memory SQLite) — full suite **166 passed, 824 assertions**: the prior 155 stay green plus 11 new `tests/Feature/Invoices/RaBillTest.php` cases covering RBAC gating (view allowed/denied), UBAC allow/deny overrides, module-disabled 404, approved-PO-only creation, immutable approved-line snapshot, per-FY numbering increment, decimal-safe this-bill quantities, and permission-gated submit. No production database, browser, or deployment was involved.

## Deferred (later phases — not built here)
Measurement capture; cumulative billed vs PO-cap control; tax/GST/TDS; retention/advance/deductions; certification; tax invoices; receipts/collections; variations; the full review→approve→certify workflow; attachment upload/download and RA-bill PDF. No commercial formula for any of these is invented in Phase 1.
