# Manual data migration

## Boundary and current status

The historical exports have been removed from this workspace and were not inspected, transformed, imported, or used as fixtures. Source worksheet/table names, columns, types, row counts, and legacy identifiers are therefore unknown and intentionally left blank. This guide is a migration plan and mapping template, not a claim that source-to-destination mapping has been verified. Do not create an automatic import path.

The owner performs any actual historical import manually after development. Use a separate, isolated import environment and a reviewed, recoverable backup. Never run a legacy SQL export against this application's database.

## Destination entities

| Business data | Destination | Notes |
|---|---|---|
| Client/company | `clients` | Preserve the source key in `legacy_identifier` when useful; keep GSTIN and normalized business fields separately. |
| Client contacts | `client_contacts` | Resolve client relation before importing each contact. |
| Categories and units | `mboq_categories`, `billing_units` | Resolve or create approved reference entries before items. |
| Source/rate references | `item_sources`, `source_review_records` | Keep source metadata and review decision distinct from rate values. |
| BOQ items | `mboq_items` | Optional `legacy_identifier`; nullable historical/reviewed decimal rates; preserve missing rates as NULL. |
| Rate history | `item_rate_history` | Store historical and reviewed entries as separate rate types with effective date, source, actor/review state and remarks where available. |
| Commercial terms | `commercial_templates` | Preserve template content as a versioned reference; committed quotations retain their own text snapshot. |
| Quotation family | `quotation_families` | Optional `legacy_identifier`; preserve original quotation number without renumbering. |
| Quotation revisions | `quotation_revisions` | One immutable snapshot per committed revision, retaining source revision and client snapshot. |
| Quotation lines | `quotation_lines` | Import only after resolving the exact parent revision. Preserve description/unit/rate/quantity snapshots. |
| Custom columns | `quotation_custom_columns`, `quotation_custom_values` | Map only after confirming the historical column meaning and data type. |
| Purchase orders | `purchase_orders` | Optional `legacy_identifier`; relate to the exact accepted quotation revision; distinguish customer attachments from internal record PDFs. |
| PO amendments | `purchase_order_amendments` | Preserve amendments as additive snapshots; do not overwrite original values. |

## Import sequence

1. Obtain a separately approved, read-only structural inventory from the data owner. Record the source file version/checksum and inventory date without copying business rows into this repository.
2. Complete `docs/templates/manual-data-mapping.csv` for every source field, transformation, required-field rule, null behavior, and reviewer. Resolve unknown commercial meanings with the owner before mapping.
3. Create and restore an isolated target database backup. Check schema migrations and unique/FK constraints.
4. Load only reviewed reference mappings: categories, units, sources and tax/terms definitions approved for use.
5. Import clients and contacts; then MBOQ items; then rate history/reviews; then quotation families, revisions and lines; then custom values; then POs and amendments.
6. Use transactions per reviewed batch. Preserve source IDs in optional `legacy_identifier` fields; maintain a separate collision-checked crosswalk when source IDs overlap between tables.
7. Produce a reconciliation report with source/target counts, rejects, duplicate candidates, unresolved references, nulls and financial totals. Obtain owner review before accepting the batch.
8. Repeat the restore drill and reconciliation in the target environment before the owner performs a production import.

## Mapping and validation rules

- **Required fields:** map only fields needed for the destination's constraints. Quarantine rows with missing business keys or unresolved foreign keys; do not invent replacements.
- **Duplicates:** detect by reviewed business key (for example client legal/registered identity or item code), not fuzzy name alone. Keep candidates in a review list and never silently merge.
- **Nulls:** a blank source rate maps to `NULL`, never zero. Preserve zero only when the source explicitly records a valid zero.
- **Rates:** distinguish historical from reviewed rate. Never treat the highest historical value as approved. A source's own “approved” label must be reviewed before mapping to the destination approval state.
- **Money and quantity:** parse using explicit decimal separators and destination decimal precision; reject ambiguous locale-formatted values. Recalculate quotation line amounts, subtotal, tax and total with the application calculation service and compare with source totals under an approved rounding tolerance.
- **Dates:** document source timezone/date format; reject ambiguous day/month values and preserve the original source value in the crosswalk when needed.
- **Quotations:** keep original quotation identifiers and revision labels; do not assign new live quotation numbers to imported history. Preserve each version as a separate snapshot and map lines only to the correct revision.
- **Purchase orders:** normalize customer PO number for duplicate checks while preserving the original display value. Link to the precise quotation revision only when source evidence supports the relationship.
- **Files:** use authenticated private storage; validate type, size and hash. No imported file becomes publicly accessible.

## Post-import checks

Verify source/target counts and reject totals; uniqueness of legacy identifiers and business numbers; all foreign keys; client/contact relationships; category/unit references; NULL versus zero rate counts; rate history totals and approval states; quotation revision/line counts; recalculated financial values; PO/revision relationships; attachment permissions; audit records; and application authorization for every imported record class. Have a business owner sign off before the database is used operationally.

## Blank mapping template

Use [manual-data-mapping.csv](templates/manual-data-mapping.csv). Populate source names only in an approved migration work area. Do not add customer names, live prices, or source rows to this code repository.
