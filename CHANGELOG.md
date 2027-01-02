# Changelog

## v1.6.1 — 2027-01-02

- Fixed WhatsApp sending failing with "The POST method is not supported for route /". The WebGlit address is now built in, and a site address without its path is completed.

## v1.6.0 — 2027-01-02

- Added Elite Marketing, switched off until enabled in Modules: contact lists with CSV and Excel import, WhatsApp and Outlook email campaigns with merge tags and previews, opt-outs, results, logs and settings. It needs a cron job and sending accounts; see `docs/DEPLOYMENT.md`.
- Fixed the scheduler, which stopped with an error before running anything. Automatic backups could not run since 4 December 2026 and will start once the cron job runs.
- Adding a catalog item to a quotation now shows quantity and rate with two decimals, and saves without retyping them.
- Removed the Actions column from the MBOQ items table. Add items with the tick boxes or from the item page.
- Includes one database migration after v1.5.0, applied automatically on the first request after upgrading.

## v1.5.0 — 2026-12-31

- Added Elite RA Bills for phones: a native Android app and an installable iPhone web app at `/invoices/app`, to draft bills, enter measurements (also without a signal), view and share the prepared bill, and submit.
- Both apps sign in with Microsoft only.
- Administrator sign-in on the website now returns to the page that asked for sign-in.
- Added a Blog menu to list, write, publish and trash posts on elitespaceinteriors.com. It needs the blog API key in Administration settings, under Website blog.
- Includes four database migrations, applied automatically on the first request after upgrading.

## v1.4.0 — 2026-12-31

- Added RA Bills & Invoices: draft RA bills from approved purchase orders, enter site measurements, and download the bill as PDF or Excel.
- GST on RA bills follows the client's GSTIN (CGST and SGST, or IGST). Submitted bills keep their GST details.
- RA bills use the unit, quantity and rate entered on the purchase order, with GST removed from GST-inclusive rates.
- Purchase order approvers can edit line items while approving; the line total must match the customer PO value. Edit PO now matches Record PO.
- Purchase order lists show the total including GST.
- Quotation totals update while line items are edited, and line items can be edited in place on submitted quotations only.
- Gave all list tables one shared style with status badges, better column widths and tidier page controls.
- Rebuilt the sidebar: fixed logo and search, remembered menu groups and clearer highlighting.
- Release packages no longer include temporary sample files.
- Includes six database migrations, applied automatically on the first request after upgrading.

## v1.3.30 — 2026-12-29

- Fixed the Material Symbols picker so its icon grid scrolls within the dialog while the title and search field stay visible.

## v1.3.29 — 2026-12-29

- Removed the personal tool display-order field; new links follow the user's existing order.
- Added a searchable Material Symbols picker and a link to browse the full icon catalog.
- Show the personal visibility toggle when editing a saved tool; new tools are visible by default.
- Added shared design tokens for the utility manager's layered dialog backdrops.

## v1.3.28 — 2026-12-29

- Added private utility links per signed-in user with add, edit, hide, and remove controls.
- Kept administrator-managed utility links view-only in the launcher and separated from personal tools.
- Added per-user settings persistence and audit events without requiring a database migration.

## v1.3.27 — 2026-12-29

- Fixed the utility tools form reset after save and remove so Livewire actions do not call a dependency-injected action method directly.

## v1.3.26 — 2026-12-29

- Added Administration > Utility tools management for creating, updating, ordering, enabling or hiding, and removing launcher links.
- Renamed the workspace launcher to Utility tools and loaded enabled entries from the managed catalog.
- Kept the existing SiteSnap IOS and SiteSnap APK destinations as the initial catalog defaults.

## v1.3.25 — 2026-12-18

- Added a locked, once-per-release web bootstrap that clears stale config cache, applies pending migrations, then clears config, route, app, and optimization caches on the first request after an upload; failures are logged and retried on later requests.
- Required the upgrade runner and the purchase-order line-reconciliation migration in the production package audit.
- Built and audited `build/elite-v1.3.25.zip` (8,993 entries) with production autoload verification. No deployment performed.

## v1.3.24 — 2026-12-18

