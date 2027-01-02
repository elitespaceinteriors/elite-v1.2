# Decision log

## D-037 — Keep Livewire reset actions separate from internal helpers

- **Decision:** Livewire action methods that receive container-injected services should delegate to a private helper for internal calls. Do not call the public action as a normal method unless all required arguments are supplied.
- **Reason:** A utility-tool save succeeded, then the page raised `ArgumentCountError` when it called `resetForm()` without the injected catalog service.
- **State:** Fixed locally in v1.3.27. Browser reload confirmed the page renders and the saved tool remains listed; the Clear form action completed without an error. No deployment or release archive was produced.

## D-036 — Managed workspace utility tools

- **Decision:** Store workspace launcher links as a JSON catalog in the existing system settings table. Only enabled HTTPS links appear for signed-in users. Users with `administration.system.manage` may create, update, order, hide, and remove entries. Use the existing SiteSnap IOS and SiteSnap APK links as defaults. Keep audit entries for create/update/remove actions.
- **Reason:** Let an authorized administrator maintain the launcher without a source-code edit while preserving safe external-link handling and the current two destinations.
- **State:** Implemented locally in v1.3.26 with no new database migration and a role-protected Livewire management page. Browser inspection confirmed the two defaults and form render; create/update/delete submissions were not exercised. No release archive or deployment was performed.

## D-034 — PO module permission-gated collection and review

- **Decision:** Keep the existing persisted Purchase Orders module switch. When enabled, record required customer PO metadata and a private attachment against the latest approved quotation revision; create an initial draft PO and require a separate permission-controlled approval transition. When disabled, retain the legacy quotation status action. Use explicit PO permission keys and do not seed those granular permissions onto the super-administrator role.
- **Reason:** Capture the customer PO without altering quotation snapshots, separate collection from approval, and support role or direct-user assignment through existing authorization.
- **State:** Implemented locally with a migration and synthetic workflow assertions updated. PHP syntax, Blade caching, route discovery, the full migration sequence on in-memory SQLite, and diff checks passed. PHPUnit and authenticated browser verification remain unconfirmed because the local WAMP PHP runner reports `is_readable()` false for its bootstrap and the available browser tab is at sign-in. No production database, build, or deployment used.

## D-033 — Preserve new Livewire classes in production autoload maps

- **Decision:** When the production build reuses a locked dependency archive with an optimized Composer class map, explicitly include application classes introduced after that dependency archive in both generated Composer maps and assert they autoload from the final package.
- **Reason:** The deployed v1.3.11 package omitted `App\Livewire\UserProfile`, causing Laravel to reject the `/profile` route action during route-cache commands.
- **State:** Release script and package checks updated locally; v1.3.12 archive passed the production autoload check. No production connection or deployment performed.

## D-030 — Dompdf-safe quotation PDF layout and page numbering

- **Decision:** Use table-based layout for PDF sections that Dompdf renders inconsistently with flex, grid, or CSS columns. Apply header colors directly to table cells. Add accurate `Page {PAGE_NUM} of {PAGE_COUNT}` labels to every rendered page through the Dompdf canvas for both approved and draft PDF downloads. Explicitly suppress borders in nested layout cells, constrain the client name/GSTIN columns, compact company metadata, normalize repeated line breaks in item descriptions, and tune typography/spacing against the supplied HTML visual reference without copying its sample quotation data.
- **Reason:** The supplied QT-26-27-011-R0 PDF exposed missing header styling, broken category/terms layout, and an invalid total-page counter.
- **State:** Implemented locally. PHP lint and Blade compilation pass; visual PDF recheck is pending because the local browser download was blocked and the in-app browser could not reconnect. No release archive or deployment performed.

## D-031 — Align quotation term numbering and final odd term

- **Decision:** Render term numbers in a dedicated aligned cell in PDF, Word and Excel exports. When there is an odd number of terms, let the final term span the full available width.
- **Reason:** The final term wrapped within only half the terms card and its continuation line did not align consistently with the numbered text.
- **State:** Implemented locally. PHP syntax and Blade compilation pass; no export preview or release build performed.

## D-032 — Quotation export menu and print margins

- **Decision:** Keep the approved quotation page's Download dropdown for Word, Excel and PDF. Set broader horizontal print margins across the three exports.
- **Reason:** The user asked to restore the prior export control after trying a preview modal, while retaining the requested document whitespace.
- **State:** Restored locally; preview route removed. Local syntax/route/view checks pass; no build or deployment performed.

## D-029 — Personal profile and company document settings

- **Decision:** Each user may update their own phone number and private profile picture. Only a Super Administrator may view or change the My Company settings used in generated documents. Quotation template terms are copied into the editable quotation terms when a template is selected; clearing the template does not erase existing edits.
- **Reason:** Provide user-specific contact details and one authorized company identity for quotation and future document exports, while preserving user edits to commercial terms.
- **State:** Implemented locally. Profile migration and browser verification remain outstanding; no build or deployment performed.

