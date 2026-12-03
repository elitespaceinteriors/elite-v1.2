# Business rules

## Confirmed operating guidance

The reference workflow recommends matching full item specification/category/unit, treating historical rates as reference only, using reviewed approved rates, independently reviewing quotations before issue, saving before download/print, preserving issued revisions, and linking a received PO to the exact accepted quotation revision.

The reference does not expose technical implementation or full approval policy. These recommendations are workflow guidance, not proof of current system enforcement.

## Phase 1 rules

- Entra authentication grants identity only; account approval is separate.
- Tenant ID plus immutable object ID identifies the external account.
- Disabled or pending users are denied.
- Direct Deny beats direct Allow; direct Allow beats role grants; otherwise deny.
- Non-overridable security restrictions always deny.
- The final active Super Administrator cannot be removed or disabled.
- UI previews contain synthetic data only and never cause business writes.

## Deferred commercial decisions

Quotation approval separation of duties, numbering sequence/financial year, tax rules, rate-lock behavior, exceptional status remarks, PO uniqueness, amendment policy, and effective date semantics require confirmation before implementation in Phase 2. Do not infer these from visible UI controls.