- Fixed the purchase-order date picker adding a duplicate date field: the editable DD/MM/YYYY input stays visible and the native calendar input is moved offscreen while still updating the formatted date.
- Verified one visible date field and the native calendar popup locally; view compilation and package audit passed. No deployment performed.

## v1.3.23 — 2026-12-18

- Changed purchase-order create, edit, and amendment dates to an explicit DD/MM/YYYY format normalized to ISO before saving, defaulting to the current Asia/Kolkata date with a calendar control and field-level validation highlights.
- Preloaded the launcher hover animation and versioned its URL to avoid stale production caches.
- Built and audited `build/elite-v1.3.23.zip` (8,988 entries) with production autoload verification. No deployment performed.

## v1.3.22 — 2026-12-18

- Added a per-site `.user.ini` raising individual uploads to 16 MB and POST bodies to 32 MB so large customer PO attachments are not rejected before Laravel validates them.
- Built and audited `build/elite-v1.3.22.zip` (8,988 entries; SHA-256 `CA351552819B879402D85E8C4CAEE335631A359239A3E80B3C2DC7BED6DF0E0D`) with production autoload verification. The active web SAPI must honor the included `.user.ini` after its user-INI cache refreshes. No deployment performed.

## v1.3.21 — 2026-12-17

- Added inline editing for quotation category descriptions and retained the edits in quotation snapshots.
- Replaced custom-column delete icons with a right-click menu for inline renaming and confirmed deletion.
- Removed deleted custom-column values and associated draft images safely.
- Verified the production package and optimized Composer autoload maps locally; no deployment performed.

## v1.3.20 — 2026-12-12

- Sanitized Livewire's final response payload to replace malformed UTF-8 before JSON encoding.
- Extended the response sanitizer to cover serializable, JSONable, HTMLable, stringable, arrayable, traversable, and plain objects that may be nested in Livewire effects.
- Fixed draft PDF downloads from the quotation editor by returning the PDF as a streamed response that Livewire can package as a browser download.
- Retained the production Composer class maps for application classes missing from the locked dependency snapshot, so host-side `composer dump-autoload` is not required for these classes.
- The production archive is assembled and verified locally; no deployment performed.

## v1.3.19 — 2026-12-12

- Sanitized Livewire's final response payload to replace malformed UTF-8 before JSON encoding.
- Completed the production Composer class maps for every application class missing from the locked dependency snapshot, including profile-photo, spreadsheet export, and UTF-8 sanitizer classes. Host-side `composer dump-autoload` is not required for these classes.
- Package verification and response-sanitizer checks recorded for this release; no deployment performed.

## v1.3.18 — 2026-12-12

- Read the displayed and backup release version from `VERSION.txt`, including when Laravel has an older cached configuration.
- Kept the release ZIP self-contained with optimized class-map entries for the draft PDF and quotation export services; expanded package checks cover those services and quotation routes. Composer commands are not required on the hosting server.
- Production package verification recorded for this release; no deployment performed.

## v1.3.17 — 2026-12-12

- Fixed draft quotation PDF export failing with `Undefined variable $index` when custom image values are present.
- Verified PHP syntax, Blade compilation, and the production package's optimized Composer autoload map. No deployment performed.

## v1.3.16 — 2026-12-12

- Rebuilt the production package from the current source and regenerated production frontend assets.
- Reverified the optimized Composer autoload files in the packaged archive. No deployment performed.

## v1.3.15 — 2026-12-12

- Linked quotation image custom fields to their permission-checked image URLs in PDF, Word, and Excel exports.
- Sized export columns dynamically, reserving at least 40% of the bill-of-quantities table for Item / Specification.
- Kept category headings with the first item when page breaks occur in PDF and Word exports.
- Production package and export layout verification recorded in this release; no deployment performed.

## v1.3.14 — 2026-12-11

- Fixed quotation category corrections so committing a quotation updates the linked MBOQ item's active category through the audited catalog service, subject to `mboq.items.update` permission.
- Saved quotation category edits now update draft/returned quotations in place; approved quotation edits retain category IDs in the revision draft until commit.
- Prevented delayed autosaves from raising a server error after the draft has already been committed; the editor opens the committed quotation instead.
- Included the migration that adds user profile phone number and photo columns.
- Production package `build/elite-v1.3.14.zip` passed the archive audit (8,959 entries) and Composer autoload check. No deployment performed.

