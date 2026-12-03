# Business rules

## Confirmed by the user

- **Quotation numbering:** consume a number on the first committed quotation save. Draft saves do not consume numbers. A series can be configured before its first allocation; allocated numbering settings are locked to preserve history.
- **Tax:** calculate tax on top of the subtotal.
- **Review separation:** whether a creator can approve their own quotation is configurable. The default is disabled.
- **Unapproved rates:** allow approval/issue with a clear warning by default. A setting can require approved rates before issue.

## Implemented workflow rules

- Catalog historical rates are references. Approved reviewed rates are the standard quote rate; a pending rate carries a warning. A custom or arbitrary override requires the rate-override permission.
- A committed quotation is a snapshot of client, lines, rates, terms, totals and review state. Later catalog or template edits do not rewrite the revision.
- Exact decimal arithmetic is used for quantities, rates, line amounts and totals; tax is rounded to currency precision.
- Draft writes use optimistic versions to detect stale edits. Committing a draft creates an immutable numbered revision; revision requests start from a copy of a committed snapshot.
- Review approval and commercial status have separate records. Status changes are authorized and recorded in history.
- A received purchase order is linked to a specific quotation revision. Duplicate PO numbers are checked per client after normalization. Amendments preserve before/after snapshots and reasons.
- Uploaded resource, quotation image and customer PO files are private. Downloads require authorization and are audited.

## Defaults and decisions still needed

- Proposed default display is `QT-YY-YY-NNN-R#` (for example `QT-26-27-001-R0`), using Indian financial-year boundaries and a three-digit sequence. Number series can be independently named and configured before first use. Confirm prefix, financial-year convention, minimum sequence width/start value and active-series policy before operational use.
- The application provides an editable default tax percentage. Confirm the applicable rate and any jurisdiction-specific invoice/rounding requirements before launch.
- Confirm mandatory content and retention period for customer PO attachments, quotation PDFs and audit events.
- Confirm status-transition vocabulary and exceptional-state rules against the operating team. Current options are in application validation and recorded history.
- Confirm data-retention/deletion periods for client/contact data and uploaded reference material.

Do not infer these unresolved operating policies from the old workflow reference or from synthetic examples.
