# Design system

**Status:** Phase 1 visual and component contract. Tokens are centralized; individual screens must not introduce arbitrary values.

## Visual direction

Restrained enterprise workspace: white and cool neutral surfaces, dark readable text, professional blue accent, subtle borders, moderate radii, minimal shadow, and compact controls. Prioritize line-item and table readability over decoration.

## Tokens

| Token | Value | Use |
|---|---:|---|
| `color.canvas` | `#F5F7FA` | App page background |
| `color.surface` | `#FFFFFF` | Panels, menus, table body |
| `color.surface-muted` | `#F8FAFC` | Secondary rows and grouped controls |
| `color.text` | `#17212F` | Primary text |
| `color.text-muted` | `#596579` | Supporting text |
| `color.border` | `#D9E0E8` | Table and control borders |
| `color.primary` | `#2457A7` | Primary action and links |
| `color.primary-hover` | `#1C478D` | Hover/pressed primary action |

### Data transfer wizard component tokens

The Data Management wizard uses `#2457A7` as its accent, `#EEF4FF` for selected/import states, `#DCE4EE` for borders, 8px control radii, 12px card radii and a subtle neutral card shadow. Shared tokens are scoped to `.transfer-page`; layout gaps use 8/12/16/20/24px increments. The wizard keeps the existing shell and uses a horizontally scrollable four-step indicator on narrow screens, stacked module cards and horizontal table overflow rather than shrinking text or controls.
| `color.focus` | `#1674D1` | Focus ring |
| `color.success` | `#18794E` | Approved/success |
| `color.warning` | `#9A5B00` | Review/warning |
| `color.danger` | `#B42318` | Error/deny/destructive |
| `color.info` | `#2457A7` | Informational state |

| Token | Value |
|---|---:|
| Font stack | `Inter, ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif` |
| Base text | `14px / 1.45` |
| Small text | `12px / 1.4` |
| Page title | `20px / 1.25`, semibold |
| Section title | `16px / 1.35`, semibold |
| Spacing scale | `4, 8, 12, 16, 20, 24, 32, 40px` |
| Radius | `4px` controls, `6px` panels, `8px` dialogs |
| Shadow | `0 1px 2px rgb(16 24 40 / 0.06)`; dialogs may use a soft raised shadow |
| Button heights | `32px` compact, `36px` default, `40px` touch-oriented |
| Input heights | `34px` standard, `40px` touch-oriented |
| Table rows | `36px` compact, `44px` comfortable |
| Icon sizes | `16px` inline, `18px` actions, `20px` navigation |
| Sidebar | `248px` expanded, `64px` compact |
| Page gutter | `24px` desktop, `16px` tablet, `12px` phone |
| Breakpoints | `640px`, `768px`, `1024px`, `1280px` |

Content panels and dashboard metric cards use **16px internal padding**. Page-level content uses 20px section spacing; form fields and compact grouped controls use 12px spacing. Wide data tables must scroll inside their own panel, and split layouts must set `min-width: 0` on grid children so they cannot create page-wide horizontal scrolling. At phone widths, multi-column forms and summary panels stack into one column.

## Status treatment

Pair a short text label with a subtle tinted background and border. Approved/success uses green, review/warning uses amber, rejected/denied/error uses red, informational/draft uses blue or neutral. Contrast must remain readable; color never carries meaning alone.

## Component states and behavior

- Buttons: primary, secondary, quiet, danger; default, hover, active, focus-visible, disabled, loading. One primary action per local context.
- Inputs: label, optional helper, invalid state, disabled state, visible focus ring; never rely on placeholder as label.
- Searchable select/multi-select: typed search, arrow/Enter/Escape support, selected chips where applicable, clear affordance.
- Data tables: sticky header, neutral row separators, clear sort/filter state, aligned numeric columns, hover and keyboard row focus, selected state, loading/empty/error states.
- Status badges: consistent text label and semantic color.
- Menus/dialogs/drawers: focus management, Escape dismissal where safe, labeled controls, return focus to trigger.
- Toasts: concise error, warning, success, or informational outcome; non-blocking, screen-reader announced, dismissible with a labeled close button, and automatically removed after 30 seconds. Preserve inline field errors; surface each in the toast as well.
- Save state: text plus icon, explicit timestamp or retry action; never color-only.
- Icons: one consistent line-icon family, paired with text or accessible label for icon-only controls.

## Component inventory

Buttons, icon buttons, text inputs, textareas, search, searchable single/multi select, date input, checkbox, toggle, tabs, status badge, tooltip, action menu, context menu, modal, slide-over, confirmation dialog, table, pagination, empty state, loading skeleton, toast, inline validation/error, permission-denied state, save indicator, document preview container.

## Implementation rules

- Define tokens once in the Tailwind theme/CSS variables and reference them throughout Blade/Livewire components.
- Prefer semantic Blade components and small Livewire components over duplicated markup.
- Avoid arbitrary one-off colors, spacing, radii, and shadows; extend the token set via this document when an actual product need appears.
- Honor `prefers-reduced-motion`; motion is limited to short state feedback.
