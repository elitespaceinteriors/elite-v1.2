# 03 — Accessibility Audit

Elite MBOQ v1.3.30 · audited 30 December 2026 · audit only, no application code changed

The app does not yet meet WCAG 2.2 AA. The main gaps are dialog focus, mouse-only actions, unlinked errors and faint input borders. Most are fixable in shared parts.

This is not a conformance certificate. No screen reader or automated scanner was used.

## Findings with WCAG relevance

| ID | Sev | Issue | Criteria | Type |
|---|---|---|---|---|
| [UX-002](02-ux-audit-report.md#ux-002) | P0 | Rate and quantity cannot be read on common laptop widths | NN/g #1 Visibility of status, #6 Recognition; WCAG 1.4.10 intent; Material 3 / Fluent 2 data-table minimum widths | Confirmed defect |
| [UX-003](02-ux-audit-report.md#ux-003) | P1 | Quotation autosave failure still shows "Saved" | NN/g #1, #9; WCAG 4.1.3 | Confirmed defect |
| [UX-004](02-ux-audit-report.md#ux-004) | P1 | RA workspace says "All changes saved" when they are not | NN/g #1, #9; WCAG 3.3.1, 4.1.3 | Confirmed defect |
| [UX-010](02-ux-audit-report.md#ux-010) | P1 | Unsaved work is discarded without warning | NN/g #3, #5; WCAG 3.3.4 intent | Usability concern |
| [UX-011](02-ux-audit-report.md#ux-011) | P1 | Most dialogs do not manage keyboard focus | WCAG 2.4.3 (A), 2.1.1 (A); WAI-ARIA APG Dialog (Modal) | Accessibility violation |
| [UX-012](02-ux-audit-report.md#ux-012) | P1 | Reordering and column actions need a mouse | WCAG 2.1.1 (A), 2.5.7 (AA) | Accessibility violation |
| [UX-013](02-ux-audit-report.md#ux-013) | P1 | Toasts are too brief, duplicated and mislabelled | NN/g #1, #9; WCAG 2.2.1, 4.1.3 (review); project design contract | Confirmed defect |
| [UX-014](02-ux-audit-report.md#ux-014) | P1 | Validation errors are not tied to their fields | WCAG 3.3.1 (A), 1.3.1 (A), 3.3.3 (AA) | Accessibility violation |
| [UX-015](02-ux-audit-report.md#ux-015) | P1 | Input borders are almost invisible | WCAG 1.4.11 (AA) | Accessibility violation |
| [UX-016](02-ux-audit-report.md#ux-016) | P2 | Some text falls below contrast minimum | WCAG 1.4.3 (AA) | Accessibility violation |
| [UX-017](02-ux-audit-report.md#ux-017) | P2 | No skip link; every page has nearly the same title | WCAG 2.4.1 (A), 2.4.2 (A); NN/g #1 | Accessibility violation |
| [UX-019](02-ux-audit-report.md#ux-019) | P2 | Closed mobile menu stays in the tab order | WCAG 2.4.3 (A), 2.4.7 (AA), 4.1.2 (A); APG Disclosure | Accessibility violation |
| [UX-020](02-ux-audit-report.md#ux-020) | P2 | Column-resize handles add stray scrollbars and tab stops | NN/g #8; APG Window Splitter; WCAG 2.4.3 (advisory) | Confirmed defect |
| [UX-023](02-ux-audit-report.md#ux-023) | P2 | Quotation rows act as links that contain controls | WCAG 1.3.1 (A), 4.1.2 (A); ARIA in HTML | Accessibility violation |
| [UX-024](02-ux-audit-report.md#ux-024) | P2 | PO detail scrolls sideways between 768 and about 820 px | WCAG 1.4.10 (related); native layout convention | Confirmed defect |
| [UX-025](02-ux-audit-report.md#ux-025) | P2 | Registers are hard to use on phones and headings split mid-word | NN/g #6, #8; Material 3 adaptive layout; WCAG 1.4.10 exempts data tables | Usability concern |
| [UX-026](02-ux-audit-report.md#ux-026) | P2 | Some controls have no lasting label | WCAG 4.1.2 (A), 3.3.2 (A), 1.3.1 (A) | Accessibility violation |
| [UX-028](02-ux-audit-report.md#ux-028) | P2 | Very small text is widespread | No WCAG minimum size. Material 3 (label small 11), Fluent 2 (caption 12): recommendation | Usability concern |
| [UX-030](02-ux-audit-report.md#ux-030) | P2 | Version badge covers content | NN/g #8; WCAG 2.4.11 (needs review) | Usability concern |
| [UX-031](02-ux-audit-report.md#ux-031) | P2 | PO date picker lacks grid keyboard support | WAI-ARIA APG Date Picker Dialog; WCAG 1.3.1 | Accessibility violation |
| [UX-040](02-ux-audit-report.md#ux-040) | P3 | Five links per catalogue row go to the same item | WCAG technique H2 (advisory); NN/g #8 | Usability concern |
| [UX-041](02-ux-audit-report.md#ux-041) | P2 | Collapsed sidebar links have no name | WCAG 4.1.2 (A), 2.4.4 (A); NN/g #6 | Accessibility violation |
| [UX-043](02-ux-audit-report.md#ux-043) | P2 | PO comparison table and blocked submit are unclear | NN/g #1, #9; WCAG 1.4.13 / 2.1.1 (hover-only text); numeric alignment convention | Usability concern |
| [UX-045](02-ux-audit-report.md#ux-045) | P2 | Focus is lost after adding or removing a line | WCAG 2.4.3 (A), 4.1.3 (AA) | Accessibility violation |
| [UX-046](02-ux-audit-report.md#ux-046) | P2 | Menu search has no visible focus | WCAG 2.4.7 (AA; the caret may count, so confirm manually) | Accessibility violation |

## Test evidence

### Contrast (measured)

| Colours | Ratio | Where | Needs |
|---|---|---|---|
| #E7E2DE on #FFFFFF | 1.29 | Input borders, all modules | 3.0 |
| #DED9D6 on #FFFFFF | 1.40 | Toolbar inputs and selects | 3.0 |
| #90A1B9 on #F7F6F4 | 2.44 | PO heading dash | 3.0 to 4.5 |
| #90A1B9 on #FFFFFF | 2.63 | PO table separators and dashes | 4.5 |
| #8995A6 on #F7F6F4 | 2.81 | Import step hints, 10 px | 4.5 |
| #8793A4 on #FBF5F5 | 2.89 | "Supported fields", 10 px | 4.5 |
| #78869A on #FBFCFE | 3.60 | Dry-run note, 10 px | 4.5 |
| #6D7B90 on #FFFFFF | 4.30 | Import module text, 11 px | 4.5 |
| #62748E on #F8EEEE | 4.19 | Selected RA item detail | 4.5 |
| #62748E on #F7F6F4 | 4.41 | Page eyebrows, 10.5 px | 4.5 |
| #6C788B on #FFFFFF | 4.47 | Empty states | 4.5 |

Purely decorative dashes and separators are exempt. The breadcrumb slash (1.96) was treated as decorative.

### Keyboard and dialogs (observed)

| Dialog | Focus moves in | Focus stays in | Escape closes | Focus returns |
|---|---|---|---|---|
| Edit PO (native) | Yes | Leaves to browser after 10 Tabs, normal for native dialogs | Yes | Yes |
| Add item to quotation (catalogue) | No | No, first Tab leaves | No | No |
| Add quotation column | No | No, first Tab leaves | Yes | No |
| Submit quotation for review | No | Not tested | Not tested | Not tested |
| RA project and bill details | Yes | No, after 20 Tabs | No, tested after focus had left | No |
| RA PO amendment | Yes | No, after 6 Tabs | Yes | No |

- 28 tab stops come before the main content on the dashboard.
- Tab stops per page: catalogue 141, Rate review 106, roles 103, users 99, editor 96.
- Resize handles are 8 px wide (WCAG 2.5.8 asks for 24 px, with spacing and equivalent-control exceptions). They need manual review with [UX-020](02-ux-audit-report.md#ux-020).
- Catalogue checkboxes are 13 px; most sit in roomy cells, so the spacing exception probably applies.

### Reflow

- No page-level sideways scroll at 320 px on the eight screens tested.
- PO detail overflows between 768 and about 820 px ([UX-024](02-ux-audit-report.md#ux-024)).

## Already good

- Visible burgundy focus ring on most controls.
- Labels on RA measurement inputs, including the line number.
- Status shown in words, not only colour.
- Reduced-motion support, and one clear `h1` on each page.
- The native Edit PO dialog.

## Manual review still needed

- NVDA with Firefox or Chrome, and VoiceOver on iPhone, for editor, PO entry and RA workspace.
- Zoom to 200% and 400%, text spacing, and Windows high-contrast mode.
- Touch use of tables and drag handles.
- Whether toasts are announced once or twice.
- Whether the caret alone is enough for [UX-046](02-ux-audit-report.md#ux-046), and whether the version badge hides focus ([UX-030](02-ux-audit-report.md#ux-030), WCAG 2.4.11).
- Accessibility of generated PDF, Word and Excel files.