## v1.3.13 — 2026-12-11

- Updated quotation line editing to follow the supplied grouped-card layout, with category descriptions below their names, item counts and subtotals, aligned two-decimal INR amounts, and compact line actions.
- Added server-side category, billing-unit, and rate-state filters to the quotation catalog picker, alongside search and a clear-filters action.
- Created `build/elite-v1.3.13.zip` with production-only dependencies; package autoload and archive checks passed (8,959 entries). No deployment performed.

## v1.3.12 — 2026-12-11

- Fixed the production optimized Composer autoload map so the `App\\Livewire\\UserProfile` route action resolves after deployment.
- Extended the package audit to require the profile component and verify it loads from the assembled production archive.

## v1.3.11 — 2026-12-11

- Reworked approved quotation PDF, Word, and Excel downloads to follow the supplied quotation document layout, with branded headers, client and preparer/reviewer details, category grouping, category subtotals/descriptions, two-decimal amounts, totals, terms, and existing custom-column data.
- Excel output now uses formatted numeric cells for quantity and money values, while user-entered text is written as literal text.
- Added optional company phone, email, and website settings used by quotation export headers.
- Fixed export-time subtotal formatting for Brick Math decimal values and corrected the XLSX exporter service namespace so prior quotations can be downloaded in the current formats.

## v1.3.10 — 2026-12-11

- Keep quotation tax, quantity and selling-rate values at two decimals in server state before save and across Livewire refreshes.
- Reapply the shared decimal formatter after Livewire updates so dynamic form fields stay consistent after actions.

## v1.3.9 — 2026-12-11

- Added a shared decimal input handler across the application: decimal fields format to two places and discard fractional digits beyond the second as users type.
- Existing saved decimal values with additional precision are displayed rounded to two places; server-side validation continues to reject values with more than two decimal places.

## v1.3.8 — 2026-12-11

- Quotation tax, quantity, and selling-rate inputs now display stored values at two decimal places and trim additional typed decimal digits in both draft and saved quotation editors.
- Only approved quotations can create a newly numbered revision. Returned quotations are corrected and resubmitted using their current revision number.
- Added a forward migration that permits correction drafts to link to the same quotation revision.
- Added the current revision-numbering and two-decimal quotation input behavior to the production package.

## v1.3.7 — 2026-12-09

- Fixed the production Composer class maps to include `App\\Support\\TablePagination`, which is used by paginated quotation and workspace screens.
- Extended the release archive checks and production autoload verification to require this helper, preventing another package from shipping without it.
- Created `build/elite-v1.3.7.zip` (8,951 entries; SHA-256 `FBDCF970F2BFEDFB250F5B09E2F6FC6C61F1659655A9FB7195449860D6BBF549`) after package-level Composer autoload verification; deployment was not performed.

## v1.3.6 — 2026-12-09

- Reduced the saved quotation Add catalog items modal to 76vh and made the results area scroll independently so the title, search, and pagination remain accessible.
- Set the revision catalog Item / specification column to 40% by default while retaining each user's saved column widths.
- Production package created locally at `build/elite-v1.3.6.zip`; no deployment performed.

## v1.3.5 — 2026-12-09

- Added permission-controlled Categories & units access and data import/export access; removed Categories & units from the sidebar while retaining the catalog shortcut.
- Reduced quotation editor autosave interruption, added category and billing-unit selectors for lines, and create pending MBOQ records for custom lines when quotations are committed. Item rates remain pending until quotation approval.
- Added quotation duplication for saved revisions and working drafts, draggable/renamable custom columns, direct image upload previews and removal, expanded item specifications, and a reviewable rate update modal.
- Limited default quantity, rate, tax, and quotation document display precision to two decimals without rewriting existing approved rate-history records.
- Fixed collapsed sidebar logo/toggle spacing.
- Production package created locally at `build/elite-v1.3.5.zip`; no deployment performed.