## D-028 — Quotation DOC and XLSX export parity

- **Decision:** Approved quotation PDF, DOC, and XLSX downloads follow the supplied quotation template structure: branded document header, client and preparer/reviewer blocks, category-grouped items with category descriptions and subtotals, two-decimal values, totals, and terms. Preserve existing custom quotation columns at the end of the line table. Write user-provided spreadsheet strings as literal text to prevent formula interpretation.
- **Reason:** Keep non-PDF quotation downloads consistent with the approved customer-facing document while retaining supported custom-field content and safe spreadsheet behavior.
- **State:** Implemented locally in v1.3.11. Existing quotations are regenerated from their current revision each time they are downloaded. Fixed BigDecimal subtotal formatting and the spreadsheet exporter namespace after browser checks reproduced both failures. PHP lints, Composer autoload, Blade cache and `git diff --check` pass; browser actions for DOC, XLSX and PDF returned to the quotation record without an error page. Downloaded files were not opened for visual content review. Optional company phone, email, and website settings are available for export headers; no example contact details are hardcoded. No build or deployment performed.

## D-027 — Quotation revision numbering and returned corrections

- **Decision:** Initial quotations use R0. A new revision number may be assigned only when a committed approved quotation is revised. A returned quotation is corrected in place at its existing revision number, then re-enters review; submitted, draft, and PO Received quotations cannot start a newly numbered revision.
- **Reason:** Revision numbers represent approved snapshots, while reviewer-requested corrections are changes to the same unapproved quotation cycle.
- **State:** Implemented locally. Focused feature coverage was added; execution remains unverified because the configured PHPUnit bootstrap could not be opened by WAMP PHP.

## D-026 — Directly approved catalog rate updates

- **Decision:** A catalog rate edit is an immediate approval when the user has both `mboq.rates.edit` and `mboq.rates.approve`. Require a rate with at most two decimal places, an effective date, and a reason; write the approved rate and history atomically. Pending proposals for the same item are marked rejected as superseded.
- **Reason:** The item-detail rate update is intended to maintain the approved selling rate directly, without a second review step.
- **State:** Implemented locally; PHP syntax and Blade compilation pass. Focused PHPUnit coverage was added but could not be executed because WAMP PHPUnit reports the existing `vendor/autoload.php` bootstrap as unreadable.

## D-025 — v1.3.5 permission registry and decimal input precision

- **Decision:** Add the catalog-reference view and data import/export permissions through a normal forward migration as well as the first-install seeder. Restrict newly submitted quotation quantities, rates, tax percentages, MBOQ imported rates, and reviewed/historical rate proposals to at most two decimal places. Keep existing stored decimal precision intact; display formatting remains two decimal places.
- **Reason:** Existing installations upgraded with `migrate` did not receive permission rows that were only registered by the seeder, leaving the controls unavailable. UI steps alone did not prevent API payloads with four decimal places.
- **Rollback:** The migration keeps the permission rows on rollback so any role assignments or user overrides are not silently destroyed.
- **State:** Migration applied to the approved synthetic local database; browser confirmed permission controls are present. Automated PHP tests remain unverified because PHPUnit cannot read the existing vendor bootstrap from the E: workspace under WAMP PHP, although PHP can require the file directly.

## D-023 — Quotation ownership and sharing

- **Decision:** Ordinary users see drafts they authored and committed quotation families they created. `quotations.view_all` grants all saved quotations; creator/admin-managed family shares grant scoped view or edit access. An explicit view-only share prevents mutation even when the user has other quotation workflow permissions.
- **State:** Implemented locally in v1.3.3; the additive member table and permission migration has been applied to the approved synthetic local MariaDB database. Browser and automated verification remain outstanding.

## D-024 — Draft quotation PDF

- **Decision:** The quotation record page can download a PDF marked DRAFT with a diagonal watermark on every page. This is a separate action from approved-only final-document downloads and still requires `quotations.download` plus quotation visibility.
- **State:** Implemented locally in v1.3.3; visual PDF verification remains outstanding.

## D-020 — Quotation approval updates catalog rates

- **Decision:** Saving/committing a quotation does not approve MBOQ rates. Approval atomically approves linked catalog lines, updates their current rate and creates traceable rate-history entries. Custom non-catalog lines remain unapproved and retain the quotation warning.
- **State:** Implemented in v1.3.0; feature tests verify that commit leaves rates pending and approval creates the approved rate-history link.

## D-021 — Inline edits preserve committed quotation revisions

- **Decision:** Editing items from a saved quotation prepares a new revision draft and opens the normal draft editor; it never mutates the committed revision.
- **State:** Implemented in v1.3.0.

## D-022 — Draft deletion access

- **Decision:** Single and bulk draft deletion require `quotations.drafts.delete` and per-draft edit access; selected deletion is limited to 100 drafts per request.
- **State:** Implemented in v1.3.0.

## D-001 — Clean Laravel redevelopment

