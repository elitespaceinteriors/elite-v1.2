# Invoice & RA Billing — Phase 0 Repository Audit

**Spec:** `INVOICE_MODULE_MASTER_SPEC.md` (external handoff, provided by the owner).
**Audited application:** this repository (Elite MBOQ — "Elite Space Interiors" workspace). The spec names the target `hub.elite`; this is the same platform under a different label. Confirm with the owner that this repository *is* the intended host before any build.
**Date:** 2026-12-29.
**Status:** Audit only. No schema change, no code, no migration, no deployment. Awaiting approval before Phase 1.

> This is the Phase 0 deliverable the spec mandates (§20, §22): *"Your first response must be an audit report, not code."* It also honours this repo's `AGENTS.md` phase-gate rule.

---

## 1. Executive summary

- The platform is **Laravel 13 / PHP 8.3, Livewire 4 + Blade + Tailwind 4 + Vite 8**, Eloquent, Microsoft Entra OIDC auth, a custom role/permission RBAC, a module on/off registry, an audit logger, private local file storage, and decimal-safe money math via `brick/math`. All of this is directly reusable by the billing module.
- A **Purchase Order module already exists** (`PurchaseOrder`, `PurchaseOrderAmendment`, `PurchaseOrderService`, routes, controller, approval workflow). It can serve as the upstream source the spec requires — **but its shape differs materially from the spec's assumptions** (see §4). This is the single most important finding.
- **There is no `Project` entity.** The spec is project-centric throughout; this app is **client-centric**, with `project_name`/`location` stored as *free-text fields on a quotation revision*. This is a structural gap to resolve before Phase 1.
- **A "PO" here is a customer PO issued against an accepted quotation revision.** It has **no line-item table of its own** — its billable lines are a frozen JSON snapshot (`commercial_snapshot.lines`) copied from the quotation's `quotation_lines` at record time. The spec assumes PO line items are first-class rows with stable IDs. The billing module must bind to **`quotation_lines.id` (+ the PO's frozen snapshot)**, not to a non-existent `po_items` table.
- No invoice / RA-bill / measurement tables or models exist. The billing module is greenfield on the data side and would add only billing-owned tables, exactly as the spec requires.

**Recommendation:** proceed to a Phase 1 *plan* (not code) once the owner resolves the open decisions in §9 — above all the **project model** and the **PO-vs-quotation line-item source** questions.

---

## 2. Platform and conventions (reuse targets)

| Concern | What exists | Reuse for billing |
|---|---|---|
| Framework | Laravel `^13.17`, PHP `^8.3` | Follow as-is |
| Frontend | Livewire `^4.4`, Blade, Tailwind `^4`, Vite `^8`, Alpine (no duplicate runtime) | Build billing screens the same way |
| Money/decimal | `brick/math` BigDecimal, `RoundingMode::HalfUp`, `decimal:*` casts | Mandatory for all billing math (spec §18) |
| PDF | `barryvdh/laravel-dompdf` | Reuse for bill/abstract/invoice PDFs (spec §10.3) |
| Excel | `phpoffice/phpspreadsheet` + pinned SheetJS 0.20.3 (browser) | Reuse for exports (spec §10.4) |
| Auth | `MicrosoftOidcService` (Entra OIDC), `auth` + `approved` middleware | No change; billing routes sit behind the same middleware |
| RBAC | `Role`, `Permission`, `UserPermissionOverride`, `User::hasPermission()`; **no `app/Policies/`** — authz is `hasPermission()` in services + `can:<permission>` route middleware | Add billing permissions the same way (spec §15) |
| Module gating | `ApplicationModule` + `ModuleConfigurationService::isEnabled('<key>')` (keys include `purchase_orders`, `clients`, `mboq_items`, `catalog_reference`, `data_management`) | Register a `billing`/`invoice` module key |
| Audit | `AuditLogger::record(action, ?subject, before[], after[], metadata[])` → `audit_events`, with request/correlation id | Reuse for every billing state change (spec §16.1) |
| Files | `Storage::disk('local')` under `private/...`, randomized names, authz-checked download routes | Reuse for measurement photos, certificates, invoice PDFs |
| Routing | Modular route files (`routes/purchase-orders.php`, etc.) included from `web.php`; names like `purchase-orders.show` | Add `routes/billing.php` |
| Services | Business logic in `app/Services/*Service.php` (not controllers); `DB::transaction` + `lockForUpdate` for financial writes; optimistic `lock_version` on quotation revisions | Mirror this exactly (spec §14.2, §18) |
| Tests | PHPUnit, `tests/Feature` + `tests/Unit` (26 test files) | Add billing unit + feature tests |