## v1.3.4 — 2026-12-08

- Standardized application text buttons and button-style links with the shared `ui-button` class and 13px label token; icon-only controls retain symbol sizing.
- Improved quotation permissions management with editable View/Edit access, icon removal, and creator/current-user exclusion in the picker and server validation.
- Repaired Blade templates affected by the class insertion so quotation creation and other Livewire screens render correctly.
- Production package prepared locally; deployment was not performed.

## v1.3.3 — 2026-12-08

- Working draft lists and the Prepare Quotation default now show the logged-in user's drafts; users with `quotations.edit_all` can explicitly select the all-owners filter.
- Saved quotations are scoped to their family creator by default. `quotations.view_all` grants register-wide visibility; explicit quotation-family shares also grant access to the shared family.
- Added audited View/Edit member access at quotation-family level. Only the family creator or a user with `quotations.members.manage` can grant or revoke access; view-only members are blocked from quotation mutation and edit members can prepare revisions.
- Added Download Draft PDF with a translucent diagonal DRAFT watermark repeated on every page.
- Added the `quotations.members.manage` permission and an additive quotation-family access migration.
- Renamed the quotation sharing control to **Permissions**, added per-member View/Edit access editing, and replaced the remove text action with an accessible icon.
- Excluded the quotation creator and current user from the member picker and rejected self/creator grants on the server.
- Standardized text button labels to a shared 13px token and applied the `ui-button` class to native buttons and link-style actions.
- Prepared the production package at `build/elite-v1.3.3.zip`; no deployment performed.

## v1.3.2 — 2026-12-08

- Pinned the MBOQ catalog's Add to quotation column so it remains visible while horizontally scrolling.
- Set the desktop catalog table's default Select column to 5% and Item / specification column to 40%; remaining columns share the available width.
- Production ZIP generated and audited; deployment was not performed.

## v1.3.1 — 2026-12-08

- New working quotation drafts reserve a quotation number immediately and display it in the editor and drafts register; revisions retain their parent quotation number.
- Draft register adds filters for owner, client selection, and recent save date, plus a select-all-current-page control for permission-authorized bulk deletion.
- Targeted desktop tables fit the page width by default; their horizontal overflow appears when users resize columns. Smaller screens retain contained horizontal scrolling where needed.
- Created and audited `build/elite-v1.3.1.zip`; deployment was not performed.

## v1.3.0 — 2026-12-07

- `/quotations/create` resumes the user's last accessible working draft; **Create new** saves the current draft before opening a fresh one.
- Working drafts show their quotation/revision number, use a full-row resume link, and support permission-controlled single and bulk deletion with icon actions.
- Saved quotations use full-row links. Download actions and download endpoints are restricted to approved quotations.
- Added `quotations.approve_own` and `quotations.drafts.delete` permissions. Self approval is enabled by the existing global setting or by the explicit self-approval grant.
- Catalog rates and item approval now update atomically when a quotation is approved, with linked rate history; committing/saving a quotation no longer approves MBOQ rates.
- Added inline quotation-item editing that prepares a new revision draft, preserving the previously committed revision.
- Quotation lines are grouped by category, can be reordered with a drag handle, and use icon-only copy/remove controls.
- Added category descriptions and snapshots. PDF, DOC and XLSX exports group line items by category, show the category description, hide item codes and place item descriptions below titles.
- Moved feedback toasts to bottom-center and changed their duration to 3 seconds.
- Production package: `build/elite-v1.3.0.zip`. No deployment performed.

## v1.2.9-d — 2026-12-07

- Fixed the Elite Space Interiors sidebar logo on root-level hosting deployments. The root Apache rewrite now serves public images from Laravel's `public/images` directory, alongside the existing built assets and metadata.
- **Verification:** The stage page rendered the logo element but reported a zero natural image width for `/images/elite-space-interiors-logo.jpeg`. The root rewrite omitted the `images/` path. Local rewrite/source and package audits passed; stage was not modified.
- Installable package: `build/elite-v1.2.9-d.zip`. No deployment was performed.

## v1.2.9-c — 2026-12-07