- **Decision:** Build a clean Laravel application. Treat `elite-mboq.md` as a workflow/UI reference only.
- **State:** Accepted and implemented.

## D-002 — Laravel 13 baseline

- **Decision:** Laravel 13, PHP 8.3+, Livewire/Blade, Tailwind and Vite.
- **State:** Implemented locally; target-host compatibility remains to be verified.

## D-003 — Synthetic data and export boundary

- **Decision:** Use synthetic data only. Do not inspect or import `export-data.xlsx` or `export-data.sql`; they were removed and remain excluded from Git.
- **State:** Accepted and maintained.

## D-004 — Account onboarding is approval-gated

- **Decision:** Entra authentication proves identity but does not grant application access. New accounts remain pending until approved.
- **State:** Implemented and covered by auth tests.

## D-005 — Tenant allowlist

- **Decision:** Restrict OIDC to configured tenant IDs; do not accept arbitrary tenants.
- **State:** Implemented; staging tenant setup was attempted. The first live callback failed because JWKS validation expected a common-endpoint path; a tenant-specific path fix is prepared, and successful live sign-in remains to be verified.

## D-006 — Deployment runtime

- **Decision needed:** Confirm host, PHP/extensions, database, HTTPS, scheduler/queue, secrets and backup support.
- **State:** App deployment remains pending. A fresh Hostinger MariaDB 11.8.9 database was supplied by the user, confirmed empty, then migrated and seeded with synthetic reference/access rows. No production business data or app deployment occurred.

## D-007 — Quotation numbering

- **Decision:** Allocate a quotation number only on first committed save. Drafts do not consume a number. Lock the numbering series once allocation begins.
- **Proposed default format:** `QT-YY-YY-NNN-R#` (for example `QT-26-27-001-R0`) with Indian financial-year sequencing. Series can be named/configured before use.
- **State:** Allocation timing confirmed by user and implemented; confirm prefix, year convention, sequence width/start and multi-series policy before launch.

## D-008 — Tax calculation

- **Decision:** Tax is calculated on top of subtotal.
- **State:** Confirmed by user and implemented with exact decimal calculations.

## D-009 — Creator self-approval

- **Decision:** Make self-approval configurable, disabled by default.
- **State:** Confirmed by user and implemented.

## D-010 — Unapproved rate issuance

- **Decision:** Allow approval/issue with a clear warning by default. Provide a configurable hard stop.
- **State:** Confirmed by user and implemented.

## D-011 — Backup and restore

- **Decision:** Document a reviewed backup/restore process and verify via an isolated restore drill before production use.
- **State:** Procedure documented; no live backup or restore drill has been run.

## D-012 — Phase gates

- **Decision:** User explicitly approved implementation of Phases 2 and 3. Stop at the local phase gate; deployment and production data work are out of scope.
- **State:** Implementation complete; browser acceptance remains outstanding and is reported separately.

## D-013 — CSV import trust boundaries

- **Decision:** CSV imports create new records only and skip existing unique keys. Item imports leave rates and approval pending. User imports create pending, roleless accounts and do not accept passwords, Entra identities, or permissions. Client duplicate handling follows the existing unique GSTIN constraint; matching company names without GSTIN remain allowed for separate entities.
- **State:** Implemented in v1.2.1.

## D-014 — Application timezone

- **Decision:** Read Laravel's application timezone from `APP_TIMEZONE`; default fresh installations to `Asia/Kolkata`.
- **State:** Implemented in v1.2.1; the deployment environment may select another valid IANA timezone.

## D-015 — Backup schedules, destinations and archive scope

- **Decision:** Daily schedules select one or more weekdays; weekly schedules select one weekday; monthly schedules select the 1st and/or 15th. When schedules coincide, daily executes before weekly and monthly. Each external destination references a deployment-configured remote Laravel filesystem disk and a private path prefix; provider credentials stay outside application settings. Full-directory archives include `.env`, so archive confidentiality requires restricted access and provider-side encryption at rest.
- **State:** Implemented in v1.2.2. Weekly selection semantics and the scheduling order are explicit defaults; confirm organizational retention/security requirements before production use.

## D-016 — Configurable UI component showcase

- **Decision:** `UI_SHOWCASE_ENABLED=true` is the explicit switch for exposing the synthetic component showcase, including outside local development. Continue to require `administration.system.manage` for its route and navigation; default remains disabled.
- **State:** Implemented in v1.2.3 following the user's request to expose the showcase when the flag is enabled.

## D-017 — Data transfer formats and safe module scope

