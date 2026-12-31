# UI/UX specification — Elite MBOQ

**Status:** Authoritative Phase 1 contract; implementation must conform.  
**Audience:** Estimators, reviewers, managers, and administrators using a private commercial workspace.

## Product and interaction goals

- Make daily catalog review and quotation preparation fast, predictable, and legible.
- Keep long BOQs usable without forcing navigation away from the editor.
- Use consistent names and placement for actions, filters, statuses, errors, and save state.
- Prefer dense, scannable work surfaces over decorative dashboard cards.
- Make permission limits clear without exposing inaccessible records or controls.
- Support keyboard operation and readable focus indicators throughout.

## User groups and working context

- Estimator: search the catalog, inspect rate state, assemble and save a quotation draft.
- Reviewer: inspect rates and quotation work and take only explicitly granted review actions.
- Manager: resume work and inspect commercial registers within effective scope.
- Administrator: manage users, configurable roles, permission overrides, and system configuration.

People may have multiple roles. Every displayed record and action must also pass server-side authorization. View-only and disabled states must explain the required permission where safe.

## Navigation and shell

### Data Management transfer wizard

The Administration > Data Management content area uses a four-step Import/Export wizard inside the existing authenticated workspace shell. Import presents module cards followed by one shared upload area, field mapping, fixed add-only rules and a server-side dry-run review before confirmation. Export presents module/scope selection, field selection and ordering, a summary and record preview before generating a private CSV. A compact recent-transfer table below the wizard shows real backend audit rows and permission-scoped detail/report/download actions. Only controls supported by the installed backend are displayed; the current supported format is CSV.

Use the global Elite Burgundy design system from `docs/DESIGN_SYSTEM.md`: burgundy actions and selected states, warm white/stone surfaces, Manrope and DM Sans typography, 7/10/12/16px radii, practical whitespace, accessible focus states and responsive stacking. The shared shell remains persistent. The supplied visual guide does not change supported modules, permissions, workflows, or real data; its sample counts and unsupported controls are not copied.

### Sidebar

Persistent left navigation with compact mode and collapsible groups:

- Dashboard
- MBOQ: Items, Categories, Units, Rate review, Rate history
- Quotations: Prepare quotation, Working drafts, Saved quotations, Resources
- Purchase orders
- RA bills & invoices
- Clients
- Source management
- Blog
- Administration: Users, Roles, Permissions, Commercial settings, System settings, Audit logs, System health

Render a destination only if the signed-in user's effective permission allows it. A direct URL must still be protected. Preserve expanded/collapsed preference per user.

The logo, collapse control and menu search stay fixed while the menu list scrolls. The panel is 256px wide (64px collapsed) and the page starts exactly at its edge. Submenu items hang from a guide line. Every page marks its menu item, including detail pages, and the group containing it opens and scrolls into view. Administration starts closed elsewhere. Collapsed icons show their name on hover, and choosing a collapsed group expands the panel. On phones the panel opens over a dimmed page; Escape, the close button or the dimmed area closes it, and its links cannot be reached while it is closed.

### Top bar

Show the current page title and useful breadcrumbs, contextual actions, an optional global search, save state in editing contexts, and the user menu with sign-out. Do not repeat the full sidebar navigation here.

### Main workspace

Use a stable page header: title and short contextual description at left, primary action at right, then toolbar/filter content, then main content. At narrow widths collapse the sidebar behind a labeled control and let wide tables scroll horizontally without hiding their key actions.

## Screen contracts

