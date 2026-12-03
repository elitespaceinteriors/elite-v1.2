# Elite MBOQ Site

**Site:** [Elite Space Interiors — BOQ & Quotations](https://elite-space-mboq.phemchand6666.chatgpt.site/)

**Scope:** This document covers only the Elite MBOQ site above. It does not describe the separate Designbooth hub or the wider Elite dashboard project.

**Evidence date:** 3 December 2026. The user-facing site was opened and reviewed in Edge. The observations below describe the rendered UI and records visible at that time. Backend implementation, hosting configuration, and database schema were not exposed by the site and are marked unknown rather than inferred from other applications.

## Site purpose

A private workspace for maintaining Elite Space Interiors’ master bill of quantities (MBOQ), preparing and tracking quotations, managing purchase-order records, and accessing related source tools. The site presents construction/interior work items with units, INR rates, approval state, and source labels, then lets users assemble selected work into a customer quotation.

## Main modules

### Items (master BOQ)

The Items view is the catalog and quote-building entry point. In the inspected session it showed **3,453 matching rows** across the full catalog, with 60 rows per page. The table exposes work title/description, category, billing unit, rate in INR, approval status, and source.

Visible catalog controls include:

- Search across item title, description, category, unit, or item ID.
- Keyword matching mode: **All keywords** or **Any keyword**.
- Category, unit, and approval filters; hide-source control.
- Sort/filter controls on columns, resizable columns, paging, and reset controls.
- Per-item **+ Add** action to add work to a quote.
- An **Import historical rate updates** control.

Visible categories were Civil Works, Electrical, Flooring & Stone, Furniture & Joinery, Metal & Facade, Other / Review, Painting, Partitions & Ceilings, and Plumbing & Sanitary. Visible units included SFT, SQM, RFT, RMT, CFT, CUM, KG, No., Point, Set, and Lumsum.

Rate labels distinguish historical selling rates from reviewed selling rates. Approval can show Approved or Review; some rows also display a manual-rate lock. These are visible states and should not be interpreted as a complete description of the approval policy.

### Prepare Quote

The quote editor supports selecting/adding a client and entering location, subject, reference, tax percentage, a terms-and-conditions template, and quotation terms/inclusions. Quote lines include editable title and description, category, billing unit, quantity, selling rate, and calculated amount. The UI supports reordering/removing lines, adding catalog items and an additional column, saving, and opening a quotation for download/print. The purpose of the additional-column control is not clear from its label alone.

The editor states that download and print use the latest complete, saved quotation. A reviewed session displayed a restored saved quotation with two selected work items; no edits were made during inspection.

### Saved quotations

The saved-quotation view exposes quotation number, client/subject, status, related PO number, and created date. The inspected view showed eight saved records and a separate **Working drafts** area. The displayed status choices were Prepared, Submitted, Negotiating, PO Received, and Other. Rows also showed save state and fields for PO number where applicable.

Quotation numbers visibly preserve a year/financial-year label, sequence, and revision suffix (for example, a pattern like `QT-…-R0`). The site displays prior revisions as separate records. Treat numbering and revision history as business records; do not renumber or replace them during maintenance.

### Purchase orders (POs)

The POs view lists PO number, related quotation, client/subject, received date, and a **Download PDF** action. Three records were visible during inspection. The PO list is connected to quotation references, including revised quotation numbers.

### Resources

A Resources destination appears under Quotations. Its content was not opened during this review, so its files, formats, and maintenance behavior are unknown.

### Source import review

The workspace navigation includes a **Source import review** link at `/source-import`. The link indicates a review surface for imported source data. Its exact workflow and permissions were not inspected.

## Recommended operating workflow

The site exposes the screens and controls below, but its full authorization and approval rules are not visible. The workflow here is the recommended business process for using those screens. Assign named preparers and reviewers in the organization’s procedures; the site’s actual role enforcement must be confirmed separately.

### 1. Receive and qualify a quote request

Before opening Prepare Quote, confirm the request has a client, project/subject, scope, location, reference, required completion date, tax treatment, and applicable commercial terms. Resolve ambiguities with the requester first. Select the correct client record or add a client only after checking for duplicates.

Start a new quotation for a new scope. Resume a working draft only when its client, project, and scope match the request. Do not repurpose a saved or issued quotation for a different client or project.

### 2. Select and validate MBOQ work

1. Search the Items catalog using the work description and item ID; narrow by category and billing unit as useful.
2. Compare the full work description/specification, category, and billing unit with the requested scope. Similar titles alone are not sufficient.
3. Add the correct catalog items and remove duplicates or unrelated lines.
4. Check each rate’s source, approval status, historical/reviewed label, and manual-rate lock.
5. Use an approved reviewed selling rate for pricing. A historical rate is a reference, not current approval. If the item is in Review, has no suitable rate/unit, or is manually locked, pause pricing and request the authorized rate/catalog review. Do not silently substitute a rate or change a locked item.

### 3. Prepare and save the quotation

Enter the client, location, subject, reference, tax percentage, and approved terms/template. For every line, verify title, description, category, unit, quantity, selling rate, and calculated amount. Check totals and tax arithmetic against the commercial brief. Record any agreed exclusions or assumptions in the terms/inclusions field.

Save the complete draft before downloading or printing. The site says that downloads and print use the latest complete saved quotation. Reopen the saved record and verify the rendered document, quotation number, client/project details, line order, rates, tax, and terms before it leaves the organization.

### 4. Review and issue

A second person with delegated commercial authority should review the saved quotation before issue. They confirm scope, approved rates, calculations, numbering/revision, terms, tax, client details, and document rendering. Resolve review findings in the draft, save again, and repeat the check for the final version.

Set the saved quotation status to **Submitted** only when that exact saved version has actually been sent to the client. Keep **Prepared** for internal drafts. Do not use a status change as a substitute for saving or reviewing the document.

### 5. Handle client negotiation and revisions

Record client feedback against the relevant quotation. If scope, quantity, rate, tax, or terms change after issue, create a new revision from the correct prior version using the site’s revision workflow. Preserve the previous issued revision; do not overwrite it. Save and independently review the new revision before sending it. Keep the status aligned with the live commercial stage: **Negotiating** while terms are actively being discussed; **Submitted** for a version sent without an active negotiation; **Prepared** for unsent work.

Use **Other** only for a genuine exceptional stage that does not fit the listed choices, and record an explanatory note in the organization’s approved recordkeeping channel. The site’s status control alone may not retain the reason.

### 6. Record and verify a received purchase order

When a customer PO is received, verify the document is authentic and matches the customer, project, accepted quotation number/revision, scope, value, and terms. Record the PO number against the correct saved quotation, update the quotation status to **PO Received**, and confirm the record appears in POs with the correct quotation reference and date. Download/open the PO PDF and check it before filing or sharing it. Escalate any mismatch instead of linking the PO to a different revision.

### 7. Close and retain the commercial record

Keep the final accepted quotation revision, customer PO, and any superseded issued versions linked through the site’s records. Confirm the saved status and PO number are accurate. Retain source/rate history and working records under the organization’s retention policy. Do not delete drafts or records simply to tidy the workspace; resolve duplicates only through an approved, recoverable process.

### Rate update/import workflow

1. Identify the exact item and source file/update; check that the input belongs to this site and that its units, rate basis, and effective date are clear.
2. Use **Import historical rate updates** and **Source import review** for review, not as an unexamined overwrite path. Check counts, rejected/duplicate rows, item matches, and before/after rates if the interface provides them.
3. Have an authorized reviewer approve proposed changes. A historical update must remain distinguishable from the current reviewed selling rate.
4. Recheck affected items in the catalog and preserve the original source and import evidence.

The actual file format, preview, validation, approval, rollback, and source-import screens were not fully inspected. Do not run an import against production until those controls and a recoverable backup are verified.

## Data visible to the site

The screens show catalog items and specifications, category and billing-unit values, current/historical selling-rate information, approval/manual-lock state, source labels, client/subject labels, quotation numbers and revisions, quotation statuses, line items, terms, PO numbers, and dates. The site is marked **PRIVATE WORKSPACE** and offers a sign-out control.

Aggregate UI observations on 3 December 2026: 3,453 matching catalog rows, eight saved quotations, and three PO rows. These counts are time-specific and may change. This document intentionally omits client names, item-level commercial values, and quotation contents.

## Architecture and implementation details

### Confirmed from the site

- It is a browser-based, private site hosted at the URL above.
- The displayed title is **Elite Space Interiors — BOQ & Quotations**.
- The interface provides a private-workspace label, workspace navigation, search/filterable grids, quotation editor, saved quotation and PO views, and an owner-facing **Edit site in ChatGPT** control.

### Not verifiable from the site

The rendered site does not reveal its server/runtime framework, source repository, service/API routes, storage provider, database engine or schema, backup/restore process, integration credentials, role definitions, or full permission matrix. No production infrastructure was changed or queried for this document. Do not use the architecture of another Elite app or the wider dashboard as proof of this site’s internals.

## Configuration and integrations

No environment-variable panel or integration settings were exposed in the inspected workspace. The site itself visibly offers an import-review destination, historical-rate import control. Their configuration, external provider connections, data retention, and operational status remain unverified.

## Dependencies

The site’s frontend and backend dependencies are not exposed in the rendered interface. No package manifest or source tree for this exact ChatGPT-hosted site was available in the reviewed repository. Record framework and package versions only after inspecting the site’s actual editable source or deployment manifest.

## Database structure

The live database engine, tables, columns, indexes, and relationships are not visible from the site. Based on UI behavior only, the data model needs to represent at least:

- MBOQ item records with descriptions/specifications, category, unit, rate and source.
- Rate review/approval and manual-lock state, with a way to preserve historical rates.
- Clients and quotation header metadata (number, revision, status, terms, tax and dates).
- Ordered quotation lines with item/custom description, unit, quantity, rate and amount snapshots.
- Purchase-order records linked to quotation numbers, with PO numbers, dates and downloadable documents.
- Working drafts and saved quotation state.

This is a functional entity outline, not a statement of actual table names or database schema. Preserve original quotations, revisions, POs, rates, clients, source imports, and numbering when making any change to the site.

## Maintenance notes

- Confirm the active site source, current permissions, backend and datastore through the site owner’s editor or authoritative project artifacts before making implementation claims or changes.
- Keep business records and import files private; do not copy customer or pricing data into public documentation.
- Treat quotation revisions, numbering, historical rates, and PO links as durable records.
- Confirm an independent backup and restore path before changing site data or its schema.