- **Decision:** v1.2.4 supports CSV only because no XLSX parser or writer is installed. JSON remains unsupported. Imports are limited to modules with an existing validated add-only CSV import path. Saved quotations and purchase orders are export-only; their document numbering, committed relationships, commercial snapshots and line history must not be recreated through bulk import.
- **Decision (updated in v1.2.9):** Imported rows are mapped to supported fields and dry-run validated before confirmation. Existing rows remain skipped for modules other than MBOQ items. For MBOQ items, a blank/omitted item code creates a new item with a generated category-based code; a supplied normalized item code must match an existing record and updates non-empty mapped fields only when the user has `mboq.items.update`. Unmatched codes are invalid; repeated item codes within one uploaded file are skipped. `proposed_rate` is available only to users with `mboq.rates.edit` and creates pending rate history; imports never directly change an approved selling rate or approval state. Access-control assignments remain outside the import surface.
- **Decision:** User exports contain name, email, status and timestamps only. Entra identifiers, local-admin status, roles, super-admin status and per-user permission overrides are excluded.
- **State:** Implemented locally in v1.2.4; 104 tests / 493 assertions pass. Desktop wizard layout and import entry were visually reviewed. Export-mode browser navigation and mobile visual review remain unverified because the local browser tab stalled during its confirmation dialog.

## D-018 — MySQL/MariaDB migration table engine

- **Decision:** New MySQL and MariaDB tables default to InnoDB through Laravel's database connection configuration, rather than inheriting a server-level MyISAM default.
- **Reason:** MyISAM's 1000-byte key limit prevents valid `utf8mb4` indexes used by Laravel migrations.
- **State:** Verified by applying all 13 migrations to the approved synthetic WAMP MariaDB database at `127.0.0.1:3307/elitelocal`.

## D-019 — Generated catalog identifiers

- **Decision:** Generate category codes from category names: first three characters for a single word, or up to three word initials for multiword names. Generate new MBOQ item codes from the category prefix and a three-digit sequence. The catalog UI does not allow users to edit these generated identifiers; existing import paths may continue to provide explicit legacy item codes.
- **State:** Implemented in the local source; verified in the browser and with the full 126-test, 622-assertion suite. The additive sequence migration ran against the approved synthetic localhost MariaDB database.

## D-020 — MBOQ item CSV reconciliation

- **Decision:** A blank or omitted item code creates a new MBOQ item with a category-based sequence. A supplied item code must identify an existing item; then non-empty mapped fields are applied only for users with item-update permission. Changed proposed rates create pending reviewed-rate history when the user can edit rates; approved rates remain untouched, and identical pending proposals are not added again. Repeated source codes in one upload are skipped after the first valid row.
- **Reason:** Keep existing catalog data current while preserving authorization, generated item codes, rate approval and traceable proposal history.
- **State:** Implemented and checked locally with focused SQLite tests and an unsaved browser preview. No build or deployment was produced.

## D-021 — Data-transfer workbook formats and text encoding

- **Decision:** Normalize uploaded CSV content to UTF-8 before storing parsed values in Livewire public state. Recognize UTF-8, UTF-8 BOM, UTF-16 LE/BE BOM, and Windows-1252 fallback; reject content that cannot be safely represented as UTF-8.
- **Reason:** Livewire JSON serialization of legacy Windows-1252 CSV previews failed with `JsonException: Malformed UTF-8 characters` and produced a 500 before a useful validation result could be returned.
- **State:** Implemented locally. A focused WAMP PHP 8.3.37 runtime check confirmed Windows-1252 parsing and JSON serialization. Automated tests cover legacy CSV and XLS/XLSX; Node tests cover XLS/XLSX/XLSB browser conversion and formula rejection. PHPUnit could not bootstrap under the current WAMP CLI because PHP reports the existing Composer autoloader as unreadable.
- **Decision:** Enable CSV, XLS, XLSX, and XLSB. XLS and XLSX are parsed by pinned PhpSpreadsheet 5.x when passed to the service directly. The browser converts XLS, XLSX, and XLSB to UTF-8 CSV with pinned SheetJS 0.20.3 before Livewire upload; the backend still validates all mapped rows and enforces existing permissions and import rules. Formula cells are rejected. XLSB is browser-side only because PhpSpreadsheet has no XLSB reader.

## D-023 — Quotation numbers reserved by working drafts

- **Decision:** Reserve a unique quotation number when a new working draft is created; keep it through commit. A revision draft retains its source quotation family number. Deleting a draft or changing its number series does not reuse a reserved number.
- **Reason:** Drafts need stable, visible quotation identifiers for day-to-day tracking without changing revision-family semantics.
- **State:** Implemented in v1.3.1. The additive nullable family-link migration applied successfully to the approved synthetic local database; browser verification confirmed the number appears on an existing draft. Automated PHP tests remain blocked by the local WAMP `is_readable()` issue described in development progress.

## D-024 — Quotation category corrections update MBOQ

- **Decision:** When a user commits a quotation with a changed category for a linked MBOQ item, update the active master item's category through the audited catalog service. Require `mboq.items.update`; retain the quotation's historical item-code snapshot and store the selected category name/description in the quotation. For draft or returned quotations edited in place, apply the same synchronization on save. Approved quotation edits stage category IDs in the revision draft and apply them only when that draft is committed.
- **Reason:** The quotation editor's category selector was changing only the quotation payload, leaving the linked MBOQ item's category unchanged. Applying the catalog permission and service preserves authorization, item-code generation, and audit history.
- **State:** Implemented locally; PHP syntax checks and `git diff --check` passed. Automated tests and live data/browser verification were not run; no production data was modified.

