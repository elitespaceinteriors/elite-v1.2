# Design system

**Status:** Global Elite Burgundy visual contract, adopted from `elite_burgundy_ui_stylesheet_codex_integration_guide.md` for the v1.2.7 source update. Existing interactions, authorization, real-data behavior, and route structure remain authoritative.

## Visual direction

Warm, restrained enterprise workspace. Use burgundy as the primary action and selected-state color, warm white and stone surfaces, charcoal text, subtle borders and shadows, and practical whitespace. Prioritize catalog, quotation-line, and table readability. The guide's sample figures and catalog actions are illustrative: never add hardcoded demonstration counts, and retain the application's existing permissions and action rules.

## Tokens

| Token | Value | Use |
|---|---:|---|
| `brand.burgundy` | `#802E31` | Primary actions, links, focus and selected icons |
| `brand.on-burgundy` | `#FFFFFF` | Text on primary burgundy |
| `brand.tint` | `#F8EEEE` | Selected and informational states |
| `brand.tint-ink` | `#6D2326` | Text on burgundy tint |
| `surface.canvas` | `#F7F6F4` | Main workspace canvas |
| `surface.base` | `#FFFFFF` | Sidebar, cards, table and controls |
| `surface.subtle` | `#F4F1EE` | Hover and grouped surfaces |
| `surface.container` | `#EFECE8` | Neutral pills and disabled states |
| `surface.pressed` | `#E7E2DE` | Pressed surface and hairline borders |
| `text.primary` | `#252329` | Main text |
| `text.muted` | `#6E6970` | Supporting and metadata text |
| `status.success` | `#2E6F4E` | Approved/success with pale green container |
| `status.warning` | `#9A5B13` | Review/warning with pale amber container |
| `status.error` | `#BA1A1A` | Error/deny with pale red container |
| `--elite-scrim` | `rgb(29 26 31 / .52)` | Dialog backdrop |
| `--elite-scrim-subtle` | `rgb(29 26 31 / .38)` | Nested dialog backdrop |

## Typography and geometry

- Manrope 600/700 for headings; DM Sans 400/500/600 for interface text; JetBrains Mono 400/500 for codes and tabular identifiers.
- Base text 14px/20px. Keep table metadata compact but readable; use tabular numerals for rates and totals.
- Shared spacing steps: 4, 8, 16, 24, 32 and 40px, with 12px for compact grouping.
- Radius: 7px inputs, 10px standard controls, 12px grouped controls, 16px cards/dialogs, fully rounded badges.
- Text button labels use the shared `--elite-button-text-size` token (13px); icon-only controls retain their symbol sizing.
- Panels use a subtle raised shadow; keep row separators and borders low contrast.
- Motion is limited to short state feedback. Respect `prefers-reduced-motion`.

## Components and behavior

Buttons, form controls, panels, tables, badges, wizard cards, drawers, dialogs, empty states, skeletons, toasts and responsive shell inherit tokens from `resources/css/elite-burgundy.css`. The `ui-button` class and shared button selector apply one label size across native and link-style actions. Legacy view classes are mapped to this shared layer so page-specific behavior does not need a duplicate design implementation.

- Preserve explicit text labels for all semantic states; color is never the only signal.
- Maintain a visible burgundy `:focus-visible` ring and keyboard operability.
- Tables scroll within their own panel and keep readable minimum widths. Editable money and quantity columns must show their full value; set `data-min-width` on the header.
- List tables use `data-table`, `ui-table` or `transfer-table`; all three share one look: 13px text, 11px uppercase headings, 12px/16px cell padding and row dividers. Tables used for typing keep their own spacing.
- Show record states with `<x-ui-status>`, never plain text. Right-align money, quantities and row actions. Wrap actions in `row-actions`; add `has-pinned-actions` when the table can scroll sideways.
- Set default column shares with `data-default-column-widths` (one number per column). They refit when the panel changes width, until the user drags a column. Put page controls in `table-pager`, inside the panel.
- Toasts remain dismissible, screen-reader announced and visible for 30 seconds.
- Keep form errors inline and also surface feedback through the global toast system.
- Do not change route authorization, field exposure, existing business rules, or data source while styling views.

## Data Management

The existing CSV-only four-step import/export wizard keeps its validated modules, mapped fields, add-only import defaults, confirmation step, actual-record previews and permission-scoped transfer history. The guide supplies the visual language only; unsupported XLSX/JSON options and illustrative sample data are not introduced.

## Elite Marketing

Pages use the shared components. The only colour exception is the WhatsApp preview, which copies WhatsApp's bubble (`#d9fdd3`) and background (`#efeae2`) inside `.marketing-chat`.

## Maintenance

Define shared color/typography/shape tokens once in Tailwind v4's `@theme` and the Elite stylesheet. Extend this document when product needs require a new shared token. Do not add arbitrary one-off colors, spacing, radii, or shadows to a page.