- Added bulk selection on the MBOQ catalog and a permission-checked **Add to quotation** action for selected items. Users choose an accessible working draft; each item is added with quantity 1 and its approved rate or historical fallback.
- Fixed quotation draft autosave when a user clears an optional line rate. Blank Livewire values are normalized before validation and decimal comparisons; committed quotation lines still require rates.
- **Verification:** PHP syntax lint, Blade compilation, local browser toolbar check and production package audit passed. The bulk submit and automated test suite were not run. No production or staging data was changed.
- Installable package: `build/elite-v1.2.9-c.zip`. No deployment was performed.

## v1.2.9-b — 2026-12-07

- Fixed import preview failures on legacy CSV files by normalizing Windows-1252 and BOM-marked UTF-16 content to UTF-8 before Livewire JSON serialization.
- Added CSV, XLS, XLSX, and XLSB imports. Excel files are converted in the browser to UTF-8 CSV and still use the existing server-side mapping, dry-run validation, authorization, duplicate handling, and import rules.
- Enforced worksheet limits of 5,000 rows and 80 columns and rejected formula cells before import.
- **Verification:** XLS/XLSX/XLSB conversion, formula rejection, CSV encoding normalization and a browser XLSB dry run were verified locally. PHPUnit bootstrap remains blocked by the WAMP CLI `is_readable()` behavior; no production or stage data was changed.
- Installable package: `build/elite-v1.2.9-b.zip`. No deployment was performed.

## v1.2.9-a — 2026-12-07

- Optimized MBOQ CSV dry-run validation to bulk-resolve active category and billing-unit references in bounded chunks instead of querying once per row.
- **Verification:** A synthetic CSV at the 5,000-row limit passes with one lookup per repeated reference type. The focused Data Transfer Wizard suite passes 10 tests / 77 assertions. Installable package: `build/elite-v1.2.9-a.zip`. No deployment was performed.

## v1.2.9 — 2026-12-07

- Fixed recursive toast observation that could continuously create new notifications after success or info feedback, freezing the browser after an MBOQ item save.
- Excluded generated toast UI from message collection while continuing to observe application feedback messages.
- Replaced the legacy identifier in the MBOQ detail view with the generated item code. The edit form now shows a read-only code preview that updates when the category changes; legacy identifiers remain stored but are not editable in this form.
- MBOQ CSV imports accept blank item codes for new items and assign the category sequence automatically. A supplied code must match an existing item to update; non-empty mapped catalog fields update only with item-update permission. Repeated rows in a file are skipped, and proposed rate changes are recorded as pending history without changing approved rates.
- **Verification:** Saved an MBOQ item in the local Edge browser, confirmed the success message and responsive page, then restored and verified the original title. Built Vite assets successfully; no production database or deployment was used.
- **v1.2.9 follow-up verification:** Local browser confirmed the item code on details and a read-only edit preview that changes from `PS-001` to `CW-001` when the category changes (unsaved). Focused catalog, import and wizard tests pass: 34 tests / 216 assertions; coverage includes generated-code adds with and without the item-code column, matching-code updates, unmatched codes, rate history, permissions and dry runs. Two sample-download tests remain blocked because WAMP PHP reports workspace files unreadable; no build was generated.
- Optimized MBOQ dry-run validation to resolve active categories and billing units in chunked bulk queries instead of issuing database existence checks for every row. A synthetic maximum-size (5,000-row) CSV now validates with one query per reference type when values repeat; the wizard test suite passes 10 tests / 77 assertions.

## v1.2.8 — 2026-12-05

- Reduced repeated `system_settings` schema and row queries during request-time SMTP and cache configuration by sharing request-scoped settings reads.
- Changed the catalog-reference category editor to defer the name update until save, avoiding a full Livewire page refresh for every keystroke.
- Preserve the configured local cache store when Redis is skipped or unavailable, instead of silently sending cache traffic to MySQL.
- Clarified Hostinger database routing in the installer and deployment guide: applications and databases on the same Hostinger account should use `127.0.0.1:3306`; `srvNNNN.hstgr.io` is for connections from outside the hosting account.
- Added regression coverage for settings-query reuse, cache fallback, and the Hostinger installation guidance.
- **Verification:** 70 focused tests passed (299 assertions) on WAMP PHP 8.3.37 with isolated in-memory SQLite. Additional synthetic Livewire stress checks measured MBOQ detail render at 48 ms and edit/save at 23 ms on localhost; mutations were rolled back. No staging/production database was queried or changed, and no deployment was performed.

