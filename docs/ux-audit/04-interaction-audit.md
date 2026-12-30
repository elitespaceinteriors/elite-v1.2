# 04 — Interaction Audit

Elite MBOQ v1.3.30 · audited 30 December 2026 · audit only, no application code changed

Number entry in the quotation editor is unsafe, and save status cannot be trusted. Purchase order entry is noticeably better and offers patterns to copy.

## Number entry

Each value was typed one key at a time after clearing the field.

| Field | Typed | Result | Verdict |
|---|---|---|---|
| Quotation rate | 1234.56 | 561234 | Fail |
| Quotation rate | 0.75 | 750 | Fail |
| Quotation rate | 12.5 | 512 | Fail |
| Quotation quantity | 12.5 | 512; once 1.00 | Fail |
| Quotation tax % | 18.5 | 518; once 18.00 | Fail |
| Quotation line edit (saved quotation) | 12.5 | 512 | Fail |
| PO rate | 1234.56 | 1234.56 | Pass |
| PO quantity | 12.5 | 12.5 | Pass |
| Rate review, proposed rate | 1234.56 | 1234.56 | Pass |
| RA length | 12.345 | 12.345 | Pass, three decimals kept |
| Plain control field | 1234.56 | 1234.56 | Pass |

Causes are [UX-001](02-ux-audit-report.md#ux-001), [UX-009](02-ux-audit-report.md#ux-009). Other observations:

- Values are padded to two decimals when leaving a field (`5` → `5.00`). This is reasonable and should stay.
- A third decimal is dropped as it is typed (`12.345` → `12.34`). Tell users the limit is two decimals.
- `1,25,000` is accepted as 125000 because the browser ignores commas.
- Wheel and arrow keys change prices by 0.01 ([UX-038](02-ux-audit-report.md#ux-038)).

## Saving and failure

| Situation | Quotation editor | RA workspace |
|---|---|---|
| Typing, not yet saved | Shows old "Saved at" time | Shows "All changes saved" |
| Offline | Still "Saved at…" plus "[object Object]" toasts | Still "All changes saved" plus "[object Object]" toasts |
| Back online | No retry; value not on server | Not tested |
| Rejected value | Not tested | Error shown beside "All changes saved" |
| Session expired (simulated) | Browser prompt to refresh | Not tested |
| Server error (simulated) | Raw error frame | Not tested |
| Slow save | Buttons disabled correctly | Not tested |
| Leaving with unsaved edits | No warning | Not tested |

See [UX-003](02-ux-audit-report.md#ux-003), [UX-004](02-ux-audit-report.md#ux-004), [UX-010](02-ux-audit-report.md#ux-010), [UX-013](02-ux-audit-report.md#ux-013).

## Buttons and duplicate submission

- Livewire Save buttons are disabled while saving; a second click on the disabled button had no effect.
- "Draft RA bill" is a plain form and made two bills on a double-click ([UX-005](02-ux-audit-report.md#ux-005)). Other plain forms need the same check: approve, submit, duplicate and revise. They were not double-clicked.
- Consequential actions often lack confirmation ([UX-027](02-ux-audit-report.md#ux-027)).

## Selection and search

- Client search has no arrow-key support, and Enter creates a record ([UX-006](02-ux-audit-report.md#ux-006)).
- Item lists in Rate review and Sources stop at 200 ([UX-008](02-ux-audit-report.md#ux-008)).
- Quotation register search lacks Clear ([UX-033](02-ux-audit-report.md#ux-033)).

## Tables

Findings: [UX-002](02-ux-audit-report.md#ux-002), [UX-020](02-ux-audit-report.md#ux-020), [UX-021](02-ux-audit-report.md#ux-021), [UX-023](02-ux-audit-report.md#ux-023), [UX-024](02-ux-audit-report.md#ux-024), [UX-025](02-ux-audit-report.md#ux-025), [UX-040](02-ux-audit-report.md#ux-040), [UX-043](02-ux-audit-report.md#ux-043). The sticky action column on the catalogue is useful on desktop but hides the title on phones.

## Dialogs and menus

Results are in the [Accessibility Audit](03-accessibility-audit.md#keyboard-and-dialogs-observed). Escape in Edit PO discards typed changes without asking ([UX-010](02-ux-audit-report.md#ux-010)). The date picker closes on Escape without closing its parent dialog, which is correct. The register's download menu was tested on the last row and was not clipped.

## Micro-interactions

- Good: undo after deleting a measurement line, live PO line totals (by code reading), and disabled buttons during saves.
- Weak: 3-second toasts, success colour on warnings, missing hover background ([UX-042](02-ux-audit-report.md#ux-042)), and focus lost after line changes ([UX-045](02-ux-audit-report.md#ux-045)).
- Mouse-only: drag, double-click and right-click actions ([UX-012](02-ux-audit-report.md#ux-012)).