**Known environment caveat (from `DEVELOPMENT_PROGRESS.md`):** the WAMP PHP CLI reports `vendor/autoload.php` unreadable to PHPUnit's bootstrap, so automated tests often can't run in this environment. Plan for this; don't claim green tests that didn't execute.

---

## 3. Existing domain models (relevant subset)

- **Client side:** `Client`, `ClientContact`. No `Project`.
- **Catalog (BOQ master):** `MboqCategory`, `MboqItem`, `BillingUnit`, `ItemRateHistory`, `ItemSource`, `SourceReviewRecord`. `BillingUnit` = units of measure (reuse for measurement units).
- **Quotation (pricing + accepted scope):** `QuotationFamily` → `QuotationRevision` → `QuotationLine` (+ `QuotationCustomColumn/Value`, `QuotationStatusHistory`, numbering/sequence models, `CommercialTemplate`).
- **Purchase order:** `PurchaseOrder`, `PurchaseOrderAmendment`.
- **Platform:** `User`, `Role`, `Permission`, `UserPermissionOverride`, `AuditEvent`, `SystemSetting`, `ApplicationModule`, `ResourceDocument`, backup/data-transfer models.

---

## 4. The PO / line-item integration contract (critical)

The spec's mental model is: **PO header + PO line items (stable IDs) = source of truth; billing reads them.** In this repository that maps as follows.

### 4.1 `purchase_orders` (header) — actual columns
`id`, `client_id`, `quotation_revision_id`, `po_number`, `normalized_po_number`, `legacy_identifier`, `received_date`, `status` (`draft → submitted → approved` / `rejected` / `returned`), `recorded_by`/`submitted_by`/`decided_by`, customer-attachment fields, `commercial_snapshot` (JSON), `line_reconciliation` (JSON), `po_value`, `gst_percentage`, `gst_included`, `po_subtotal`, `po_gst_amount`, `po_total_value`, timestamps. Unique on `(client_id, normalized_po_number)`.

- Relationships: `client()`, `revision()` (→ `QuotationRevision`), `amendments()`.
- **The PO has no `po_items` table.** Its billable lines are `commercial_snapshot['lines']`, each `{item_code, title, description, unit, quantity, selling_rate, amount}`, frozen by `PurchaseOrderService::acceptedSnapshot()` at record time.

### 4.2 Where real line items live: `quotation_lines`
`id`, `quotation_revision_id`, `display_order`, `mboq_item_id` (→ catalog), `item_code`, `title`, `description`, `category_name`, `unit_name`, `rate_approval_status`, `quantity DECIMAL(18,4)`, `selling_rate DECIMAL(18,4)`, `amount DECIMAL(18,2)`.

These are the **approved BOQ lines** the spec calls "PO line items." They carry the stable IDs (`quotation_lines.id`, and `mboq_items.id`) the billing module should bind to.

### 4.3 Consequence for billing
Each RA-bill item must reference, at minimum:
- `purchase_order_id` (the customer PO being billed), and
- the **source line**: `quotation_line_id` (live) **plus** the PO's frozen `commercial_snapshot.lines[index]` captured as the immutable billing snapshot.