1. **Dashboard:** compact resume-work links and permission-filtered counts/activity. Avoid presenting synthetic records as real commercial data.
2. **MBOQ item catalog:** server-side search, all/any keyword mode, category/unit/approval filters, sort, visible/resizeable columns, density/page size, sticky header, row selection, and stable pagination. Show source, rate basis, approval, and manual-lock state together where possible. Historical rates are not represented as approved current rates.
3. **Item details:** inspect full specification, category, unit, source and rate state in a side panel or detail page. Keep catalog filters and scroll context on return.
4. **Rate review:** show before/proposed values, source/date, review state and notes; review decisions are explicit and permission-checked.
5. **Quotation editor:** dedicated workspace with searchable client selector, project/location, subject/reference, tax and terms; a line grid with editable quantity/rate/description/unit, add-item panel, custom lines, ordered rows, line actions, running totals, and a sticky summary. Autosave status and conflict/error state remain visible. Keyboard Tab navigation and focusable line actions are required. Do not open a modal for ordinary row edits.
6. **Working drafts:** filter/search drafts, client/project context, owner and updated time, clear resume action, and empty/loading/error states.
7. **Saved quotations:** searchable register with number/revision, client/subject, date, total, status, PO link, preparer, updated time, and authorized view/edit/revise/download actions.
8. **Purchase orders:** register tied to the accepted quotation revision, showing one compact row per PO (number with its quotation revision beneath, client, received date, status badge, total including GST, document link); the whole row opens the record. It keeps a clear distinction between a customer-provided PO attachment and an internally generated record PDF. The record view uses a status-led header with permitted actions beside Download, reconciliation summary cards and table, side-by-side financial/document summaries, and a two-column desktop management area: PO detail editing on the left, with amendment entry and history stacked on the right. The Edit Purchase Order dialog uses the same form as Record Purchase Order (number, date picker, PO value, GST percentage, Included GST and live totals), prefilled; replacing the document is optional. The quotation workflow displays the linked PO number, PO approval status, and entered PO value for users authorized to view that PO. The PO record page shows a quoted-versus-PO line comparison before its approval workflow, with rate variance below quoted unit/quantity, calculated PO line totals, and a summed total. Approval submission requires complete PO line unit, quantity and rate entries whose rounded line amounts sum exactly to the entered customer PO value. The item column defaults to 20%; resizable columns have minimum widths sufficient for their controls, with horizontal scrolling when the available viewport is too narrow. PO unit selection uses active billing units; an already-saved unavailable unit remains visible as its current value. Preparers edit PO unit, quantity, and rate entries while draft or returned. While submitted, a user allowed to approve that PO can open Edit line items; saving is accepted only when every line is complete and the line total equals the customer PO value, and Approve is disabled during the edit. Decided records are read-only. Rate differences are shown for review, but they do not block approval unless a commercial policy is explicitly approved.
9. **Clients:** compact, searchable client/contact list with clear duplicate-checking and detail entry workflow.
10. **User management:** account state, Entra identity, roles and last login; unauthorized/pending users cannot gain workspace access from sign-in alone.
11. **Roles and permissions:** permission registry grouped by module; role assignment and user overrides; show inherited, direct override, effective result, and source/reason. Protect the final active Super Administrator.
12. **System settings:** Phase 1 authentication/authorization-facing configuration with clear deployment-managed vs app-managed labeling. Phase 3 service settings are not to be built in Phase 1.

## Data grid interaction

- Render only the current server-side page; never send the entire catalog to the browser.
- Debounce search and target Livewire updates to the relevant grid region.
- Filters combine with AND between filter dimensions; keyword All/Any mode governs only search terms.
- Sort indicators, active filters, result count, page size, and current page remain visible.
- Use accessible sort and filter controls, visible selected-row state, keyboard focus, and an explicit reset-to-default action.
- Persist table column and density preferences per user only after authentication.
- Every workspace data table supports resizing each column with a pointer or keyboard. On desktop, fit the default column layout to the available page width and show contained horizontal scrolling only after the user resizes a column beyond that width. On smaller screens, allow contained horizontal scrolling when the table cannot fit. Expose a reset-to-default-width action after a user changes a width. Store width preferences in browser storage scoped to the signed-in user and table; never store them for a guest.
- Column separators appear only while the heading row is hovered or a handle has focus. Reset returns to the default layout. The last column has no handle.
- All Quotations shows the preparer under the number and the subject under the client. Each number is a link that covers its row.
- Preserve filter state and scroll when opening and closing a row detail panel.

