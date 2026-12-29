# Elite MBOQ Development Handoff

**Updated:** 2026-12-29  
**Purpose:** Give another AI agent the product concept, development constraints, user preferences, historical work context, and current local-run issue without requiring the full chat transcript.

> This is a conversation handoff, not a source-of-truth implementation audit. Before changing code, inspect the current worktree and relevant routes, views, actions, migrations, and tests. Historical requests below do not prove that a feature is implemented or still behaves correctly.

## Product concept

Elite MBOQ is a Laravel application for managing a construction master bill of quantities (MBOQ), reviewed rates, quotations, quotation revisions, and customer purchase orders. Users select catalog items, prepare and revise quotations, export customer documents, record received purchase orders, and reconcile quoted items against the customer PO before internal PO approval.

The workflow reference at repository root, `elite-mboq.md`, describes functional workflows only. It must not be treated as the architecture or database schema authority.

## Binding project instructions

- This is a clean Laravel redevelopment. Work on **Phase 1 only** until the user explicitly approves Phase 2. At the Phase 1 gate, summarize evidence and stop.
- Do not read, import, execute, alter, use as fixtures, or commit `export-data.xlsx` or `export-data.sql`. They are excluded from Git.
- Use synthetic data only. Do not connect to a production database or deploy.
- Record unknown commercial policies as decisions needed. Do not invent material business rules.
- Follow the repository's `AGENTS.md`, `docs/UI_UX_SPECIFICATION.md`, and `docs/DESIGN_SYSTEM.md`. Document changes to UI contracts when needed.
- Use Laravel, Blade, Livewire, Alpine.js without a duplicate Alpine runtime, Tailwind CSS, Vite, Eloquent, Form Requests, Policies/Gates, and Pest or PHPUnit.
- Keep business rules in focused services/actions. Enforce authorization server-side for every route, query, action, download, and administrative write. Validate inputs, use explicit types and transactions for multi-record writes, and keep secure defaults.
- Never expose credentials, environment files, production records, or secrets in diagnostic output.
- The user has explicitly asked for **no CLI requirement for routine hosting updates**: migrations and cache/config/route clearing should not require them to run commands manually. Do not make routine deployment depend on `composer dump-autoload` either. This does not establish that every CLI command is forbidden for development diagnosis.
- Don’t add or run tests unless requested, except where an applicable project gate explicitly requires them. For this handoff task no tests were run.

## Product and UI history

The user has iteratively requested these changes and fixes. Treat them as acceptance context; inspect the current code before deciding what remains open.

### Quotation line editor and catalog

- Make item/specification content easier to edit: place description below the item title, give title plus description substantial table width (initial target about 40%), and show the category as a separate editable field.
- Place category description under the category name. Allow a double-click interaction to edit that description.
- Add placeholders to editable fields and make duplicate/delete action icons smaller and grey.
- Custom columns: remove the inline close icon; use a right-click menu with **Edit column** and **Delete column**. Allow inline column-name edits. Confirm before deleting a column.
- Add useful catalog filters so users can find and add items to a quotation (search, category, unit, rate state were shown in the UI).
- Keep table content from overlapping. A later PO reconciliation request set the item column target to 20%; quotation exports have a separate 40% minimum for Item/specification.

### Quotation category persistence

- The user reported that changing a category in a quotation did not update the underlying MBOQ item (example: CW-151 in QT-26-27-016-R0).
- Verify the intended persistence semantics and existing implementation before changing it. A changed quotation-line category may have different meaning from changing the catalog item's canonical category; do not silently infer a business rule.

### Exports and quotation PDFs

- Draft quotations need a working **Download Draft PDF** action. The user reported that clicking it did nothing.
- Put draft watermark text in front of PDF content and refresh generated quotation PDFs after changes.
- For PDF, Word, and Excel exports: size columns to fit, with Item/specification at least 40% of table width; prevent custom columns from falling outside the page; keep category heading and description together with the category's first items when a page break occurs.
- Export item images as links to the actual image URL, including PDF/Word/Excel outputs.
- Do not claim an export fix is verified without checking generated output.

