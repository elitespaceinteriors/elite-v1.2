# 02 — UX Audit Report

Elite MBOQ v1.3.30 · audited 30 December 2026 · audit only, no application code changed

The application has a sound structure, but two critical faults in the quotation editor put prices at risk. There are 46 findings: 2 P0, 13 P1, 26 P2 and 5 P3.

## What was tested, and what was not

**Tested**

- Every page route was opened as an administrator at 1280, 1024, 768 and 375 px in an isolated copy of the app with synthetic data. The exceptions are listed in the [inventory](01-application-inventory.md).
- Eight key screens were also checked at 320 px. The quotation editor was measured at eight widths.
- Typing, autosave, offline, server failure, double-click, dialogs, keyboard focus and validation were exercised with real browser input in that copy.
- A restricted Viewer role was checked against 13 routes.
- The live app was used read-only on list pages, for response times and picker sizes.

**Not tested**

- Firefox, Safari, real phones, or touch input. All results come from Chromium browsers.
- Screen readers. Roles and names were read from the page and, for the collapsed sidebar, the accessibility tree.
- Automated accessibility scanners such as axe or Lighthouse. Contrast, names, sizes and focus were measured by a purpose-written script.
- Users. No usability sessions, analytics or support history were available.
- Production hosting speed, slow networks beyond one simulated delay, or quotations with 100 or more lines.
- Real imports, backups, email and connection tests, file uploads, installation, Microsoft sign-in, and downloaded PDF, Excel or Word files.
- Final submission of new POs, PO approval and RA bill submission through the interface.
- Every record state, such as each combination of returned, amended or submitted.
- The project's own automated test suite. It was not run for this audit.

## How to read a finding

- **P0 Critical:** wrong commercial data, or a core task that cannot be done reliably. **P1 High:** data, billing or access problem in frequent work. **P2 Medium:** slows or confuses. **P3 Low:** minor.
- **Type** separates confirmed defects, usability concerns, accessibility violations, design inconsistencies, potential improvements and items needing human validation.
- **Guideline** names formal criteria (WCAG) and conventions (NN/g, APG, Material 3, Fluent 2, Apple HIG). Only WCAG items are called violations.
- **By code reading** marks anything seen in source but not exercised.
- Effort: S up to about a day, M a few days, L longer. These are estimates.

## Findings by module