## Quotation editor interaction

- Tab advances through editable cells in a row and then to the next row; arrow keys do not steal normal text editing.
- Quantity, rate and computed amount use decimal-safe server-side representations. The visible prototype may use synthetic values only.
- Drag reorder has keyboard-accessible move-up/move-down alternatives.
- Duplicate and remove actions are attached to the row. Removal offers an undo toast for draft-only UI interactions; avoid repeated modal confirmation.
- Custom columns and long descriptions stay readable via overflow/expansion, not clipped text.
- Autosave shows Saving, Saved with timestamp, Offline/Retry, or Conflict. Never imply saved before persistence confirms it.
- Warn before leaving only when unsaved work exists; offer a direct save/retry path.

## Content, status, and feedback

- Use explicit labels, not color alone, for Approved, Review, historical, locked, pending, disabled, and error states.
- Inline validation appears beside the field and in an accessible summary when submission fails.
- Toasts announce recoverable successes/failures and disappear without stealing focus.
- Empty states state what the view contains and offer a permission-appropriate next action.
- Loading skeletons preserve the expected content shape; avoid blocking full-page spinners for targeted updates.
- Destructive or commercially consequential actions use a concise confirmation that names the record and consequence.

## Responsive and accessible behavior

- Desktop-first at 1280px and wider, while remaining operable at tablet and phone widths.
- At smaller widths, move filters to a disclosure panel and retain primary actions and record identity.
- Meet WCAG 2.2 AA as the target: semantic landmarks, headings, labels, keyboard access, focus visibility, contrast, status announcements, and reduced-motion support.
- Never use color as the only signal. Respect reduced motion and browser zoom.

## Prototype and data integrity

Prototypes must be clearly labeled as preview/demo data; use synthetic names, IDs, amounts and quotations. Do not reproduce customer names, line items, or prices from export files. The component showcase remains disabled unless `UI_SHOWCASE_ENABLED=true`; when enabled, both its route and navigation require `administration.system.manage`.

## Verification checklist

- Sidebar collapse, group expansion, permission-hidden destinations, responsive navigation.
- Search/filter/sort/page interactions with stable context and loading/error states.
- Editor row add/edit/duplicate/remove/reorder, totals, save/error/conflict states, keyboard operation.
- User role and direct override displays, including explicit deny and final-admin protection states.
- Browser console and server-side authorization checks; screenshots of the key work surfaces.

## RA billing workspace

`/invoices/{id}` is one page in this order: PO card with bill selector, four totals, BOQ item list beside the measurement entry panel, prepared-bill sheets with downloads, history. Measurement edits save as the user types; there is no save button. Dimensions are entered in metres and keep millimetre precision, so these inputs use `step="any"` and are exempt from two-decimal formatting. Tables inside this Livewire component carry `data-no-column-resize`: the resize control changes the DOM and would make Livewire rebuild the row being edited. Sheet previews stay black on white because they represent the printed page.

## RA Bills mobile apps

The Android app and the iPhone web app share these rules:

- Three bottom tabs: Bills, New bill, Account. Main actions sit at the bottom of the screen, and touch targets are at least 48dp.
- Measurements are entered on a large number pad that shows only the fields the unit needs. **Save and add another** keeps the location. The minus key is for deductions. Unlike the web page, a line is saved with a button, because it is sent as a whole.
- Every line shows Saved, Waiting to send or Needs attention in words. Totals say "Updates after sending"; the phone never calculates them. Submit is blocked while entries are waiting.
- Deleting a line offers Undo. A line changed by someone else shows both versions with **Keep mine** and **Keep theirs**.
- Quantities above the PO limit are explained but have no action.
- iPhone uses Manrope and DM Sans like the website; Android uses the phone's own font.