### Purchase order intake, approval, and reconciliation

- PO receipt belongs in a polished modal from an approved quotation. It captures PO number, PO date, customer document, PO amount, GST percentage (0%, 5%, 18%, 28%, 40%; default 18%), and an Included GST toggle. Show read-only subtotal, GST, and total value.
- Date entry is DD/MM/YYYY, with a visible calendar picker and an IST “today” default. Avoid duplicate date fields/help text. Close the picker on outside click and Escape, and close the modal accessibly.
- Show a file preview/filename and remove action for selected PDF/JPG/PNG. The user explicitly asked to remove AI extraction of PO line items; the uploaded document should simply be stored.
- A reported request failed with Laravel `PostTooLargeException` on `POST /quotations/18/purchase-orders`, about 9.7 MB. The UI copy allowed files “up to 10 MB”. Investigate PHP and web-server request limits as well as application validation; account for multipart overhead. Don’t just raise one layer and assume the issue is permanently solved.
- After receiving a PO, show linked PO number, approval status, and PO value on the quotation. The user reported **Mark PO Received** was missing on an approved quotation and not available under `/admin/roles`; inspect feature gating and role permissions.
- PO record page should show a quoted-vs-PO comparison table, with a 20% item column and no overlap. PO unit is a dropdown. Show line totals and a total line; compare against the customer PO value. Put match/readiness status below the table, with sensible spacing and one-line alignment where possible. Submit for approval should be at the top right near Download.
- The user requested the edit-PO form in a modal using the same UI as the PO receipt modal, with an **Edit PO** button between Download and Submit for approval. Amendment editing/history and other paired sections had width targets around 50%.
- Keep approval state transitions, amount/GST calculations, amendment policy, and permission rules aligned with existing documented/business decisions. Record unknown policy instead of inventing it.

### Internal apps launcher

- Requested an animated launcher icon on hover and removal of prior launcher entries/credit. The only requested destinations were:
  - SiteSnap iOS/web: `https://sitesnap.elitespaceinteriors.com/`
  - SiteSnap APK: `https://sitesnap.elitespaceinteriors.com/Elite-SiteSnap-Android.apk`
- User specifically asked to remove the Icons8 credit. Verify current code before assuming this has been applied.

### Settings and operational errors

- Company address update on `/admin/my-company` reportedly did not persist. Desired text was a multiline Hyderabad address supplied in the original chat. Do not repeat personal/company values in logs; inspect form binding, validation, persistence, and displayed saved state.
- Several pasted errors included malformed UTF-8 and database column errors. Read the relevant local attachment only if the user re-provides it or it is available in the current task context; do not infer an exact cause from the error headline alone.
- Local migration command previously failed with `could not find driver` for MariaDB on port 3307 under one PHP executable. Another PHP executable reported a missing Xdebug DLL but “Nothing to migrate.” That issue is specific to CLI PHP extension/config selection and is separate from the production-hosting update preference.
- The user has repeatedly encountered an HTTP 500 after uploading builds until running composer autoload and Laravel clear commands. Version badge previously remained at 1.3.13; later local browser screenshots showed 1.3.25. Treat build/version/runtime behavior as unverified unless checked in the current environment.

## User collaboration preferences

- Be direct and carry out authorized, reversible work without repeated permission checks.
- For UI requests, inspect the actual screen and implement the complete requested interaction, including ordinary details such as outside-click dismissal, spacing, alignment, responsive behavior, keyboard handling, and validation feedback.
- The user is frustrated by repeated visual regressions and partial fixes. Self-check the changed screen and report precisely what was verified. Do not say “fixed” based only on editing source.
- Keep user-facing updates concise. Avoid repeatedly asking the user to restate details already present in the chat.
- When the user says “create build” or “rebuild,” create the appropriate local build artifact only if that is the active request and project restrictions allow it. No production deploy is authorized by the standing AGENTS.md constraints.