| Module | Findings | Overall view |
|---|---|---|
| Shell and navigation | [UX-017](02-ux-audit-report.md#ux-017), [UX-018](02-ux-audit-report.md#ux-018), [UX-019](02-ux-audit-report.md#ux-019), [UX-030](02-ux-audit-report.md#ux-030), [UX-037](02-ux-audit-report.md#ux-037), [UX-041](02-ux-audit-report.md#ux-041), [UX-042](02-ux-audit-report.md#ux-042), [UX-046](02-ux-audit-report.md#ux-046) | Logical grouping and permission-aware menus; weak location cues and mobile menu state |
| Sign-in | None significant | Clear and simple; only the demo sign-in was used |
| Dashboard | [UX-022](02-ux-audit-report.md#ux-022), [UX-035](02-ux-audit-report.md#ux-035), [UX-020](02-ux-audit-report.md#ux-020) | Useful entry point; one contradictory card |
| MBOQ catalogue | [UX-007](02-ux-audit-report.md#ux-007), [UX-011](02-ux-audit-report.md#ux-011), [UX-020](02-ux-audit-report.md#ux-020), [UX-021](02-ux-audit-report.md#ux-021), [UX-025](02-ux-audit-report.md#ux-025), [UX-030](02-ux-audit-report.md#ux-030), [UX-040](02-ux-audit-report.md#ux-040) | Strong filtering; dense and link-heavy table |
| Rate review, categories and units | [UX-008](02-ux-audit-report.md#ux-008), [UX-026](02-ux-audit-report.md#ux-026), [UX-039](02-ux-audit-report.md#ux-039) | Clear separation of rate types; pickers do not reach most items |
| Sources | [UX-008](02-ux-audit-report.md#ux-008), [UX-018](02-ux-audit-report.md#ux-018), [UX-026](02-ux-audit-report.md#ux-026) | As Rate review |
| Quotation editor | [UX-001](02-ux-audit-report.md#ux-001), [UX-002](02-ux-audit-report.md#ux-002), [UX-003](02-ux-audit-report.md#ux-003), [UX-006](02-ux-audit-report.md#ux-006), [UX-007](02-ux-audit-report.md#ux-007), [UX-009](02-ux-audit-report.md#ux-009), [UX-010](02-ux-audit-report.md#ux-010), [UX-011](02-ux-audit-report.md#ux-011), [UX-012](02-ux-audit-report.md#ux-012), [UX-034](02-ux-audit-report.md#ux-034), [UX-038](02-ux-audit-report.md#ux-038), [UX-044](02-ux-audit-report.md#ux-044), [UX-045](02-ux-audit-report.md#ux-045) | Holds both critical faults and most P1 items |
| Quotation register and detail | [UX-001](02-ux-audit-report.md#ux-001), [UX-021](02-ux-audit-report.md#ux-021), [UX-023](02-ux-audit-report.md#ux-023), [UX-026](02-ux-audit-report.md#ux-026), [UX-027](02-ux-audit-report.md#ux-027), [UX-033](02-ux-audit-report.md#ux-033) | Clear details; approval has no confirmation |
| Purchase orders | [UX-010](02-ux-audit-report.md#ux-010), [UX-016](02-ux-audit-report.md#ux-016), [UX-021](02-ux-audit-report.md#ux-021), [UX-024](02-ux-audit-report.md#ux-024), [UX-027](02-ux-audit-report.md#ux-027), [UX-031](02-ux-audit-report.md#ux-031), [UX-043](02-ux-audit-report.md#ux-043) | List and Edit dialog are the best patterns in the app; detail table needs work |
| RA bills | [UX-004](02-ux-audit-report.md#ux-004), [UX-005](02-ux-audit-report.md#ux-005), [UX-011](02-ux-audit-report.md#ux-011), [UX-014](02-ux-audit-report.md#ux-014), [UX-021](02-ux-audit-report.md#ux-021), [UX-025](02-ux-audit-report.md#ux-025) | Good measurement layout and undo; save status cannot be trusted |
| Clients | [UX-014](02-ux-audit-report.md#ux-014), [UX-018](02-ux-audit-report.md#ux-018), [UX-026](02-ux-audit-report.md#ux-026) | Simple and effective; form errors not linked |
| Resources | [UX-020](02-ux-audit-report.md#ux-020), [UX-025](02-ux-audit-report.md#ux-025) | Simple list; no module-specific issue found |
| Users, roles, modules | [UX-027](02-ux-audit-report.md#ux-027), [UX-011](02-ux-audit-report.md#ux-011) | Good explanations of access; saving behaviour differs between them |
| Data management | [UX-016](02-ux-audit-report.md#ux-016), [UX-032](02-ux-audit-report.md#ux-032), [UX-027](02-ux-audit-report.md#ux-027) | Good guided steps and dry run; contradictory rules |
| Templates, numbering, settings, company, utility tools, backups, health, queue, audit | [UX-018](02-ux-audit-report.md#ux-018), [UX-034](02-ux-audit-report.md#ux-034), [UX-035](02-ux-audit-report.md#ux-035), [UX-036](02-ux-audit-report.md#ux-036) | Consistent with the shared layout; viewed only, no actions run |

## Findings by UX category

- **Forms & data entry:** [UX-001](02-ux-audit-report.md#ux-001), [UX-006](02-ux-audit-report.md#ux-006), [UX-008](02-ux-audit-report.md#ux-008), [UX-009](02-ux-audit-report.md#ux-009), [UX-038](02-ux-audit-report.md#ux-038), [UX-039](02-ux-audit-report.md#ux-039)
- **Responsive:** [UX-002](02-ux-audit-report.md#ux-002), [UX-024](02-ux-audit-report.md#ux-024), [UX-025](02-ux-audit-report.md#ux-025)
- **System feedback:** [UX-003](02-ux-audit-report.md#ux-003), [UX-004](02-ux-audit-report.md#ux-004), [UX-007](02-ux-audit-report.md#ux-007), [UX-013](02-ux-audit-report.md#ux-013), [UX-022](02-ux-audit-report.md#ux-022), [UX-029](02-ux-audit-report.md#ux-029)
- **Interaction:** [UX-005](02-ux-audit-report.md#ux-005), [UX-010](02-ux-audit-report.md#ux-010), [UX-027](02-ux-audit-report.md#ux-027)
- **Accessibility:** [UX-011](02-ux-audit-report.md#ux-011), [UX-012](02-ux-audit-report.md#ux-012), [UX-014](02-ux-audit-report.md#ux-014), [UX-015](02-ux-audit-report.md#ux-015), [UX-016](02-ux-audit-report.md#ux-016), [UX-017](02-ux-audit-report.md#ux-017), [UX-019](02-ux-audit-report.md#ux-019), [UX-023](02-ux-audit-report.md#ux-023), [UX-026](02-ux-audit-report.md#ux-026), [UX-031](02-ux-audit-report.md#ux-031), [UX-041](02-ux-audit-report.md#ux-041), [UX-045](02-ux-audit-report.md#ux-045), [UX-046](02-ux-audit-report.md#ux-046)
- **Navigation:** [UX-018](02-ux-audit-report.md#ux-018), [UX-032](02-ux-audit-report.md#ux-032), [UX-033](02-ux-audit-report.md#ux-033), [UX-034](02-ux-audit-report.md#ux-034), [UX-035](02-ux-audit-report.md#ux-035)
- **Tables:** [UX-020](02-ux-audit-report.md#ux-020), [UX-021](02-ux-audit-report.md#ux-021), [UX-040](02-ux-audit-report.md#ux-040), [UX-043](02-ux-audit-report.md#ux-043)
- **Visual design:** [UX-028](02-ux-audit-report.md#ux-028), [UX-030](02-ux-audit-report.md#ux-030)
- **Design system:** [UX-036](02-ux-audit-report.md#ux-036), [UX-042](02-ux-audit-report.md#ux-042)
- **Performance:** [UX-037](02-ux-audit-report.md#ux-037), [UX-044](02-ux-audit-report.md#ux-044)

## Findings in full

### UX-001

**Typing a decimal corrupts rate, quantity and tax** — P0 · Confirmed defect

| Field | Detail |
|---|---|
| Module / route | Quotations — /quotations/create, /quotations/drafts/{id}; line edit on /quotations/{revision} |
| Component | Qty, Rate and Tax % inputs |
| Current behaviour and evidence | Focus the rate, select all, type one key at a time. `1234.56` becomes `561234`; `12.5` becomes `512`; `0.75` becomes `750`. Same for quantity (`12.5` → `512`) and tax (`18.5` → `518`). Reproduced at 20 ms and 180 ms per key in Chrome 159 and again in the built-in browser (Chromium 156). Pasting a whole value works. Control fields on the same page, PO entry and Rate review accept the same typing correctly, so the cause is the editor's own `x-on:input.capture` handler: it rewrites `.value` on every key, which drops the trailing point and moves the caret to the start. In history since commit `6f3c9c6a` (11 Dec 2026). |
| Expected behaviour | Every keystroke lands at the caret; formatting happens only when the field is left. |
| Guideline | NN/g #5 Error prevention, #1 Visibility of status; native number-input behaviour (HTML Standard) |
| Usability impact | Wrong prices and quantities, up to 1,000× too large in these tests, can enter a client quotation without any error message. |
| Recommended solution | Remove the per-key handler from the five inputs. Keep the two-decimal rule on blur and on the server, where it already exists. |
| Potentially affected | Quotation editor, inline line editor |
| Effort / regression risk | S / Low |
| Source | resources/views/livewire/quotation-editor.blade.php:75,116,117; quotation-line-inline-editor.blade.php |

### UX-002

**Rate and quantity cannot be read on common laptop widths** — P0 · Confirmed defect

| Field | Detail |
|---|---|
| Module / route | Quotations — /quotations/create, /quotations/drafts/{id} |
| Component | Quotation lines table |
| Current behaviour and evidence | Space left for text inside the Rate field: 0 px at 1024, 1280, 1366, 1440 and 1536 px wide, so a rate of 140.00 shows as a blank box. It is readable at 1920. Quantity: 0 px at 1280, 3 px at 1366, 10 px at 1440. Headings break as "CAT EGO RY", "RAT E". The boxes appear empty although they hold values. Evidence: `evidence/editor-1280.png`, `editor-1920.png`, `editor-rate-widths.png` (left to right, top to bottom: 1024, 1280, 1366, 1440, 1536, 1920). |
| Expected behaviour | Editable numbers are fully visible at every supported desktop width; the table scrolls sideways before inputs collapse. |
| Guideline | NN/g #1 Visibility of status, #6 Recognition; WCAG 1.4.10 intent; Material 3 / Fluent 2 data-table minimum widths |
| Usability impact | Preparers cannot check the figures they type. Combined with UX-001, a corrupted rate is invisible in its own field. |
| Recommended solution | Give Qty, Rate, Unit, Category and Amount minimum widths, and let `.fit-workspace-table` scroll below their total. Consider moving the summary under the lines below about 1600 px. |
| Potentially affected | Quotation editor; other `.fit-workspace-table` tables |
| Effort / regression risk | S / Low |
| Source | resources/css/app.css:351-360 |

### UX-003

**Quotation autosave failure still shows "Saved"** — P1 · Confirmed defect

| Field | Detail |
|---|---|
| Module / route | Quotations — /quotations/create, /quotations/drafts/{id} |
| Component | Save status |
| Current behaviour and evidence | Go offline, change a rate, tab out. The header still reads "Saved at 5:27:56 PM" and red toasts say "Uncaught [object Object]". After reconnecting, nothing is retried and the server does not hold the new value. A simulated 419 gives a browser "page expired" prompt; a simulated 500 opens a raw error frame. While typing, status also stays "Saved". Evidence: `evidence/editor-offline.png`. |
| Expected behaviour | Unsaved, Saving, Saved, Offline/Retry and Conflict states, as `UI_UX_SPECIFICATION.md` requires: "Never imply saved before persistence confirms it". |
| Guideline | NN/g #1, #9; WCAG 4.1.3 |
| Usability impact | Users close the page believing work is stored. |
| Recommended solution | One shared save-state component driven by dirty, request, success and failure events, with retry on reconnect. |
| Potentially affected | Quotation editor, RA workspace, inline line editor |
| Effort / regression risk | M / Medium |
| Source | resources/views/livewire/quotation-editor.blade.php:1-12; app/Livewire/QuotationEditor.php |

### UX-004

**RA workspace says "All changes saved" when they are not** — P1 · Confirmed defect

| Field | Detail |
|---|---|
| Module / route | RA Bills — /invoices/{raBill} |
| Component | Measurement lines |
| Current behaviour and evidence | (a) Offline: type a measurement; status stays "All changes saved". (b) Enter length `-4`: the server rejects it, the field keeps `-4`, and "All changes saved" is shown beside the error. (c) The text also appears during the 400 ms before a request starts. Evidence: `evidence/ra-offline.png`. |
| Expected behaviour | The status reflects the last confirmed write and names lines that failed. |
| Guideline | NN/g #1, #9; WCAG 3.3.1, 4.1.3 |
| Usability impact | Measurements drive billing. A bill can be prepared on figures that were never stored. |
| Recommended solution | Reuse the UX-003 component; mark the rejected input invalid. |
| Potentially affected | RA workspace |
| Effort / regression risk | M / Medium |
| Source | resources/views/livewire/ra-bill-workspace.blade.php:21 |

### UX-005

**Double-clicking "Draft RA bill" creates two bills** — P1 · Confirmed defect

| Field | Detail |
|---|---|
| Module / route | RA Bills — /invoices/create |
| Component | Draft RA bill button |
| Current behaviour and evidence | In the isolated copy a double-click took the register from 2 to 4 bills. The plain form post has no pending state, and the service allocates a new number each time. |
| Expected behaviour | One intent creates one bill. |
| Guideline | NN/g #5; Fluent 2 / Material 3 loading-button guidance |
| Usability impact | Duplicate financial records and used-up bill numbers. |
| Recommended solution | Disable on submit, and make the server action idempotent (for example a one-time form token). Ask the owner whether several open drafts per PO are valid. |
| Potentially affected | RA create; other plain POST forms (approve, submit, duplicate, revise) |
| Effort / regression risk | S / Low |
| Source | app/Services/RaBillService.php:39-60 |

### UX-006

**Pressing Enter in the client search creates a new client** — P1 · Confirmed defect

| Field | Detail |
|---|---|
| Module / route | Quotations — /quotations/create, /quotations/drafts/{id} |
| Component | Client search |
| Current behaviour and evidence | Type `Synthetic Client 0` while matching suggestions are listed, press Arrow Down (focus does not move), then Enter. A client named "Synthetic Client 0" was created. By code reading, saving with unmatched text also creates one. |
| Expected behaviour | Arrow keys move through suggestions, Enter picks one, and creating a client is a separate explicit choice. |
| Guideline | WAI-ARIA APG Combobox; NN/g #5, #3 |
| Usability impact | Partial-name clients pollute the directory, and quotations attach to the wrong party. |
| Recommended solution | Use the APG combobox pattern with a distinct "Create client" option. |
| Potentially affected | Quotation editor; any future picker |
| Effort / regression risk | M / Medium |
| Source | resources/views/livewire/quotation-editor.blade.php:28-38 |

### UX-007

**Unreviewed historical rates prefill despite text saying they do not** — P1 · Confirmed defect

| Field | Detail |
|---|---|
| Module / route | Quotations / MBOQ — /quotations/create, /quotations/drafts/{id}; "Add" on /mboq/items |
| Component | Catalogue rate prefill |
| Current behaviour and evidence | The page says "Only reviewed rates prefill. Historical rates are not treated as approved rates." The catalogue row shows rate "—", yet adding that Pending item filled 110.00, its historical rate. The code uses the approved rate, else the historical rate. The line does carry a "Pending rate" badge. |
| Expected behaviour | Text, catalogue row and prefill agree. |
| Guideline | NN/g #1, #4, #2 |
| Usability impact | Preparers may quote unreviewed prices believing they were reviewed. |
| Recommended solution | **Decision needed:** should historical rates prefill? Then align either the code or the text and show the source rate in the row. |
| Potentially affected | Editor, catalogue add dialog |
| Effort / regression risk | S / Medium (commercial rule) |
| Source | app/Livewire/QuotationEditor.php:285; CatalogManager.php:242,298,329 |

### UX-008

**Item pickers list only the first 200 items** — P1 · Confirmed defect

| Field | Detail |
|---|---|
| Module / route | Rate review / Sources — /mboq/rate-review, /sources |
| Component | Catalog item select; Manual rate locks table |
| Current behaviour and evidence | Queries use `limit(200)` ordered by code. On the live app each picker holds about 200 choices while the catalogue holds several thousand, with no search and no notice. The locks table has the same cap. |
| Expected behaviour | Any active item can be found, and truncation is stated. |
| Guideline | NN/g #7, #6, #1 |
| Usability impact | Most items cannot be proposed, referenced or locked from these screens. |
| Recommended solution | Searchable server-side picker (same component as UX-006). Paginate the locks table. |
| Potentially affected | Rate review, Sources |
| Effort / regression risk | M / Low |
| Source | app/Livewire/RateReviewManager.php:97; SourceManager.php:108 |

### UX-009

**A save response rewrites the field being typed in** — P1 · Confirmed defect

| Field | Detail |
|---|---|
| Module / route | Quotations — /quotations/create, /quotations/drafts/{id} |
| Component | Number inputs |
| Current behaviour and evidence | Change Qty, move to Rate, type `1`, pause about 1.4 s, type `5`. Result: `1.00`, not `15`. The global formatter pads every decimal input after each server update, including the focused one. Timing-dependent: 1 of 3 pauses tried failed, and other runs showed the same rewrite. |
| Expected behaviour | The focused field is never reformatted. |
| Guideline | NN/g #3 User control, #5 |
| Usability impact | Intermittent wrong rates and quantities; hard for users to report. |
| Recommended solution | Skip `document.activeElement` in the formatter's update hooks and observer. |
| Potentially affected | All Livewire forms with decimals |
| Effort / regression risk | S / Low |
| Source | resources/js/decimal-inputs.js:58-90 |

### UX-010

**Unsaved work is discarded without warning** — P1 · Usability concern

| Field | Detail |
|---|---|
| Module / route | Quotations / PO — Editor; /purchase-orders/{id} |
| Component | Page navigation; Edit PO dialog |
| Current behaviour and evidence | No prompt when leaving the quotation editor with an unsaved rate or a PO with typed line quantities. Pressing Escape in Edit PO closes it without asking; the changed text stays hidden in the form until reload. |
| Expected behaviour | Warn only when there are unsaved changes. |
| Guideline | NN/g #3, #5; WCAG 3.3.4 intent |
| Usability impact | Lost entry on long line tables. |
| Recommended solution | Shared dirty-form guard for navigation and dialogs. |
| Potentially affected | Editor, PO detail, clients, modules, templates |
| Effort / regression risk | M / Low |
| Source | purchase-orders/show.blade.php:132 |

### UX-011

**Most dialogs do not manage keyboard focus** — P1 · Accessibility violation

| Field | Detail |
|---|---|
| Module / route | All — See Accessibility Audit |
| Component | Custom modal markup |
| Current behaviour and evidence | 16 `role="dialog"` blocks against 1 native `<dialog>`. Catalogue Add: focus stays behind the dialog, the first Tab goes to the page, Escape does nothing. Submit for review and Add column: focus not moved in. RA dialogs: focus moves in but leaves after 6–20 Tabs; Project details ignores Escape. The native Edit PO dialog opens, closes and returns focus correctly. |
| Expected behaviour | Focus moves in, stays in, Escape closes, focus returns. |
| Guideline | WCAG 2.4.3 (A), 2.1.1 (A); WAI-ARIA APG Dialog (Modal) |
| Usability impact | Keyboard and screen-reader users operate the hidden page while a dialog covers it. |
| Recommended solution | One shared dialog component on native `<dialog>`, following Edit PO. |
| Potentially affected | Catalogue, editor, quotation, PO, RA, users |
| Effort / regression risk | M / Medium |
| Source | resources/views/** |

### UX-012

**Reordering and column actions need a mouse** — P1 · Accessibility violation

| Field | Detail |
|---|---|
| Module / route | Quotations — /quotations/create, /quotations/drafts/{id} |
| Component | Line drag handle; custom columns |
| Current behaviour and evidence | Lines and columns reorder by drag only. Rename is double-click, column delete is right-click, category description is double-click. `moveLine` and `moveCustomColumn` exist on the server but no button calls them. |
| Expected behaviour | Every action has a single-pointer and keyboard route. |
| Guideline | WCAG 2.1.1 (A), 2.5.7 (AA) |
| Usability impact | Keyboard and touch users cannot set line order or manage columns. |
| Recommended solution | Add Move up/down buttons and a visible column menu, using the existing methods. |
| Potentially affected | Quotation editor |
| Effort / regression risk | S / Low |
| Source | app/Livewire/QuotationEditor.php:404,424; resources/views/livewire/quotation-editor.blade.php:92-96 |

### UX-013

**Toasts are too brief, duplicated and mislabelled** — P1 · Confirmed defect

| Field | Detail |
|---|---|
| Module / route | All — All |
| Component | feedback-toasts.js |
| Current behaviour and evidence | Duration is 3 s; `DESIGN_SYSTEM.md` says 30 s. No pause on hover or focus. Inline errors, page notices and saved text are repeated as toasts. The unapproved-rate warning appears in success green. Script errors appear as "Uncaught [object Object]". Toasts cover editor lines. |
| Expected behaviour | One message in one place, correct tone, enough time to read, plain language. |
| Guideline | NN/g #1, #9; WCAG 2.2.1, 4.1.3 (review); project design contract |
| Usability impact | Important messages vanish or are misread; noise trains users to ignore them. |
| Recommended solution | Raise toasts explicitly instead of scraping the page; keep errors until dismissed; log script errors rather than showing them. |
| Potentially affected | All modules |
| Effort / regression risk | M / Medium |
| Source | resources/js/feedback-toasts.js:1,62,108-117 |

### UX-014

**Validation errors are not tied to their fields** — P1 · Accessibility violation

| Field | Detail |
|---|---|
| Module / route | All forms — /clients and others |
| Component | Livewire forms |
| Current behaviour and evidence | Submitting an empty client: error text shows, but no field is `aria-invalid`, focus drops to the page body and there is no `aria-describedby`. Rejected RA measurements behave the same. By code reading, quotation lines have no inline error at all. The PO form does set `aria-invalid`. |
| Expected behaviour | Error beside the field, programmatically linked, focus on the first error. |
| Guideline | WCAG 3.3.1 (A), 1.3.1 (A), 3.3.3 (AA) |
| Usability impact | Users hunt for the problem; screen-reader users may miss it. |
| Recommended solution | Shared field component: label, hint, error, `aria-invalid`, `aria-describedby`. |
| Potentially affected | All forms |
| Effort / regression risk | M / Low |
| Source | resources/views/livewire/** |

### UX-015

**Input borders are almost invisible** — P1 · Accessibility violation

| Field | Detail |
|---|---|
| Module / route | All — All |
| Component | Text inputs, selects, textareas |
| Current behaviour and evidence | Border `#E7E2DE` on white is 1.29:1; toolbar selects are 1.40:1. |
| Expected behaviour | At least 3:1 where the border identifies the control. |
| Guideline | WCAG 1.4.11 (AA) |
| Usability impact | Low-vision users cannot see where to type. |
| Recommended solution | Change the one border token used by controls to a tone of 3:1 or more. Keep panel borders subtle. |
| Potentially affected | All forms |
| Effort / regression risk | S / Low |
| Source | resources/css/elite-burgundy.css |

### UX-016

**Some text falls below contrast minimum** — P2 · Accessibility violation

| Field | Detail |
|---|---|
| Module / route | Several — See Accessibility Audit |
| Component | Muted text |
| Current behaviour and evidence | Measured: import wizard hints 2.81–4.30:1 at 10–11 px; PO detail dashes 2.44–2.63; eyebrows 4.41; empty states 4.47; selected RA item detail 4.19. |
| Expected behaviour | 4.5:1 for normal text. |
| Guideline | WCAG 1.4.3 (AA) |
| Usability impact | Hints and empty states are hard to read. |
| Recommended solution | Darken the muted text tokens and replace the hard-coded greys. |
| Potentially affected | Import wizard, PO, RA, headers |
| Effort / regression risk | S / Low |
| Source | resources/css/app.css |

### UX-017

**No skip link; every page has nearly the same title** — P2 · Accessibility violation

| Field | Detail |
|---|---|
| Module / route | All — All |
| Component | Shell |
| Current behaviour and evidence | 28 tab stops precede the main content. Titles are only "Elite MBOQ · Elite Space Interiors" or "Elite MBOQ", although components pass a specific title. The top bar always says "Workspace". |
| Expected behaviour | Skip link first; title names the page. |
| Guideline | WCAG 2.4.1 (A), 2.4.2 (A); NN/g #1 |
| Usability impact | Slow keyboard use; tabs and history are indistinguishable. |
| Recommended solution | Add a skip link and use the title already passed to the layout. |
| Potentially affected | Shell |
| Effort / regression risk | S / Low |
| Source | resources/views/components/layouts/app.blade.php |

### UX-018

**Current location is not marked for several modules** — P2 · Confirmed defect

| Field | Detail |
|---|---|
| Module / route | All — /purchase-orders, /clients, /sources, /quotations/{revision}, /admin/queue |
| Component | Sidebar |
| Current behaviour and evidence | No highlight on those pages, and no navigation link sets `aria-current`. |
| Expected behaviour | The active link is highlighted and exposed to assistive technology. |
| Guideline | NN/g #1, #6; WAI-ARIA `aria-current` |
| Usability impact | Users lose their place. |
| Recommended solution | Drive active state from route patterns in one place. |
| Potentially affected | Shell |
| Effort / regression risk | S / Low |
| Source | components/layouts/app.blade.php |

### UX-019

**Closed mobile menu stays in the tab order** — P2 · Accessibility violation

| Field | Detail |
|---|---|
| Module / route | All — All, below 768 px |
| Component | Sidebar |
| Current behaviour and evidence | With the menu closed, the first Tabs land on off-screen links. The button always says "Open navigation", has no `aria-expanded`, and Escape does not close the menu. |
| Expected behaviour | Closed menu is not focusable; state is announced; Escape closes. |
| Guideline | WCAG 2.4.3 (A), 2.4.7 (AA), 4.1.2 (A); APG Disclosure |
| Usability impact | Phone and tablet keyboard users face invisible stops. |
| Recommended solution | Apply `inert` when closed; add `aria-expanded`, Escape and focus return. |
| Potentially affected | Shell |
| Effort / regression risk | S / Low |
| Source | components/layouts/app.blade.php |

### UX-020

**Column-resize handles add stray scrollbars and tab stops** — P2 · Confirmed defect

| Field | Detail |
|---|---|
| Module / route | All tables — All lists |
| Component | table-resizing.js |
| Current behaviour and evidence | Tables overflow by a constant 4 px at desktop width, so a needless horizontal scrollbar appears (dashboard, sources, templates). Each header adds a tab stop: up to 15 on the editor, 12 on Rate review. |
| Expected behaviour | No scrollbar when content fits; resizing does not slow keyboard users. |
| Guideline | NN/g #8; APG Window Splitter; WCAG 2.4.3 (advisory) |
| Usability impact | Visual noise and slow keyboard travel. |
| Recommended solution | Keep the last handle inside the table; make resizing opt-in or reachable from one table control. |
| Potentially affected | All tables |
| Effort / regression risk | S / Medium |
| Source | resources/js/table-resizing.js; app.css:270 |

### UX-021

**Sorting is missing or not indicated** — P2 · Usability concern

| Field | Detail |
|---|---|
| Module / route | Catalogue / registers — /mboq/items, /quotations/saved, /purchase-orders, /invoices |
| Component | Table headers |
| Current behaviour and evidence | Catalogue has three sort buttons but no direction indicator or `aria-sort`. Quotation, PO and RA registers cannot be sorted. |
| Expected behaviour | Sortable date, value and client columns with visible direction. |
| Guideline | `UI_UX_SPECIFICATION.md` "Sort indicators… remain visible"; APG Sortable Table; NN/g #7 |
| Usability impact | Finding the largest or oldest record means paging. |
| Recommended solution | Shared sortable header. |
| Potentially affected | All registers |
| Effort / regression risk | M / Low |
| Source | catalog and register views |

### UX-022

**Dashboard shows two "Draft quotations" cards that disagree** — P2 · Confirmed defect

| Field | Detail |
|---|---|
| Module / route | Dashboard — /dashboard |
| Component | Summary cards |
| Current behaviour and evidence | Two cards with the same title showed 3 and 0. One counts working drafts, the other committed revisions in draft state. |
| Expected behaviour | One card per idea, with distinct names. |
| Guideline | NN/g #4, #2 |
| Usability impact | Undermines trust in the figures. |
| Recommended solution | Drop or rename the second card. |
| Potentially affected | Dashboard |
| Effort / regression risk | S / Low |
| Source | resources/views/livewire/dashboard-screen.blade.php:16-20 |

### UX-023

**Quotation rows act as links that contain controls** — P2 · Accessibility violation

| Field | Detail |
|---|---|
| Module / route | Quotations — /quotations/saved |
| Component | Table row |
| Current behaviour and evidence | `<tr role="link" tabindex="0">` wraps buttons and checkboxes (25 nested controls on a page) and removes row semantics. |
| Expected behaviour | Row header link in the number cell; row click as an extra. |
| Guideline | WCAG 1.3.1 (A), 4.1.2 (A); ARIA in HTML |
| Usability impact | Screen readers lose the table structure. |
| Recommended solution | Use the PO list pattern: a real link in the first cell. |
| Potentially affected | Quotation register |
| Effort / regression risk | S / Low |
| Source | resources/views/quotations/index.blade.php:55 |

### UX-024

**PO detail scrolls sideways between 768 and about 820 px** — P2 · Confirmed defect

| Field | Detail |
|---|---|
| Module / route | Purchase Orders — /purchase-orders/{id} |
| Component | Quoted vs PO table |
| Current behaviour and evidence | Page is 99 px too wide at 768 and 47 px at 820; it fits at 900, 1024 and below 768. The PO list lead is also confirmed: at 1024 its table scrolls 10 px inside its own container (770/780), not the page. |
| Expected behaviour | Only the table scrolls. |
| Guideline | WCAG 1.4.10 (related); native layout convention |
| Usability impact | Header actions drift off screen on tablets. |
| Recommended solution | Constrain the grid child (`min-width: 0`). Trim the PO list minimum width. |
| Potentially affected | PO detail, PO list |
| Effort / regression risk | S / Low |
| Source | purchase-orders/show.blade.php; index view |

### UX-025

**Registers are hard to use on phones and headings split mid-word** — P2 · Usability concern

| Field | Detail |
|---|---|
| Module / route | All lists — Lists at 375 px; /mboq/items at 1280 |
| Component | Tables |
| Current behaviour and evidence | At 375 px, 720 px tables show about 2–3 columns; status and value are off screen without a cue. RA bills was checked: the page itself does not overflow, but the PO, status and total need scrolling. In the catalogue the fixed Add column covers the title. At 1280 headings read "SELE CT", "CATEGOR Y". |
| Expected behaviour | Key columns first; words never split. |
| Guideline | NN/g #6, #8; Material 3 adaptive layout; WCAG 1.4.10 exempts data tables |
| Usability impact | Approvers on phones cannot see status or value at a glance. |
| Recommended solution | Priority columns or stacked rows on phones; column minimums at desktop. |
| Potentially affected | All registers |
| Effort / regression risk | M / Medium |
| Source | resources/css/app.css:350-363 |

### UX-026

**Some controls have no lasting label** — P2 · Accessibility violation

| Field | Detail |
|---|---|
| Module / route | Rate review, Clients, Sources, Quotations — /mboq/rate-review, /clients, /sources, /quotations/{revision} |
| Component | Status filter; correction note; reviewer comment |
| Current behaviour and evidence | Three status selects have no accessible name. The correction note and review comments rely on placeholder text. |
| Expected behaviour | A persistent label. |
| Guideline | WCAG 4.1.2 (A), 3.3.2 (A), 1.3.1 (A) |
| Usability impact | Unclear purpose for screen-reader users and after typing starts. |
| Recommended solution | Add labels. |
| Potentially affected | Four screens |
| Effort / regression risk | S / Low |
| Source | views listed |

### UX-027

**Confirmation and undo do not follow consequence** — P2 · Usability concern

| Field | Detail |
|---|---|
| Module / route | Quotations, PO, Roles, Modules — /quotations/{revision}, /purchase-orders/{id}, /admin/roles |
| Component | Action buttons |
| Current behaviour and evidence | By code reading (not submitted), approve quotation, submit/approve PO and duplicate or revise act at once. Clear PO entries wipes the table with no undo. Removing a quotation line has no undo, though the spec requires it. Role permissions save on tick while role details need Save. Yet switching import/export asks even when nothing is entered. Native prompts do not name the record. |
| Expected behaviour | Confirm or allow undo for consequential actions; do not interrupt harmless ones. |
| Guideline | NN/g #3, #5; Apple HIG alerts; `UI_UX_SPECIFICATION.md` line 84 |
| Usability impact | Accidental approvals and lost entry; prompts get ignored. |
| Recommended solution | Adopt the action matrix in the Engineering Standards. Reuse the RA line undo. |
| Potentially affected | Several |
| Effort / regression risk | M / Medium |
| Source | quotations/show, purchase-orders/show, role manager |

### UX-028

**Very small text is widespread** — P2 · Usability concern

| Field | Detail |
|---|---|
| Module / route | All — All |
| Component | Typography |
| Current behaviour and evidence | On 34 screens, about 220 text runs are 10 px and 750 are 11 px (hints, badges, headers). |
| Expected behaviour | Working text of 12 px or more; body 14 px. |
| Guideline | No WCAG minimum size. Material 3 (label small 11), Fluent 2 (caption 12): recommendation |
| Usability impact | Fatigue in all-day use; worsens UX-016. |
| Recommended solution | Raise the smallest type token and remove hard-coded sizes. |
| Potentially affected | All |
| Effort / regression risk | S / Medium (wrapping) |
| Source | resources/css/app.css |

### UX-029

**Error pages are dead ends** — P2 · Usability concern

| Field | Detail |
|---|---|
| Module / route | All — Any 403/404 |
| Component | Framework error pages |
| Current behaviour and evidence | A viewer opening a forbidden page sees "403 This action is unauthorized." with no navigation; the 404 has no links. |
| Expected behaviour | Explain, and offer a way back. |
| Guideline | NN/g #9, #3 |
| Usability impact | Users must edit the address or go back. |
| Recommended solution | Branded 403, 404, 419, 500 and 503 pages with a dashboard link. |
| Potentially affected | All |
| Effort / regression risk | S / Low |
| Source | resources/views/errors (absent) |

### UX-030

**Version badge covers content** — P2 · Usability concern

| Field | Detail |
|---|---|
| Module / route | All — All |
| Component | x-app-version |
| Current behaviour and evidence | The fixed badge overlaps Add, Edit, Deactivate and status cells at the lower right. |
| Expected behaviour | Nothing floats over controls. |
| Guideline | NN/g #8; WCAG 2.4.11 (needs review) |
| Usability impact | Mis-clicks and hidden data. |
| Recommended solution | Move it to the sidebar foot or account menu. |
| Potentially affected | Shell |
| Effort / regression risk | S / Low |
| Source | components/app-version.blade.php |

### UX-031

**PO date picker lacks grid keyboard support** — P2 · Accessibility violation

| Field | Detail |
|---|---|
| Module / route | Purchase Orders — PO Record/Edit form |
| Component | Calendar popup |
| Current behaviour and evidence | Focus enters the chosen day, but arrow keys do nothing, so a date may need up to 42 Tabs. It claims `role="grid"` without rows. Typing DD/MM/YYYY works, so the task is not blocked. Escape closes only the calendar (good). |
| Expected behaviour | Arrow keys move by day and week. |
| Guideline | WAI-ARIA APG Date Picker Dialog; WCAG 1.3.1 |
| Usability impact | Slow for keyboard users; misleading to screen readers. |
| Recommended solution | Complete the pattern or use a native date input. |
| Potentially affected | PO form |
| Effort / regression risk | M / Low |
| Source | purchase-orders/_form.blade.php:32-155 |

### UX-032

**Import wizard instructions contradict each other** — P2 · Design inconsistency

| Field | Detail |
|---|---|
| Module / route | Data Management — /admin/data-management |
| Component | Step 1 |
| Current behaviour and evidence | "Matching item codes update non-empty catalog fields" sits above "Existing matching records are skipped" and "add-only". Copy says CSV while the uploader also accepts XLS/XLSX. |
| Expected behaviour | Rules stated once, per module. |
| Guideline | NN/g #2, #4, #5 |
| Usability impact | Users cannot predict whether an import changes existing items. |
| Recommended solution | Show the rule for the selected module only. |
| Potentially affected | Data Management |
| Effort / regression risk | S / Low |
| Source | resources/views/livewire/admin/data-management.blade.php |

### UX-033

**Quotation search cannot be cleared like the others** — P2 · Design inconsistency

| Field | Detail |
|---|---|
| Module / route | Quotations — /quotations/saved |
| Component | Filter bar |
| Current behaviour and evidence | No results shows "No quotations found." with no Clear link. PO and RA lists say "match your search" and offer Clear. |
| Expected behaviour | Same empty and clear behaviour everywhere. |
| Guideline | NN/g #4, #3 |
| Usability impact | Users may think there are no quotations. |
| Recommended solution | Reuse the PO list filter bar. |
| Potentially affected | Quotation register |
| Effort / regression risk | S / Low |
| Source | quotations/index.blade.php |

### UX-034

**"Prepare quotation" may reopen an old draft or use up a number** — P2 · Usability concern

| Field | Detail |
|---|---|
| Module / route | Quotations — /quotations/create |
| Component | Entry point |
| Current behaviour and evidence | Opening the link creates a draft with a reserved number, or silently reopens the last one. Reserving numbers for drafts is an accepted decision (D-023), but the numbering page still says allocation happens on first committed save. |
| Expected behaviour | The user knows whether they are resuming or starting. |
| Guideline | NN/g #1, #4; safe GET convention (RFC 9110) |
| Usability impact | Editing the wrong draft; number gaps. |
| Recommended solution | Offer Resume or Start new. Correct the numbering text. |
| Potentially affected | Editor, dashboard, numbering |
| Effort / regression risk | M / Medium |
| Source | app/Livewire/QuotationEditor.php |

### UX-035

**System codes appear as labels** — P2 · Design inconsistency

| Field | Detail |
|---|---|
| Module / route | Several — /dashboard, editor, register |
| Component | Status and activity text |
| Current behaviour and evidence | "Po Received", "Quote_override rate", "ra_bill · drafted", "RaBill". Quotation state offers "Pending/Completed" although the results are Draft and Submitted. "Submitted" reads "Waiting for Approval" in one place. |
| Expected behaviour | One plain-language name per status. |
| Guideline | NN/g #2, #4 |
| Usability impact | Users translate between vocabularies. |
| Recommended solution | Central label map; replace the state select with Save draft and Submit for review. |
| Potentially affected | All |
| Effort / regression risk | S / Low |
| Source | dashboard, editor, register views |

### UX-036

**Several button, dialog and token systems coexist** — P2 · Design inconsistency

| Field | Detail |
|---|---|
| Module / route | All — All |
| Component | CSS and Blade components |
| Current behaviour and evidence | See the Design System Audit: 176 distinct hex colours in app.css, duplicate `ui-*` and `ui/*` components, an unused `.elite-btn` family, five modal scrims and at least eight max-width breakpoints. Adjacent buttons differ in radius and height. |
| Expected behaviour | One source for each component. |
| Guideline | NN/g #4; Fluent 2 / Material 3 token practice |
| Usability impact | Every fix must be made several times. |
| Recommended solution | Consolidate on the existing burgundy tokens. No new library. |
| Potentially affected | All |
| Effort / regression risk | L / Medium |
| Source | resources/css/*, components/* |

### UX-037

**Interface icons and fonts load from outside services** — P3 · Human validation needed

| Field | Detail |
|---|---|
| Module / route | All — All |
| Component | Launcher icon, fonts |
| Current behaviour and evidence | Pages request fonts.googleapis.com, fonts.gstatic.com and img.icons8.com. |
| Expected behaviour | Core interface works without third parties. |
| Guideline | Web platform resilience convention; no formal violation |
| Usability impact | Icon names may show as text if the font is blocked; third parties see visits. |
| Recommended solution | Self-host. Confirm licences. |
| Potentially affected | All |
| Effort / regression risk | S / Low |
| Source | components/layouts/app.blade.php |

### UX-038

**Mouse wheel and arrow keys change prices** — P2 · Usability concern

| Field | Detail |
|---|---|
| Module / route | Quotations / forms — All number inputs |
| Component | Native number input |
| Current behaviour and evidence | With the rate focused at 100, one wheel notch or Arrow Up gives 100.01. |
| Expected behaviour | Prices change only by typing. |
| Guideline | Native behaviour, not a violation; NN/g #5 |
| Usability impact | Silent small errors while scrolling long tables. |
| Recommended solution | Blur on wheel, or use text inputs with `inputmode="decimal"`. |
| Potentially affected | All money and quantity fields |
| Effort / regression risk | S / Low |
| Source | decimal inputs |

### UX-039

**Date formats differ between modules** — P3 · Human validation needed

| Field | Detail |
|---|---|
| Module / route | Rate review, Sources / PO — /mboq/rate-review, PO form |
| Component | Date inputs |
| Current behaviour and evidence | Native date inputs showed mm/dd/yyyy in the test browser; the PO form uses DD/MM/YYYY. Native order follows each user's browser language. |
| Expected behaviour | One recognised format, with the month shown as a word in read views. |
| Guideline | NN/g #4 |
| Usability impact | Possible day/month mix-ups. |
| Recommended solution | Check on staff machines, then pick one approach. |
| Potentially affected | Dates |
| Effort / regression risk | S / Low |
| Source | date inputs |

### UX-040

**Five links per catalogue row go to the same item** — P3 · Usability concern

| Field | Detail |
|---|---|
| Module / route | MBOQ — /mboq/items |
| Component | Row cells |
| Current behaviour and evidence | 141 tab stops on one page of ten items. |
| Expected behaviour | One link per row plus actions. |
| Guideline | WCAG technique H2 (advisory); NN/g #8 |
| Usability impact | Slow keyboard travel. |
| Recommended solution | Link code or title only. |
| Potentially affected | Catalogue |
| Effort / regression risk | S / Low |
| Source | catalogue view |

### UX-041

**Collapsed sidebar links have no name** — P2 · Accessibility violation

| Field | Detail |
|---|---|
| Module / route | All — All, sidebar collapsed |
| Component | Icon navigation |
| Current behaviour and evidence | The browser accessibility tree shows four navigation links with an empty name; there are no tooltips. Child pages disappear. |
| Expected behaviour | Name and tooltip on every icon link. |
| Guideline | WCAG 4.1.2 (A), 2.4.4 (A); NN/g #6 |
| Usability impact | Screen-reader users hear only "link". |
| Recommended solution | Hide labels visually, not with `display:none`; add tooltips. |
| Potentially affected | Shell |
| Effort / regression risk | S / Low |
| Source | resources/css/app.css:50 |

### UX-042

**Hover and focus backgrounds use an undefined token** — P3 · Confirmed defect

| Field | Detail |
|---|---|
| Module / route | Shell — All |
| Component | Launcher, account menu, icon picker |
| Current behaviour and evidence | `--elite-surface-soft` is used but never defined. |
| Expected behaviour | Defined interaction states. |
| Guideline | CSS Custom Properties; Fluent 2 / Material 3 states |
| Usability impact | Weak hover feedback. |
| Recommended solution | Define or replace it. |
| Potentially affected | Shell |
| Effort / regression risk | S / Low |
| Source | resources/css/* |

### UX-043

**PO comparison table and blocked submit are unclear** — P2 · Usability concern

| Field | Detail |
|---|---|
| Module / route | Purchase Orders — /purchase-orders/{id} |
| Component | Reconciliation table |
| Current behaviour and evidence | Quoted rate and PO rate headings are left-aligned over right-aligned figures. "Submit for approval" is disabled with its reason only in a hover title. |
| Expected behaviour | Headings align with figures; the reason is visible. |
| Guideline | NN/g #1, #9; WCAG 1.4.13 / 2.1.1 (hover-only text); numeric alignment convention |
| Usability impact | Users do not know why they cannot submit. |
| Recommended solution | Align headings; show a short checklist linked by `aria-describedby`. |
| Potentially affected | PO detail |
| Effort / regression risk | S / Low |
| Source | purchase-orders/show.blade.php:39 |

### UX-044

**Each field exit re-renders the whole editor** — P3 · Potential improvement

| Field | Detail |
|---|---|
| Module / route | Quotations — /quotations/create, /quotations/drafts/{id} |
| Component | Autosave |
| Current behaviour and evidence | One change of field produced two responses of about 31 KB and 66 KB with three lines and ten catalogue rows. Live list pages answered in 282–828 ms on the local server. |
| Expected behaviour | Updates sized to the change. |
| Guideline | Web performance convention |
| Usability impact | Will grow with line count; feeds UX-009. Not measured on long quotations. |
| Recommended solution | Split the catalogue from the lines. Measure at 100+ lines first. |
| Potentially affected | Editor |
| Effort / regression risk | L / Medium |
| Source | app/Livewire/QuotationEditor.php |

### UX-045

**Focus is lost after adding or removing a line** — P2 · Accessibility violation

| Field | Detail |
|---|---|
| Module / route | Quotations — /quotations/create, /quotations/drafts/{id} |
| Component | Line actions |
| Current behaviour and evidence | After Add (keyboard) and Remove, focus returned to the page body; nothing announced the change. |
| Expected behaviour | Focus goes to the new or next line, with an announcement. |
| Guideline | WCAG 2.4.3 (A), 4.1.3 (AA) |
| Usability impact | Keyboard users restart from the top each time. |
| Recommended solution | Set focus after the update; add a live message. |
| Potentially affected | Editor |
| Effort / regression risk | S / Low |
| Source | resources/views/livewire/quotation-editor.blade.php |

### UX-046

**Menu search has no visible focus** — P2 · Accessibility violation

| Field | Detail |
|---|---|
| Module / route | All — All |
| Component | Sidebar search |
| Current behaviour and evidence | Focused state shows no outline, shadow or border change; only the caret appears. |
| Expected behaviour | A visible focus ring like other controls. |
| Guideline | WCAG 2.4.7 (AA; the caret may count, so confirm manually) |
| Usability impact | Keyboard users lose their place. |
| Recommended solution | Use the existing focus ring on the wrapper. |
| Potentially affected | Shell |
| Effort / regression risk | S / Low |
| Source | resources/css/app.css |