## v1.2.7 — 2026-12-05

- Applied the Elite Burgundy design guide across the shared workspace shell and existing Blade/Livewire page components, including navigation, tables, controls, cards, alerts, toasts, dialogs, login, installer and the Data Management wizard.
- Follow-up UI pass removed the sidebar's `PRIVATE WORKSPACE` footer, removed the Historical column from the MBOQ listing, and removed duplicate role/user notice boxes while retaining toast feedback.
- Added per-user effective-permission switches with an explicit confirmation and required audit reason; server-side authorization, active-account checks, and protected Super Administrator recovery permissions remain enforced.
- Added administration module controls for enabling/disabling modules, configuring built-in form fields, and defining supported custom fields. MBOQ add forms accept an optional proposed rate through the existing pending-review workflow; the MBOQ import wizard exposes that column only to rate editors.
- Updated quotation preparation with client typeahead and automatic creation for authorized users, removed the redundant inclusions/exclusions inputs, renamed Internal remarks, and replaced the catalog source column with an Add action.
- Moved Rate review from the sidebar into the MBOQ catalog actions and made its location consistent with Categories & units and Add item.
- Fixed compact sidebar width/collapse alignment and made its open/close icon and accessible label reflect the current state. Restored high-contrast white text on burgundy Tailwind primary links, including the Saved quotations action.
- Added Manrope, DM Sans, JetBrains Mono and Material Symbols font assets and a global legacy-class compatibility layer; preserved existing routes, permissions, real-data behavior and supported CSV workflows.
- Updated the UI specification and design-system contract to the burgundy palette. Guide-only sample metrics/actions were not introduced.
- **Verification:** WAMP PHP 8.3.37 isolated suite passes (111 tests, 549 assertions); Vite production build succeeds. Local catalog, role and user permission screens visually verified; permission writes covered for allow/deny, required audit reason and protected recovery permissions.
- Prepared the v1.2.7 installable ZIP after local verification. No deployment performed.
- Follow-up local annotation verification covered Modules, MBOQ add/import, and quotation editor screens. A card display omission for the permission-scoped `proposed_rate` import field was fixed. No new build was generated for this follow-up.
- Consolidated the Items, quotation, purchase-order and Resources links under **MBOQ and Quotations** in both sidebar layouts. Removed the old MBOQ and Quotations groups and the Categories & units sidebar link; its existing catalog action and route remain available. Existing route and permission checks are retained.
- Added an expandable sidebar search that filters permission-visible menu links across groups, opens matching groups, reports empty results, and restores the full menu when cleared or dismissed with Escape.
- Made menu search directly visible in the expanded sidebar. New catalog categories derive a 2–3 letter code from their name, and MBOQ items receive a category-prefix plus three-digit sequence when created or moved to another category; manual code fields are removed from those forms.
- **Local verification:** Vite build succeeded; browser check confirmed live search filtering, no editable item-code input, and the `Civil Works` → `CW` preview. Full PHPUnit suite passes (126 tests, 622 assertions) with WAMP PHP 8.3.37 using a temporary config that excludes the broken Xdebug DLL entry. The additive sequence migration was applied to the approved synthetic local MariaDB database at `127.0.0.1:3307/elitelocal`. No build archive or deployment was created.

## v1.2.6 — 2026-12-05

- Fixed MBOQ item navigation by adding direct detail-page links to the Code, Item / specification, Category, Unit, Historical and Reviewed cells. Links remain usable without relying on an absolutely positioned overlay on the table row.
- Added hover and keyboard-focus states to the linked cells.
- Source-only update. No build has been generated or deployed.

## v1.2.5 — 2026-12-05