## D-026 — PO recording eligibility follows quotation approval

- **Decision:** Allow recording a customer PO against an internally approved quotation revision, subject to the latest-approved-revision check and the configured approved-rate policy. Do not require the legacy commercial statuses `Submitted` or `Negotiating`, which the current quotation approval workflow does not set.
- **Reason:** The current quotation page exposes PO recording for approved quotations, while its service previously rejected those quotations because it relied on dormant status transitions.
- **State:** Implemented locally. Automated tests and live browser submission were not run; no production database or deployment was used.

## D-035 — Customer PO value and GST breakdown

- **Decision:** Store the customer-entered PO value and its GST calculation separately from the accepted quotation snapshot. Offer GST rates of 0%, 5%, 18%, 28%, and 40%, with 18% selected by default. With Included GST enabled, the entered amount is the total and GST is backed out of it; otherwise the entered amount is the subtotal and GST is added. Calculate to two decimal places with half-up rounding, and derive all readonly totals on the server.
- **Reason:** The customer-issued PO can declare a value and tax treatment different from the accepted quotation totals; both records must remain independently auditable.
- **State:** Implemented locally with a nullable additive migration for legacy records, a required PO entry form (available as a modal on the approved quotation page), server-side decimal-safe calculation, record display, and export fields. Migration application and browser submission remain unverified; no production database or deployment was used.

## D-036 — PO line reconciliation is review evidence

- **Decision:** Show accepted quotation line values beside customer PO unit, quantity, and rate on the PO record page before the existing approval workflow. Store reconciliation separately from the immutable accepted quotation snapshot. Editing is available only for draft and returned records; submitted and decided records are read-only. Display rate differences but do not gate submission or approval.
- **Reason:** The PO approval process needs a direct line-by-line comparison while preserving the approved quotation as the historical source of truth.
- **State:** Implemented locally with a nullable JSON column migration and permission-checked update action. Migration and browser workflow have not been exercised; no existing database or deployment was used.
- **Decisions still needed:** Whether missing PO line values or rate variances should block submission/approval, and what unit equivalence or conversion rules apply. Current behavior does not invent these policies.

## D-037 — Show linked PO summary on quotation workflow

- **Decision:** Once a customer PO is linked to a quotation revision, show its PO number, approval status, and entered PO value in the quotation workflow card. Only users authorized to view PO details and the quotation scope see the summary and record link.
- **Reason:** Users need to confirm the recorded PO and its approval state from the quotation workflow without searching the separate PO register.
- **State:** Implemented locally. Controller PHP lint and `git diff --check` passed. Blade view caching did not finish in this environment; no database connection, migration application, browser workflow, build, or deployment was used for this change.

## D-038 — Apply release migrations and clear caches through web startup

- **Decision:** On the first request after a new release version is installed, serialize an automatic Laravel migration and clear config, route, application, and optimization caches. Persist completion only after every operation succeeds; keep returning a generic temporary-unavailable response and retry on later requests after failure.
- **Reason:** Shared-hosting releases must not depend on terminal access for schema or cache maintenance.
- **State:** Implemented and packaged locally in v1.3.25. PHP syntax passed and the production autoload/archive audit passed; no database migration, browser verification, or deployment was performed.
- **Operational note:** Migrations run with the configured database and require that account to have the schema permissions needed by each pending migration. The first request after deployment can wait for migration completion.

## D-039 — PO record comparison and management layout

- **Decision:** Show the PO line total beside quoted rate and PO rate, move the rate variance under the quoted unit and quantity, set the item column to 20% by default, and place PO detail editing beside a stacked amendment form and history on desktop. Set control-sized minimum widths so resized columns do not allow their contents to overlap.
- **Reason:** The supplied PO record UI organizes variance and total information with each item and keeps related amendment controls together.
- **State:** Implemented locally and visually reviewed in the authenticated local browser. The item column measured 194 px of 968 px (20.04%); select, input, total and result contents stayed within their cells. The comparison table remains resizable, and the final resize handle is kept inside the table boundary to avoid a stray 4 px desktop scrollbar.
- **Rules:** Line totals are products of entered PO quantity and rate, each rounded half-up to two decimals. Approval submission requires every line to have a unit, quantity and rate, and the summed line amounts to match the customer PO value exactly. The server enforces this check under the locked transition transaction; the UI prevents submission while values do not match or have unsaved changes.

## D-040 — Match PO lines to the customer PO value before approval