A PO is billable only once **`status === 'approved'`** (the spec's "approved/active/billable" rule, §4.4). The existing `line_reconciliation` JSON (PO-side quantity/rate vs quoted) is the nearest existing analogue to a measurement/abstract and is worth reading before designing the abstract.

### 4.4 Read interfaces to reuse (no new HTTP calls)
- `PurchaseOrderService` (record/transition/amend/reconciliation) — read model + status rules.
- `QuotationAccessService::assertMayView()/assertMayModifyRevision()` — authorization/scoping on every PO/quotation lookup.
- `QuotationNumberingService` — quotation number display; pattern to follow for RA-bill numbering.
- Models `PurchaseOrder`, `QuotationRevision`, `QuotationLine` directly, within existing scopes.

The billing module must treat all of the above as **read-only** and must not add PO/quotation create/edit surfaces.

---

## 5. Spec requirement → repository mapping

| Spec requirement | Status here | Action |
|---|---|---|
| Read PO header + line items (read-only) | PO header ✅; "line items" = quotation lines / PO snapshot ⚠️ | Bind to `quotation_lines.id` + PO snapshot; **no `po_items`** |
| Clients, projects masters | Clients ✅; **Projects ❌** | Decide: add `project` entity, or key billing by client+PO and treat project as the PO's quotation `project_name` (§9.1) |
| PO amendments read-only | `PurchaseOrderAmendment` ✅ (but amends PO *number/date*, not line qty/rate) | Clarify what an "approved amendment to quantities" means here (§9.5) |
| Measurement sheets / lines | ❌ none | New billing-owned tables |
| RA bills, revisions, certification, deductions, retention, advances | ❌ none | New billing-owned tables |
| Tax invoice register, receipts, allocations | ❌ none | New billing-owned tables |
| Variation register | ❌ none (PO `line_reconciliation` is the closest existing idea) | New billing-owned tables |
| Decimal-safe money, audit, private files, RBAC, module gating | ✅ all present | Reuse |
| PDF + Excel outputs | ✅ DomPDF + PhpSpreadsheet in use | Reuse |

---

## 6. Proposed billing-owned tables (for the Phase 1 plan — not yet built)

All new, all billing-owned; **no** PO/BOQ/item/project tables created here. Decimal precision to follow existing convention (`DECIMAL(18,4)` qty/rate, `DECIMAL(18,2)` amounts).

- Config: `billing_profiles`, `billing_number_sequences`, `measurement_methods`, `deduction_types`.
- RA bills: `ra_bills`, `ra_bill_items` (with source refs + immutable snapshot), `ra_bill_revisions`, `ra_bill_submissions`, `ra_bill_attachments`.
- Measurements: `measurement_sheets`, `measurement_lines`, `measurement_line_attachments`.
- Certification/deductions: `ra_certifications`, `ra_certification_items`, `ra_deductions`, `retention_ledger`, `advance_ledgers`.
- Tax/collections: `sales_invoices`, `sales_invoice_lines`, `invoice_tax_components`, `receipts`, `receipt_allocations`, `receipt_reversals`.
- Variations: `variations`, `variation_items`, `variation_approvals`.

Every `ra_bill_item` stores: `purchase_order_id`, `quotation_line_id`, `mboq_item_id`, and a snapshot of `{item_code, description, unit, approved_qty, rate, amount, source_revision}`.

---

## 7. Conflicts and risks (must resolve before building)

1. **No Project entity** — spec's project dashboards/scoping don't map. Blocks the data model until decided (§9.1).
2. **PO line items are a quotation snapshot, not PO rows** — binding billing to the wrong source would break traceability and the "never rewrite history" rule (§9.2).
3. **"Approved PO quantity" is ambiguous** — PO amendments here change number/date, not quantities; approved quantities effectively come from the accepted quotation revision. PO-cap enforcement (spec §7) needs a defined quantity source (§9.5).
4. **Repository identity** — spec targets `hub.elite`; confirm this repo is the host (§9.0).
5. **Tax/GST, TDS, retention, cess** — spec marks these VERIFY; must come from the accountant/contracts, not assumptions (spec §10.2, §23).
6. **Reference bill format** — no canonical RA/measurement template is in the repo; measurement formulas and abstract columns can't be finalized without it (spec §23.2–23.5).
7. **Test execution** — WAMP PHPUnit bootstrap issue (see §2) limits automated verification in this environment.
8. **`export-data.xlsx` / `export-data.sql` are off-limits** (AGENTS.md) — no historical billing data may be read or imported; use synthetic fixtures only.

---

## 8. Proposed phase plan (high level — awaiting approval)

Mirrors the spec's §20 phases, adapted to this repo:
- **Phase 1** — billing module registration + permissions + read-only PO/quotation-line selection + billing-time snapshots + RA numbering + statuses + audit/attachments. No PO/BOQ/project editing.
- **Phase 2** — measurement sheet + methods/formulas + calculation service + item subtotals.
- **Phase 3** — previous-bill aggregation + cumulative/PO-cap engine + variation detection + abstract.
- **Phase 4** — RA workflow (draft/review/approve/submit) + revisions + PDF.
- **Phase 5** — certification + deductions + retention + advances.
- **Phase 6** — tax invoice register + receipts/allocations + outstanding/ageing + accounting export mapping.
- **Phase 7** — dashboards/reports + reconciliation + UAT + perf/security + controlled deployment.

Each phase: feature branch, incremental, tested, documented under `docs/billing/`, no destructive/production actions without explicit approval.

---

## 9. Open decisions for the owner (blockers marked ★)

0. **★ Host repo:** Is this repository the `hub.elite` the spec means? (The PO/quotation platform strongly suggests yes.)
1. **★ Project model:** Add a real `Project` entity, or key billing by **Client + PO** and derive "project" from the quotation's `project_name`/`location`? This decides the entire data model and navigation.
2. **★ Billable line source:** Confirm billing binds to **`quotation_lines` (via the accepted revision on the PO) + the PO's `commercial_snapshot`**, and that there is intentionally no separate PO-item master.
3. **Billable trigger:** Confirm RA billing is allowed only when `purchase_orders.status === 'approved'`.
4. **Previous-bill basis:** Certified vs submitted quantities for cumulative/cap (spec recommends certified).
5. **★ PO cap / amendment source:** What is the authoritative "approved PO quantity" per item — the accepted quotation line quantity? How is an *increase* approved upstream (new quotation revision, or a PO amendment that would need to carry quantities)?
6. **Reference RA/measurement bill template** for columns + measurement formulas + units (mm vs m).
7. **Tax/GST/TDS/retention/advance** rules — confirm with the accountant; implement as configuration.
8. **Invoice timing + statutory numbering** (on submission, on certification, or another milestone).
9. **Accounting integration** (TallyPrime export vs none for now).
10. **Approval roles / separation of duties** mapped to existing permissions.

---

## 10. Explicit confirmations the spec asks for

- **No** PO / PO-item / BOQ / PO-amendment / client / project tables will be created or edited by the billing module. ✅ (reads existing `PurchaseOrder`, `QuotationRevision`, `QuotationLine`, `MboqItem`, `Client`.)
- **PO/quotation data is read-only** to billing; billing owns only RA/measurement/certification/invoice/receipt records + immutable snapshots. ✅
- **Submitted / certified / invoiced / received are distinct states**; certified bills immutable; history never silently rewritten. ✅ (design intent; enforced in Phase 4–6.)
- No production data, deployment, or destructive action without explicit owner approval. ✅ (AGENTS.md + spec §21.)

---

**Next step:** owner resolves §9 (at least the ★ items), then I produce the Phase 1 implementation plan (schema, services, routes, screens, permission matrix, fixtures) for approval — still no code until that plan is approved.
