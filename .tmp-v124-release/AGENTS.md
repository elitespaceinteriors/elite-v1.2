# Elite MBOQ development instructions

## Scope and phase gate

- This is a clean Laravel redevelopment. The root `elite-mboq.md` is a functional workflow reference only; it is not an architecture or schema reference.
- Work on Phase 1 only until the user explicitly approves Phase 2. At the Phase 1 gate, summarize evidence and stop.
- Do not read the contents of `export-data.xlsx` or `export-data.sql`, import them, execute them, alter them, use them as fixtures, or commit them. They are excluded from Git.
- Use synthetic data only. Do not connect to any existing production database or deploy.
- Record unknown commercial policies as decisions needed; do not invent material business rules.

## Implementation conventions

- Use Laravel, Blade, Livewire, Alpine.js (without loading a duplicate Alpine runtime), Tailwind CSS, Vite, Eloquent, Form Requests, Policies/Gates and Pest or PHPUnit.
- Keep business rules in focused services/actions and keep authorization server-side on every route, query, action, download, and administrative write.
- Prefer explicit types, validated inputs, transactions for multi-record writes, and secure defaults.
- Never commit credentials, local environment files, production records, or secrets in diagnostic output.
- UI work must follow `docs/UI_UX_SPECIFICATION.md` and `docs/DESIGN_SYSTEM.md`; document any change to these contracts.

## Verification

- The user's master prompt explicitly requires phase-gate automated tests and browser verification. Run the relevant checks and report precisely what was and was not exercised.
- Never call a prototype or mock a completed live integration.
- Keep `docs/DEVELOPMENT_PROGRESS.md`, `docs/DECISION_LOG.md`, and relevant architecture/security documents current.
