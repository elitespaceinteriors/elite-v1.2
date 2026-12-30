# 07 — UX Engineering Standards

Elite MBOQ v1.3.30 · audited 30 December 2026 · audit only, no application code changed

These are proposed rules for future work. They take effect only once the owner approves them. "Must" marks a WCAG requirement or data-safety rule; "should" marks a convention.

## Number and money fields

- Must not change the value or caret while the user types.
- Must never reformat the focused field after a server update.
- Should round and pad on leaving the field, using the documented two-decimal rule. RA measurements keep their own precision.
- Must validate again on the server.
- Should not respond to the mouse wheel.
- Should align figures right with tabular numerals, headings included.
- Test: type `1234.56`, `0.75` and `12.5` key by key, insert a digit mid-number, and pause while a save returns.

## Saving

| State | Shown when | Text |
|---|---|---|
| Unsaved | Any edit not confirmed | Unsaved changes |
| Saving | Request in progress | Saving… |
| Saved | Server confirmed | Saved at 5:27 pm |
| Failed / Offline | Request failed | Not saved. Retry |
| Conflict | Newer version exists | Changed elsewhere, with a way to keep typed work |

- Must show "Saved" only after the server confirms.
- Should warn on leaving only when there are unsaved changes.

## Forms

- Must have a lasting label; a placeholder is not a label.
- Must link errors with `aria-invalid` and `aria-describedby`, and move focus to the first error.
- Must keep typed values after an error.
- Must have a control border of at least 3:1.

## Actions

| Consequence | Pattern | Examples |
|---|---|---|
| Reversible, local | Act at once, offer Undo | Remove line, clear PO entries |
| Commits or notifies others | Confirm, naming record and value | Approve quotation, submit PO or RA bill |
| Destructive | Confirm with a specific verb | Delete drafts, remove destination |
| Harmless | No prompt | Switch an empty wizard |

- Must disable submit while pending, and be safe if sent twice.
- Must not create or change records from a plain link, unless recorded as a decision.
- Every drag, double-click or right-click action must also have a visible button.

## Dialogs and pickers

- Should use native `<dialog>` with `showModal()`.
- Must move focus in, close on Escape and return focus. Ask before discarding edits.
- Pickers should follow the APG combobox pattern and search on the server. Say when results are cut off.
- "Create new" must be a separate choice.

## Tables

- Must keep real table structure; use a link in the first cell rather than `role="link"` on a row.
- Should give every column a minimum width. Scroll the panel, never the page.
- Should show sort direction with `aria-sort`.
- Should show status and value without scrolling on phones.

## Feedback

- Toasts should be sent on purpose, never copied from the page.
- Errors should stay until dismissed and say what to do next. Never show script errors.
- Warning, error and success each keep their own colour and icon.

## Shell, text and tokens

- Must have a skip link, a specific page title and `aria-current` on the active link.
- Must give every icon-only control a name.
- Should use text of 12 px or larger.
- Use only tokens from `elite-burgundy.css`; no new hex values in views.
- Use one plain-language label for each status.

## Before a screen is accepted

- [ ] Works at 1280, 1024, 768, 375 and 320 px without page-level sideways scroll
- [ ] Completed with the keyboard only
- [ ] Tried offline, with a slow save, a rejected value and a double-click
- [ ] Contrast checked, including borders
- [ ] Viewed as a restricted role
- [ ] Zero, one and many records checked