- **Decision:** Add a summed PO line amount to the reconciliation table, place the customer value and match status in a full-width summary below the table, and require the sum to equal the entered customer PO value before a draft or returned PO can be submitted for approval.
- **Reason:** Reviewers need the customer PO line entries and total to reconcile to the recorded commercial amount before the approval workflow begins.
- **State:** Implemented locally. UI and server checks use two-decimal, half-up line rounding. Browser review confirmed the customer PO value/match status is below the table. The saved line total matched 13,676.00 and submission was enabled; no submission was made. The server rejection path was inspected in code but not exercised by submitting an unmatched PO.
- **Rules:** Each line must have a unit, quantity and rate. The compare target is the entered `po_value`; customer GST handling continues to use the stored PO value fields. The locked server transition is authoritative even if a request bypasses the disabled UI button.

## D-041 — Keep personal utility links separate from managed tools

- **Decision:** Let each active signed-in user add, edit, hide, and remove personal utility links from the workspace launcher. Store each personal catalog under a user-specific settings key. Keep administrator-managed links read-only to ordinary users; only the existing administration permission can change that catalog.
- **Reason:** Users need to personalize their launcher without changing or hiding approved shared destinations.
- **State:** Implemented locally with owner-scoped service methods, audit events, and launcher controls. No migration is required. PHP lint, frontend build, and the browser add/remove flow passed; no production data or deployment was involved.

## D-042 — Simplify personal utility tool setup

- **Decision:** Assign the next display position automatically when a user adds a tool. Use a searchable in-app Material Symbols picker and link to the full Google icon catalog. Default new personal tools to visible; expose the personal visibility toggle only when editing an existing personal tool.
- **Reason:** Reduce form clutter and make icon selection discoverable while keeping visibility changes tied to editing a saved personal link.
- **State:** Implemented locally. PHP lint and frontend build passed. Browser review confirmed the add form has no display-order or visibility toggle, the searchable icon picker selects an icon, and edit mode exposes the personal visibility toggle. Added and documented shared design-system tokens for layered modal backdrops. A temporary sample link was added and removed; no production data or deployment was used.

## D-043 — Invoices module identity

- **Decision:** The Invoice & RA Billing capability ships as module key `invoices` / label "Invoices", permission prefix `invoices.*`, and route prefix `/invoices`. It is registered in `ModuleConfigurationService::MODULES` so the existing on/off toggle and the global `EnsureApplicationModuleEnabled` middleware gate `/invoices/*` automatically.
- **Reason:** Owner selection; matches the established module/permission/route naming of the Purchase Orders module.
- **State:** Implemented locally (Phase 1). Module entry, permission catalog keys, idempotent registration migration, and nav entry added. Full automated suite (166 tests) green on in-memory SQLite. No production database or deployment.

## D-044 — Project is modelled by Client + approved PO, with no separate Project entity

- **Decision:** An RA bill is raised against a `Client` and an approved `PurchaseOrder`; there is no `Project` table. `project_name` and `location` are snapshotted onto each RA bill from the PO's accepted quotation revision (via the PO's frozen `commercial_snapshot`).
- **Reason:** Owner decision; avoids inventing a project master the business does not maintain, while preserving the descriptive fields reporting needs.
- **State:** Implemented locally. `ra_bills.project_name` / `location` captured at draft time from the PO snapshot. No PO/quotation/project tables were created or written by billing.

## D-045 — Billable source is the PO's accepted quotation lines + frozen commercial snapshot; billing only from an approved PO

- **Decision:** RA-bill line items are seeded from the PO's `commercial_snapshot['lines']` (the accepted revision's `quotation_lines`), each captured as an immutable per-item `source_snapshot` `{item_code, title, description, unit, approved_qty, rate, amount, source_revision}`. A draft can be created **only** when `purchase_orders.status === 'approved'`. Billing is read-only to PO/quotation/BOQ/client data.
- **Reason:** Owner decision; the approved PO is the commercial source of truth, and freezing the snapshot keeps approved quantities/rates/amounts stable regardless of later quotation edits.
- **State:** Implemented and tested locally. Tests assert: draft rejected unless the PO is approved; the snapshot captures `approved_qty`/`rate`/`amount` immutably with traceability to the live `quotation_line_id`.

## D-046 — Phase-1 scope: foundation + RA-bill schema only; later-phase rules not invented

- **Decision:** Phase 1 delivers module/RBAC/UBAC registration and the RA-bill financial schema (header, items, numbering, status history, attachments), plus draft create / this-bill-quantity edit / submit. Measurement capture, cumulative/PO-cap math, tax/GST/TDS, retention/advance, certification, tax invoices, receipts, and the full review/approve workflow are **deferred** to later phases. Their permission keys are registered now (so access control is complete) but their tables and rules are not built, and no commercial formula is invented.
- **Reason:** AGENTS.md forbids inventing material commercial policy; registering keys early keeps authorization coherent without pre-committing unresolved rules.
- **State:** Implemented locally. `invoices.review/approve/self_approve/certify/invoice_issue/receipt_entry/manage_settings` are registered but excluded from the super-admin auto-grant (admins assign them). RA-bill totals currently sum `this_bill_amount`; tax remains null pending the tax-phase policy.

## D-047 — Quotation line items are edited in place only while submitted