- Fixed editing from `/mboq/items/{id}` so the details route opens a shared editor and saves item code, title, category, unit, description and internal notes.
- Committed quotation lines linked to MBOQ items now update the catalog reviewed rate and mark it approved in the same database transaction; manually locked rates still block a changed rate.
- Added quotation-line foreign-key traceability to rate history, with quotation reference links, actor and update timestamp on the MBOQ item detail page.
- Made MBOQ item rows link across their full width, removed the Actions column, and made the column-resize handle subtly visible by default.
- Added unique category codes with safe backfill for existing categories, create/edit/list support, and CSV import/export fields.
- Full PHPUnit suite passes (109 tests, 533 assertions) using in-memory SQLite. All Laravel migrations apply successfully to the approved synthetic local MariaDB database at `127.0.0.1:3307/elitelocal`; MariaDB schema creation uses InnoDB to avoid MyISAM's `utf8mb4` key-size limit.
- No production connection was made. This source update is not packaged or deployed; build generation remains intentionally deferred.

## v1.2.4 — 2026-12-04

- Replaced the Data Management landing page with a responsive four-step Import & Export Wizard using the supplied AtelierFlow reference structure and Elite's blue workspace palette.
- Added actual module counts, a single shared CSV dropzone, sample templates, header-row selection, automatic and manual field mapping, mapped dry-run validation, duplicate and row-shape checks, searchable validation preview, error reports, and an explicit add-only import confirmation.
- Added export module/scope selection, required identifiers, field selection and reordering, review summary, actual-record preview, formula-safe CSV generation, private file storage, and idempotent transfer tokens.
- Added the additive `data_transfer_runs` audit/history table with real counts, status, performer, filtering, detail view, permission-scoped downloads, and per-row reports.
- Added permission-filtered export-only cards for saved quotation revisions and purchase orders, preserving commercial snapshots and line items in JSON columns without offering unsafe imports.
- Restricted user exports to names, emails, account status and timestamps; Entra identifiers, roles and permission overrides are not exported.
- XLSX and JSON remain unavailable because no safe reader/writer is installed; the UI accepts and generates CSV only.
- Fixed the export field-selection Continue transition returning HTTP 500 by computing the estimated record count in the Livewire component before rendering the review step.

## v1.2.3 — 2026-12-04

- Added adjustable column widths to application data tables with accessible resize controls and user-scoped preferences.
- Added an Administration > Data Management hub for the supported CSV modules, preserving module-specific authorization.
- Removed import/export controls from the MBOQ items, catalog reference, clients, and users pages; data transfer is managed centrally.
- Added global, dismissible 30-second error, warning, success, and informational toasts, including messages added during Livewire updates.

## v1.2.2 — 2026-12-04

- Added administrative daily, weekly, and monthly backup scheduling with independent retention limits and strict-retention mode.
- Added private MySQL/MariaDB or SQLite logical database ZIP, full application-directory ZIP, and combined ZIP generation with checksums and archive integrity checks.
- Added multiple independently validated external destinations backed by installed, deployment-configured remote Laravel filesystem disks.
- Added per-destination upload/revalidation, failure notifications, scheduled execution, and recent run status.
- Added the backup management page, browser-based pending-migration action, and setup-wizard check for PHP ZipArchive.
- Added `docs/BACKUP_RETENTION_BEHAVIOR.md` and updated backup/restore guidance.
- Security note: full-directory ZIPs include `.env`; protect them as secrets and enable destination encryption at rest.

## v1.2.1 — 2026-12-04

- Added permission-checked CSV export, sample-template downloads, and row-validated imports for MBOQ items, catalog categories, billing units, clients, and users.
- MBOQ CSV imports create items with pending rate approval and do not import rate values or approval state.
- User CSV imports create pending, roleless accounts and do not accept passwords, Entra identities, roles, or permission overrides.
- Added per-row import summaries for imported, failed, and skipped rows, including duplicate handling and actionable validation errors.
- Fixed the root Apache rewrite rule so `/resources` reaches its authenticated Laravel route while source files beneath `resources/` remain denied.
- Added the application version at the lower right of workspace and installation pages.
- Added `APP_TIMEZONE` support for consistent application-local dates; fresh installations default to `Asia/Kolkata`.
