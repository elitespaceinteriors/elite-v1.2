# 06 — UX Improvement Backlog

Elite MBOQ v1.3.30 · audited 30 December 2026 · audit only, no application code changed

Fix [UX-001](02-ux-audit-report.md#ux-001), [UX-002](02-ux-audit-report.md#ux-002), [UX-005](02-ux-audit-report.md#ux-005), [UX-009](02-ux-audit-report.md#ux-009) first: all are small changes, and three can put wrong or duplicate data into commercial records.

**Status, 30 December 2026:** UX-001, UX-002, UX-005 and UX-009 are fixed locally and retested in Chrome. The audit report describes the app before these fixes. All other items are open.

Priority weighs data risk, frequency, users affected, effort and regression risk. Phase "Now" means before other UX work.

| ID | Sev | Item | Module | Effort | Regression risk | Depends on | Phase |
|---|---|---|---|---|---|---|---|
| [UX-001](02-ux-audit-report.md#ux-001) | P0 | Typing a decimal corrupts rate, quantity and tax | Quotations | S | Low | — | Now |
| [UX-002](02-ux-audit-report.md#ux-002) | P0 | Rate and quantity cannot be read on common laptop widths | Quotations | S | Low | — | Now |
| [UX-003](02-ux-audit-report.md#ux-003) | P1 | Quotation autosave failure still shows "Saved" | Quotations | M | Medium | UX-009 first | 1 |
| [UX-004](02-ux-audit-report.md#ux-004) | P1 | RA workspace says "All changes saved" when they are not | RA Bills | M | Medium | Shared status from UX-003 | 1 |
| [UX-005](02-ux-audit-report.md#ux-005) | P1 | Double-clicking "Draft RA bill" creates two bills | RA Bills | S | Low | Owner view on multiple drafts | Now |
| [UX-006](02-ux-audit-report.md#ux-006) | P1 | Pressing Enter in the client search creates a new client | Quotations | M | Medium | Combobox | 1 |
| [UX-007](02-ux-audit-report.md#ux-007) | P1 | Unreviewed historical rates prefill despite text saying they do not | Quotations / MBOQ | S | Medium (commercial rule) | Owner decision | 1 |
| [UX-008](02-ux-audit-report.md#ux-008) | P1 | Item pickers list only the first 200 items | Rate review / Sources | M | Low | Combobox from UX-006 | 2 |
| [UX-009](02-ux-audit-report.md#ux-009) | P1 | A save response rewrites the field being typed in | Quotations | S | Low | — | Now |
| [UX-010](02-ux-audit-report.md#ux-010) | P1 | Unsaved work is discarded without warning | Quotations / PO | M | Low | Dialog from UX-011 | 2 |
| [UX-011](02-ux-audit-report.md#ux-011) | P1 | Most dialogs do not manage keyboard focus | All | M | Medium | — | 2 |
| [UX-012](02-ux-audit-report.md#ux-012) | P1 | Reordering and column actions need a mouse | Quotations | S | Low | — | 2 |
| [UX-013](02-ux-audit-report.md#ux-013) | P1 | Toasts are too brief, duplicated and mislabelled | All | M | Medium | — | 2 |
| [UX-014](02-ux-audit-report.md#ux-014) | P1 | Validation errors are not tied to their fields | All forms | M | Low | Field component | 2 |
| [UX-015](02-ux-audit-report.md#ux-015) | P1 | Input borders are almost invisible | All | S | Low | — | 1 |
| [UX-016](02-ux-audit-report.md#ux-016) | P2 | Some text falls below contrast minimum | Several | S | Low | — | 1 |
| [UX-017](02-ux-audit-report.md#ux-017) | P2 | No skip link; every page has nearly the same title | All | S | Low | — | 1 |
| [UX-018](02-ux-audit-report.md#ux-018) | P2 | Current location is not marked for several modules | All | S | Low | — | 1 |
| [UX-019](02-ux-audit-report.md#ux-019) | P2 | Closed mobile menu stays in the tab order | All | S | Low | — | 1 |
| [UX-020](02-ux-audit-report.md#ux-020) | P2 | Column-resize handles add stray scrollbars and tab stops | All tables | S | Medium | — | 2 |
| [UX-021](02-ux-audit-report.md#ux-021) | P2 | Sorting is missing or not indicated | Catalogue / registers | M | Low | Table component | 3 |
| [UX-022](02-ux-audit-report.md#ux-022) | P2 | Dashboard shows two "Draft quotations" cards that disagree | Dashboard | S | Low | — | 1 |
| [UX-023](02-ux-audit-report.md#ux-023) | P2 | Quotation rows act as links that contain controls | Quotations | S | Low | — | 2 |
| [UX-024](02-ux-audit-report.md#ux-024) | P2 | PO detail scrolls sideways between 768 and about 820 px | Purchase Orders | S | Low | — | 1 |
| [UX-025](02-ux-audit-report.md#ux-025) | P2 | Registers are hard to use on phones and headings split mid-word | All lists | M | Medium | UX-002, UX-020 | 3 |
| [UX-026](02-ux-audit-report.md#ux-026) | P2 | Some controls have no lasting label | Rate review, Clients, Sources, Quotations | S | Low | — | 1 |
| [UX-027](02-ux-audit-report.md#ux-027) | P2 | Confirmation and undo do not follow consequence | Quotations, PO, Roles, Modules | M | Medium | Owner approval of action matrix | 2 |
| [UX-028](02-ux-audit-report.md#ux-028) | P2 | Very small text is widespread | All | S | Medium (wrapping) | UX-002, to avoid new wrapping | 3 |
| [UX-029](02-ux-audit-report.md#ux-029) | P2 | Error pages are dead ends | All | S | Low | — | 1 |
| [UX-030](02-ux-audit-report.md#ux-030) | P2 | Version badge covers content | All | S | Low | — | 1 |
| [UX-031](02-ux-audit-report.md#ux-031) | P2 | PO date picker lacks grid keyboard support | Purchase Orders | M | Low | — | 3 |
| [UX-032](02-ux-audit-report.md#ux-032) | P2 | Import wizard instructions contradict each other | Data Management | S | Low | — | 1 |
| [UX-033](02-ux-audit-report.md#ux-033) | P2 | Quotation search cannot be cleared like the others | Quotations | S | Low | — | 1 |
| [UX-034](02-ux-audit-report.md#ux-034) | P2 | "Prepare quotation" may reopen an old draft or use up a number | Quotations | M | Medium | Owner preference | 3 |
| [UX-035](02-ux-audit-report.md#ux-035) | P2 | System codes appear as labels | Several | S | Low | — | 2 |
| [UX-036](02-ux-audit-report.md#ux-036) | P2 | Several button, dialog and token systems coexist | All | L | Medium | Shared components | 4 |
| [UX-037](02-ux-audit-report.md#ux-037) | P3 | Interface icons and fonts load from outside services | All | S | Low | — | 2 |
| [UX-038](02-ux-audit-report.md#ux-038) | P2 | Mouse wheel and arrow keys change prices | Quotations / forms | S | Low | UX-001 | 1 |
| [UX-039](02-ux-audit-report.md#ux-039) | P3 | Date formats differ between modules | Rate review, Sources / PO | S | Low | Check staff browsers | 2 |
| [UX-040](02-ux-audit-report.md#ux-040) | P3 | Five links per catalogue row go to the same item | MBOQ | S | Low | — | 3 |
| [UX-041](02-ux-audit-report.md#ux-041) | P2 | Collapsed sidebar links have no name | All | S | Low | — | 1 |
| [UX-042](02-ux-audit-report.md#ux-042) | P3 | Hover and focus backgrounds use an undefined token | Shell | S | Low | — | 1 |
| [UX-043](02-ux-audit-report.md#ux-043) | P2 | PO comparison table and blocked submit are unclear | Purchase Orders | S | Low | — | 1 |
| [UX-044](02-ux-audit-report.md#ux-044) | P3 | Each field exit re-renders the whole editor | Quotations | L | Medium | Measure long quotations | 4 |
| [UX-045](02-ux-audit-report.md#ux-045) | P2 | Focus is lost after adding or removing a line | Quotations | S | Low | — | 2 |
| [UX-046](02-ux-audit-report.md#ux-046) | P2 | Menu search has no visible focus | All | S | Low | — | 1 |

## Roadmap

| Stage | Work | Items |
|---|---|---|
| Now: protect data | Decimal typing, visible columns, focused-field rewrite, duplicate RA bills | [UX-001](02-ux-audit-report.md#ux-001), [UX-002](02-ux-audit-report.md#ux-002), [UX-009](02-ux-audit-report.md#ux-009), [UX-005](02-ux-audit-report.md#ux-005) |
| 1: Quick wins | Truthful save status, client Enter key, contrast, labels, navigation state, error pages, copy | [UX-003](02-ux-audit-report.md#ux-003), [UX-004](02-ux-audit-report.md#ux-004), [UX-006](02-ux-audit-report.md#ux-006), [UX-007](02-ux-audit-report.md#ux-007), [UX-015](02-ux-audit-report.md#ux-015), [UX-016](02-ux-audit-report.md#ux-016), [UX-017](02-ux-audit-report.md#ux-017), [UX-018](02-ux-audit-report.md#ux-018), [UX-019](02-ux-audit-report.md#ux-019), [UX-022](02-ux-audit-report.md#ux-022), [UX-024](02-ux-audit-report.md#ux-024), [UX-026](02-ux-audit-report.md#ux-026), [UX-029](02-ux-audit-report.md#ux-029), [UX-030](02-ux-audit-report.md#ux-030), [UX-032](02-ux-audit-report.md#ux-032), [UX-033](02-ux-audit-report.md#ux-033), [UX-038](02-ux-audit-report.md#ux-038), [UX-041](02-ux-audit-report.md#ux-041), [UX-042](02-ux-audit-report.md#ux-042), [UX-043](02-ux-audit-report.md#ux-043), [UX-046](02-ux-audit-report.md#ux-046) |
| 2: Shared components | Dialog, field, combobox, toast, table handles | [UX-008](02-ux-audit-report.md#ux-008), [UX-010](02-ux-audit-report.md#ux-010), [UX-011](02-ux-audit-report.md#ux-011), [UX-012](02-ux-audit-report.md#ux-012), [UX-013](02-ux-audit-report.md#ux-013), [UX-014](02-ux-audit-report.md#ux-014), [UX-020](02-ux-audit-report.md#ux-020), [UX-023](02-ux-audit-report.md#ux-023), [UX-027](02-ux-audit-report.md#ux-027), [UX-035](02-ux-audit-report.md#ux-035), [UX-037](02-ux-audit-report.md#ux-037), [UX-039](02-ux-audit-report.md#ux-039), [UX-045](02-ux-audit-report.md#ux-045) |
| 3: Module and structural | Sorting, phone layouts, draft entry point, type size | [UX-021](02-ux-audit-report.md#ux-021), [UX-025](02-ux-audit-report.md#ux-025), [UX-028](02-ux-audit-report.md#ux-028), [UX-031](02-ux-audit-report.md#ux-031), [UX-034](02-ux-audit-report.md#ux-034), [UX-040](02-ux-audit-report.md#ux-040) |
| 4: Long term | Retire old styles; split the editor if measurements justify it | [UX-036](02-ux-audit-report.md#ux-036), [UX-044](02-ux-audit-report.md#ux-044) |

**Accessibility track:** [UX-011](02-ux-audit-report.md#ux-011), [UX-012](02-ux-audit-report.md#ux-012), [UX-014](02-ux-audit-report.md#ux-014), [UX-015](02-ux-audit-report.md#ux-015), [UX-016](02-ux-audit-report.md#ux-016), [UX-017](02-ux-audit-report.md#ux-017), [UX-019](02-ux-audit-report.md#ux-019), [UX-023](02-ux-audit-report.md#ux-023), [UX-026](02-ux-audit-report.md#ux-026), [UX-031](02-ux-audit-report.md#ux-031), [UX-041](02-ux-audit-report.md#ux-041), [UX-045](02-ux-audit-report.md#ux-045), [UX-046](02-ux-audit-report.md#ux-046). Follow it with the manual checks in the [Accessibility Audit](03-accessibility-audit.md#manual-review-still-needed).

## Fix once, benefit everywhere

| Shared fix | Clears | Reach |
|---|---|---|
| Decimal script and handler removal | [UX-001](02-ux-audit-report.md#ux-001), [UX-009](02-ux-audit-report.md#ux-009) | Every price and quantity field |
| Border and muted text tokens | [UX-015](02-ux-audit-report.md#ux-015), [UX-016](02-ux-audit-report.md#ux-016) | Every form |
| Shell changes | [UX-017](02-ux-audit-report.md#ux-017), [UX-018](02-ux-audit-report.md#ux-018), [UX-019](02-ux-audit-report.md#ux-019), [UX-030](02-ux-audit-report.md#ux-030), [UX-041](02-ux-audit-report.md#ux-041), [UX-046](02-ux-audit-report.md#ux-046) | Every page |
| Table script and minimum widths | [UX-002](02-ux-audit-report.md#ux-002), [UX-020](02-ux-audit-report.md#ux-020), [UX-025](02-ux-audit-report.md#ux-025) | Every list |
| Dialog component | [UX-011](02-ux-audit-report.md#ux-011), [UX-010](02-ux-audit-report.md#ux-010) | 16 dialogs |
| Save status | [UX-003](02-ux-audit-report.md#ux-003), [UX-004](02-ux-audit-report.md#ux-004) | Both autosave workspaces |
| Combobox | [UX-006](02-ux-audit-report.md#ux-006), [UX-008](02-ux-audit-report.md#ux-008) | Client and item pickers |

## Decisions needed from the owner

1. Should historical, unreviewed rates prefill a quotation ([UX-007](02-ux-audit-report.md#ux-007))?
2. May one PO have several open draft RA bills ([UX-005](02-ux-audit-report.md#ux-005))?
3. Which actions need confirmation, and which only undo ([UX-027](02-ux-audit-report.md#ux-027))?
4. Should "Prepare quotation" resume the last draft or start a new one ([UX-034](02-ux-audit-report.md#ux-034))?
5. Which browsers and phone tasks must be supported ([UX-025](02-ux-audit-report.md#ux-025), [UX-039](02-ux-audit-report.md#ux-039))?
6. Should quotations already issued since 11 December 2026 be checked for wrong rates or quantities ([UX-001](02-ux-audit-report.md#ux-001))?