- **Decision:** "Edit items" on a saved quotation is available only while its status is `submitted`, to users who may already edit the revision. "Update line items" saves to that same quotation and keeps it submitted; it no longer prepares a revision. Returned quotations use "Correct and resubmit"; approved quotations use "Create revision".
- **Reason:** Owner request. The status rule is enforced server-side on every editor action, and each save is audited.
- **State:** Implemented and tested locally.

## D-048 — RA billing follows the owner's reference measurement-to-invoice workflow

- **Decision:** RA bills are prepared from site measurements, replacing typed "this bill" quantities. Per item and bill: `claim = min(max(0, measured to date), PO quantity + amendments effective by that bill) − already claimed`, rounded half-up to 2 decimals; `amount = round2(claim × rate)`. Quantity above the limit is shown as awaiting amendment. A correction may produce a negative claim. Metric measurements convert at SFT ×10.76 and RFT ×3.28. NT items start at zero approved quantity. Outputs are Invoice, Abstract, MS, NT MS and Variation st, built once by `RaBillWorkbook` for screen, Excel and PDF. Supersedes the measurement, PO-cap and GST deferrals in D-046.
- **Reason:** The owner asked for the same workflow, sections and system as their reference site.
- **Choices made for this application (owner to confirm):**
  - GST uses the PO's own percentage split equally into CGST and SGST; POs without a percentage use the reference's 18%. Each bill can instead use IGST at the full percentage (D-049).
  - Submitted bills are frozen and must be submitted in RA order; only draft bills recalculate.
  - Quantity amendments are billing records and do not modify the PO. Recording one needs `purchase_orders.amend`.
  - Units the reference does not define (KG, Point, Set, Trip and similar) are measured by count. CFT uses ×35.31.
  - The "PO Pg No." column is blank because the application does not record PO page numbers.
- **Still undecided, not implemented:** TDS, retention, advances, certification, and the review/approval steps after submission.
- **State:** Implemented and tested locally.

## D-049 — GST type is chosen per RA bill

- **Decision:** Each draft RA bill is either CGST + SGST (default) or IGST. IGST is the full PO percentage, rounded once; CGST and SGST are each rounded on half of it. A new bill copies the latest bill's choice. See D-051 for how the default is chosen.
- **Reason:** Owner request, for inter-state supply. Holding it per bill keeps submitted bills unchanged.
- **State:** Implemented and tested locally. Migration `2026_12_30_000004`.

## D-050 — Submitted RA bills keep their printed particulars

- **Decision:** Submission copies the project, party, GSTIN, contact, bank, PO number/date, GST percentage and company name to `ra_bills.submitted_particulars`. Screen, Excel and PDF use that copy for submitted bills; drafts use the current details.
- **Reason:** Owner request. These details are shared by all bills of a PO, so later edits would otherwise change submitted invoices.
- **State:** Implemented and tested locally. Migration `2026_12_30_000005`.

## D-051 — GST type follows the client and supplier GSTINs

- **Decision:** The first two digits of both GSTINs are compared: same state gives CGST + SGST, different states give IGST. It is applied to the first bill of a PO, as GSTINs are entered in the bill details, and to the PO's other drafts when the state relation changes. If either GSTIN is missing or incomplete the current type is kept. Users can override a draft; submitted bills never change. The invoice prints only the applicable GST columns and lines, with their amounts; this differs from the reference, which always lists all three.
- **Reason:** Owner request.
- **Owner to confirm:** For work on immovable property, place of supply can be the site's state rather than the client's registration state. The override covers those bills; the application does not record a site state.
- **State:** Implemented and tested locally.

## D-052 — Approving authority may edit submitted PO lines

- **Decision:** While a PO is submitted, a user who may approve it (`approve_po`, plus `self_approve_po` for a PO they recorded or submitted) can edit line unit, quantity and rate. The save is rejected unless every line is complete and the total equals the customer PO value exactly. The PO value itself, approved POs and rejected POs stay locked. Edits are audited as `purchase_order.line_reconciliation_edited_by_approver`.
- **Reason:** Owner request.
- **State:** Implemented and tested locally.

## D-053 — One RA draft per submitted form

- **Decision:** Each "Draft RA bill" form carries a one-time token, remembered per user and PO for one day. Repeating the same submission opens the bill it already created. A newly loaded form can still draft another bill for the same PO.
- **Reason:** A double-click created two bills and used two numbers.
- **Owner to confirm:** Whether a PO may have several open draft RA bills. This change does not restrict that.
- **State:** Implemented and tested locally. No migration.

## D-054 — RA bills use the PO line entries

- **Decision:** RA billing items take their unit, quantity limit and rate from the line items entered on the purchase order, not from the accepted quotation. If any PO line entry is missing (POs approved before line entry existed), the whole PO uses the quotation's figures. NT items are unaffected.
- **GST:** When the PO is marked "Included GST", its GST is taken out of each rate (four decimals, half-up), because the RA bill adds GST itself. Owner to confirm.
- **Existing bills:** Migration `2026_12_31_000001` aligns POs whose RA bills are all still drafts and records the old figures in the audit log. A PO with a submitted bill is not changed.
- **Reason:** Owner request, after a draft RA bill showed the quotation's rate instead of the PO's.
- **State:** Implemented and tested locally.

