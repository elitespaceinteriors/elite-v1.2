# 08 — Executive Summary

Elite MBOQ v1.3.30 · audited 30 December 2026 · audit only, no application code changed

**The quotation editor needs urgent correction before further UX work.** Typing a decimal rate can store a badly wrong price: `12.5` becomes `512`. On common laptop widths the rate field is too narrow to show the mistake. The rest of the application is a solid base that needs targeted improvement, not a redesign.

## Results

| Severity | Count | Meaning |
|---|---|---|
| P0 Critical | 2 | Wrong commercial data or unreliable core task |
| P1 High | 13 | Data, billing or access problems in frequent work |
| P2 Medium | 26 | Slows or confuses users |
| P3 Low | 5 | Minor |
| Total | 46 |  |

## Most important weaknesses

1. **Wrong figures.** Decimal typing is corrupted in quotation rate, quantity and tax, and values are hidden at laptop widths ([UX-001](02-ux-audit-report.md#ux-001), [UX-002](02-ux-audit-report.md#ux-002), [UX-009](02-ux-audit-report.md#ux-009)).
2. **False reassurance.** Quotations and RA bills say "Saved" when a save failed ([UX-003](02-ux-audit-report.md#ux-003), [UX-004](02-ux-audit-report.md#ux-004)).
3. **Unintended records.** A double-click makes two RA bills, and Enter in client search creates a client ([UX-005](02-ux-audit-report.md#ux-005), [UX-006](02-ux-audit-report.md#ux-006)).
4. **Rates that mislead.** Unreviewed historical rates prefill although the page says they do not. Item pickers stop at 200 items ([UX-007](02-ux-audit-report.md#ux-007), [UX-008](02-ux-audit-report.md#ux-008)).
5. **Accessibility gaps.** Dialog focus, mouse-only actions, unlinked errors and faint input borders fall short of WCAG 2.2 AA ([UX-011](02-ux-audit-report.md#ux-011), [UX-012](02-ux-audit-report.md#ux-012), [UX-014](02-ux-audit-report.md#ux-014), [UX-015](02-ux-audit-report.md#ux-015)).

## Strengths to keep

- Clear separation of quotation, purchase order and RA bill stages, with revision history.
- Menus that match each user's permissions, backed by server checks.
- The PO list and native Edit PO dialog: compact, clear and good with the keyboard.
- Undo for deleted RA measurement lines, and clearly labelled measurement fields.
- Import wizard with a dry run before changes.
- Status shown in words, a visible focus ring and reduced-motion support.
- A sensible existing colour and spacing system.

## Recommended roadmap

1. **Now:** four small fixes that protect data ([UX-001](02-ux-audit-report.md#ux-001), [UX-002](02-ux-audit-report.md#ux-002), [UX-005](02-ux-audit-report.md#ux-005), [UX-009](02-ux-audit-report.md#ux-009)).
2. **Quick wins:** truthful save status, client picker, contrast, labels, navigation cues and error pages.
3. **Shared components:** dialog, form field, picker, toast and table.
4. **Module improvements:** sorting, phone layouts and the draft entry point.
5. **Long term:** retire duplicate styles.

The full order and dependencies are in the [backlog](06-ux-improvement-backlog.md).

## Decisions for the owner

- Should issued quotations since 11 December 2026 be checked for wrong figures? The faulty code dates from then. The audit did not look for affected records.
- Should historical rates prefill quotations?
- May a PO have more than one open RA draft?

The other decisions are in the [backlog](06-ux-improvement-backlog.md#decisions-needed-from-the-owner).

## Confidence and limits

The critical faults were reproduced by real key presses in two Chromium versions, using synthetic data. Firefox, Safari, real phones, screen readers and real users were not tested. The [audit report](02-ux-audit-report.md#what-was-tested-and-what-was-not) gives the full list.

No remediation has started. The work stops here for the owner's review.