## Current local URL / port work (unresolved)

### User's current goal

Run the local Elite MBOQ application on port 8001 internally, but access it without showing a port as:

`http://local.elitespaceinteriors.com/login`

The user explicitly said “remove port” after clarifying they do not want `http://local.elitespaceinteriors.com:8001/login`.

### What was reported/checked in the previous turn

- `http://127.0.0.1:8001/login` responded with the local Laravel app.
- The hosts file contained `127.0.0.1 local.elitespaceinteriors.com`.
- The local PHP development server was using PHP 8.3.37 and port 8001.
- The active WAMP Apache config is under `C:\wamp64\bin\apache\apache2.4.71\conf`.
- Apache's local port-80 virtual host was changed to proxy to `http://127.0.0.1:8001/`, preserving the original `<Location />` IP allowlist. `mod_proxy` and `mod_proxy_http` were enabled. Apache config syntax check reported `Syntax OK`.
- `.env` `APP_URL` was changed to `http://local.elitespaceinteriors.com`.
- Backups were created next to the Apache configs:
  - `C:\wamp64\bin\apache\apache2.4.71\conf\httpd.conf.20261229-elite-http-no-port.bak`
  - `C:\wamp64\bin\apache\apache2.4.71\conf\extra\httpd-vhosts.conf.20261229-elite-http-no-port.bak`
- The WAMP Apache service was running, but a successful reload was not established. A service restart attempt failed due to access. The latest observed HTTP response at port 80 still redirected to `http://local.elitespaceinteriors.com:8001/login`, which indicates the running Apache/app state had not picked up the intended no-port setup.
- User was asked to restart Wampserver services as Administrator. That restart has not been confirmed in the available context. **Resume by checking the live response first**, then verify Apache proxy and Laravel URL generation. Do not ask them to restart again if they already did.
- A startup VBS entry was found under the user's Windows Startup folder, intended to start Laravel on `127.0.0.1:8001`. Persistence across reboot was not verified.
- HTTPS is a separate unresolved configuration: port 443 was occupied by an Nginx process serving a certificate for `api.whatsapp.webglit.com`; Edge reported a certificate-name mismatch for `local.elitespaceinteriors.com`. WAMP local HTTPS was on 8443. The user’s latest requested scheme is HTTP, so do not change Nginx/443 unless they ask for HTTPS or a separate routing plan is authorized.
- `https://local.elitespaceinteriors.com:8001` is not valid for the plain HTTP Laravel server.

### Next safe actions

1. Re-read current local Apache config and inspect service/process/listener state; do not assume the files still match the prior summary.
2. Request/confirm no additional user input if state is already observable. Check `http://local.elitespaceinteriors.com/login` and whether it redirects or serves Laravel through Apache.
3. If Apache has not reloaded, clearly explain the precise privileged Windows service-restart boundary. Do not switch port 443 or replace another app's Nginx config.
4. Once port 80 proxies correctly, verify Laravel-generated redirects/assets use the no-port URL and that direct 8001 remains an internal backend only.
5. Verify what “always” means in practice: Laravel server starts at user logon (Startup entry) and Apache starts as required. Do not claim reboot persistence until tested.

## Evidence and continuation protocol

- Start each follow-on task by inspecting `AGENTS.md`, relevant docs, git/worktree status, and the current implementation. Avoid using excluded exports.
- Separate **requested**, **implemented**, **locally verified**, **browser verified**, and **deployed** states in reports. The latter is out of scope under current project instructions.
- For feature work, update `docs/DEVELOPMENT_PROGRESS.md`, `docs/DECISION_LOG.md`, and relevant architecture/security/UI docs when implementation changes their status or contract.
- Use synthetic data for development and verification.
- Do not add unrelated work to the currently active local no-port routing task.