## D-055 — Blog posts are managed on the website through its API

- **Decision:** The Blog menu lists, creates, edits, publishes and trashes posts on `elitespaceinteriors.com` through its `esi/v1` API. The API never returns post text, so live text is read from WordPress's public address and the text last saved from here is kept in `website_blog_texts` to reopen drafts. Text that cannot be loaded is never overwritten unless the user writes a replacement. The API key is an encrypted setting. The address is fixed in configuration (`WEBSITE_BLOG_API_URL`), so changing settings cannot send the key elsewhere, and redirects are not followed.
- **Safeguards:** Publishing, trashing and unpublishing ask first. Failed writes are never retried automatically. Updates send only changed fields and stop if the post changed on the website meanwhile. Posts containing scripts are refused. Permanent deletion is not offered.
- **Permissions:** `blog.view`, `blog.write`, `blog.publish`, `blog.delete`. Super Administrator receives all four; other roles receive none until granted.
- **Reason:** Owner request.
- **State:** Implemented and tested against a simulated website. Reading live posts with the owner's key was checked on 2026-12-31. Creating, updating and trashing were checked the same day with one test draft (post 74, now in Trash); publishing, scheduling and image upload were not. The website's cache stored private API answers and returned a draft without a key, so every read now uses a random address. The website still needs to stop caching `/wp-json/esi/`. Migrations `2026_12_31_000002` and `2026_12_31_000003`.

## D-056 — Mobile apps for RA Bills & Invoices

- **Decision:** Build a native Android app (Kotlin and Jetpack Compose) and an installable iPhone web app for the RA Bills & Invoices module only. Both use the server's existing billing services for every calculation, limit and permission.
- **Reason:** Direct owner request: a proper Android app, not a PWA; a PWA is allowed for iOS. This is not general approval of Phase 2.
- **Owner confirmed (2026-12-31):** Install the Android tools; test on a real phone by USB; offline work for measurements only; Android sign-in through the website, kept for 30 days without use and 90 days at most; name "Elite RA Bills", ID `com.elitespaceinteriors.rabills`; Android 8.0 or newer; share the APK file first.
- **Consequences:** No Composer or npm package was added. Measurement lines have a unique ID and a revision, so a repeated send cannot duplicate a line and a line changed by someone else is never silently overwritten. Administrator and local demo sign-in now return to the page that asked for sign-in.
- **Owner update (2026-12-31):** Both apps show only "Continue with Microsoft", which goes straight to Microsoft. Administrator sign-in is removed from the apps, not from the website. Release builds connect to `https://hub.elitespaceinteriors.com`.
- **Still needed:** This version on the live website, and who keeps the signing key.
- **State:** Built, not deployed. Test status is in `docs/mobile/README.md`.

## D-057 — Elite Marketing for WhatsApp and email campaigns

- **Decision:** Add a module, off by default, for contact lists, WhatsApp and Outlook campaigns, opt-outs, results, logs and settings. Owner approved all phases of the blueprint on 2027-01-02. This is not general approval of Phase 2.
- **Sending:** One cron line runs `schedule:run` every minute. The recipient table is the queue, and one campaign runs per channel at a time. "Sent" means the service accepted the message, not that it arrived. If no clear answer comes back, the message is marked "Needs review" and never sent again automatically. Retry sends only definite failures, once, as a new campaign. Refused credentials or five problems in a row pause the campaign.
- **Consent:** Every list records how people agreed. Opt-outs are checked when a campaign starts and again before each message. Every email gets an unsubscribe link; in WhatsApp the writer inserts it.
- **Security:** Keys are encrypted settings and are left out of logs. The WhatsApp address is fixed by `WHATSAPP_API_URL`, so changing settings cannot send the keys elsewhere. Email HTML is cleaned against an allowlist using the already installed `masterminds/html5`, because adding a Composer package would break the release script. WhatsApp files have unguessable public links that stop working 7 days after the campaign ends.
- **Limits:** Email files total 2.5 MB because Microsoft limits the whole request to about 4 MB after encoding.
- **Scheduler fault found:** Since 2026-12-04 `schedule:run` failed because the backup event was named after `withoutOverlapping`. Scheduled backups could not run. Fixed here.
- **WhatsApp service (2027-01-02):** The owner chose WebGlit (`api.webglit.com`). Its address is the default, and a bare site address gets `/api/create-message` added, because a live POST to the home page failed.
- **Owner to decide:** the ban risk (unofficial services can get a number blocked), consent for existing contacts, how long logs are kept, and the release version.
- **State:** Built and tested against simulated services. No real WhatsApp message, email or Microsoft request has been sent. Not deployed. Migration `2027_01_02_000001`.
