# 05 — Design System Audit

Elite MBOQ v1.3.30 · audited 30 December 2026 · audit only, no application code changed

A good token set already exists in `elite-burgundy.css`. The problem is that older styles and page-level classes compete with it. Finish the migration; a new system or library is not justified.

## Current state

| Area | Documented | Found | Assessment |
|---|---|---|---|
| Colour | 18 named tokens | 176 distinct hex values in app.css, plus Tailwind slate, rose and emerald classes | Consolidate; [UX-015](02-ux-audit-report.md#ux-015), [UX-016](02-ux-audit-report.md#ux-016), [UX-042](02-ux-audit-report.md#ux-042) |
| Type | Manrope, DM Sans, JetBrains Mono; 14 px base | Many 10, 10.5, 11, 12, 12.25 and 13 px sizes | Too many near-identical small sizes; [UX-028](02-ux-audit-report.md#ux-028) |
| Spacing | 4, 8, 16, 24, 32, 40 (12 for compact) | Two token sets: `--space-1…6` and `--space-xs…xl` | Keep the named set |
| Radius | 7, 10, 12, 16 px and full | 4, 5, 6, 8, 10, 11, 12 px and Tailwind rounded classes | 8 px is most used in app.css but is not a token |
| Elevation | One panel shadow | Panel shadow plus page-specific shadows | Acceptable; name a dialog shadow |
| Buttons | One shared style | `ui-button` class (322 mentions), `button button-*` (134), `x-ui-button` (60), `.elite-btn` (0) | Same row can mix radii and heights; [UX-036](02-ux-audit-report.md#ux-036) |
| Inputs | 7 px radius | Heights of 32, 34, 36, 37, 38, 40, 42 and 44 px | Choose compact 36 and standard 40 |
| Dropdowns | None documented | Native selects, a custom client list and icon picker | Add one combobox; [UX-006](02-ux-audit-report.md#ux-006), [UX-008](02-ux-audit-report.md#ux-008) |
| Dialogs | 16 px radius, two scrims | 1 native and 16 custom; five hard-coded scrim values | One dialog; [UX-011](02-ux-audit-report.md#ux-011) |
| Tables | Scroll in panel, readable minimum widths | Fixed layout with zero minimum width on desktop | Contradicts the documented rule; [UX-002](02-ux-audit-report.md#ux-002), [UX-020](02-ux-audit-report.md#ux-020) |
| Feedback | 30-second toasts, inline errors | 3-second toasts that copy page text | Contradicts the documented rule; [UX-013](02-ux-audit-report.md#ux-013) |
| States | Burgundy focus ring | Older blue still on some handles and inputs; undefined hover token | Finish; [UX-042](02-ux-audit-report.md#ux-042), [UX-046](02-ux-audit-report.md#ux-046) |
| Breakpoints | Not documented | 480, 600, 620, 640, 720, 767, 900, 1023 and 1024 px | Settle on 640, 768, 1024 and 1280 |
| Dark mode | Not documented | Partial tokens, not used | Remove or finish; owner choice |

Counts come from text searches and include multiple mentions per element.

## Duplicates to resolve

- `components/ui-*.blade.php` and `components/ui/*.blade.php`. The dotted form is not used in any view.
- Two pagination templates with separate inline styles.
- Two app layout files, one apparently unused.
- Decimal rules in both the global script and the editor. This duplication caused [UX-001](02-ux-audit-report.md#ux-001).

## Recommended shared components

| Component | Based on | Resolves |
|---|---|---|
| Number field | PO entry fields | [UX-001](02-ux-audit-report.md#ux-001), [UX-009](02-ux-audit-report.md#ux-009), [UX-038](02-ux-audit-report.md#ux-038) |
| Save status | New, small | [UX-003](02-ux-audit-report.md#ux-003), [UX-004](02-ux-audit-report.md#ux-004) |
| Form field with error | PO form error handling | [UX-014](02-ux-audit-report.md#ux-014), [UX-015](02-ux-audit-report.md#ux-015), [UX-026](02-ux-audit-report.md#ux-026) |
| Dialog | Native Edit PO dialog | [UX-010](02-ux-audit-report.md#ux-010), [UX-011](02-ux-audit-report.md#ux-011) |
| Combobox | APG pattern | [UX-006](02-ux-audit-report.md#ux-006), [UX-008](02-ux-audit-report.md#ux-008) |
| Data table | PO list | [UX-002](02-ux-audit-report.md#ux-002), [UX-020](02-ux-audit-report.md#ux-020), [UX-021](02-ux-audit-report.md#ux-021), [UX-023](02-ux-audit-report.md#ux-023), [UX-025](02-ux-audit-report.md#ux-025) |
| Filter bar and empty state | PO and RA lists | [UX-033](02-ux-audit-report.md#ux-033) |
| Toast | Existing script, called explicitly | [UX-013](02-ux-audit-report.md#ux-013) |
| Submit button | Livewire disabled state | [UX-005](02-ux-audit-report.md#ux-005) |
| Status label | Existing badges | [UX-035](02-ux-audit-report.md#ux-035) |

## Order of work

1. Correct token values: control border, muted text, smallest type size.
2. Build number field, save status, dialog and table; use them in the editor first.
3. Move other modules as they are touched.
4. Delete old rules once a search shows no remaining use.
