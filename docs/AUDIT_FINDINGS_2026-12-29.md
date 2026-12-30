# Application audit & end-to-end test report — 2026-12-29

**Scope:** full audit of the existing Elite MBOQ application (v1.3.30), end-to-end run of the automated suite, and a targeted hunt for loop-class bugs and missing/dangling references. Synthetic data only; no production DB, no deployment.

**Environment:** PHP 8.3.36 CLI, in-memory SQLite test DB (per `phpunit.xml`), array cache/session, sync queue.

---

## 1. End-to-end test run

`php artisan test` → **155 tests, 129 passed, 26 red (13 failures + 13 errors), 619 assertions, ~98 s.**

The progress log already noted "existing precision/redirect failures." I classified all 26. **The overwhelming majority are test drift, not product bugs:**

| Cluster | Count | Classification | Why |
|---|---|---|---|
| "field must have 0-2 decimal places" (QuotationWorkflow commit/revision/PO tests) | ~13 | **Test drift** | The test fixtures (`commitDraft()` helper) build 4-decimal values (`'18.0000'`, `'1.0000'`, `'100.0000'`). The current, correct 0-2-decimal validation rejects them. Product is right; fixtures are stale. |
| `Undefined variable $export` (QuotationPdfRenderingTest) | 2 | **Test drift** | The test renders `view('quotations.pdf', ['revision' => …])` without `export`; the real controllers/service always pass `export`. |
| CSV transfer 403s (CsvTransferTest) | 5 | **Test drift** | Tests grant permission keys that don't satisfy the routes' real gates (`mboq.items.view/create`, `clients.view/manage`, and the `data.import`/`data.export` composite). Admin paths pass. Gating is coherent (see §3). |
| Catalog rate assert format / "sent for review" copy | 2 | **Test drift** | `assertDatabaseHas` compares `"23.4500"` vs `23.45` and date vs datetime; and a changed toast string. Data is correct. |
| `test_...numeric_inputs_are_hydrated_to_two_decimal_places` | 1 | **Product bug (real)** | See §7.1. `QuotationEditor::normalizeDecimalPayload()` used `foreach ($this->payload['lines'] ?? [] as &$line)` — the `?? []` hands the by-reference loop a throwaway copy, so quantity/rate were **never** normalized server-side. The test was correct; the product was silently skipping line normalization. |
| Redirect-missing (autosave/client-create) + builtin-fields subject | 3 | **Test drift** | These predate the `completionMode` + submit-confirmation refactor: they call `saveQuotation` expecting an immediate commit+redirect, but the shipped UI is Save-Draft vs. Submit-for-Review → `confirmSubmitQuotation`. Updated to the real two-step flow. |

**Recommendation (done):** fixtures refreshed and the two real product bugs fixed — see §7. Suite is now **155/155 green**.

**Test-coverage gap (root cause of §4):** no feature test renders the authenticated nav layout (`layouts/app.blade.php`) as a user holding `quotations.create` / `purchase_orders.view` / `administration.system.manage`. That is exactly why the §4 bugs shipped undetected.

---

## 2. Loop-class audit — **no infinite/unbounded loops found**

- **No** `while(true)` / `for(;;)` / `goto` in PHP.
- **Three `MutationObserver`s, all re-entrancy-safe:**
  - `feedback-toasts.js` — skips nodes inside `#application-toasts`, so appending a toast can't retrigger toast creation (the v1.2.9 recursion fix holds).
  - `decimal-inputs.js` — writes the `.value` **property**, not the `value` **attribute** its observer watches, so normalize never retriggers the observer; and it only re-dispatches `input` when the value actually changed, so Livewire morph passes converge after one round.
  - `table-resizing.js` — guarded by `dataset.columnsReady` + `resizeColumnCount`; re-entry on an already-initialized table is a no-op, so its own DOM writes don't cause unbounded re-insertion of the controls bar.
- **PHP loops all bounded:** catalog item-code generator (`$number++`, returns `null`/throws past `ZZZ`), quotation-number `do-while` (`$numberValue++` each pass), CSV `fgetcsv` (EOF), SMTP multiline reader (socket). 
- **Release upgrade runner** (`bootstrap/prepare-release-upgrade.php`): version-gated (skips once `release-upgrade-version` matches `VERSION.txt`) and `flock(LOCK_EX)`-serialized, so no double-migration and no infinite loop. **Noted risk (not a loop):** a *persistently failing* migration is re-attempted on **every request**, re-deleting the config cache and re-clearing caches each time — the whole site degrades until the migration is fixed. Consider a bounded attempt counter / backoff.

---

## 3. Authorization wiring — clean

- All **37** abilities used in `can:` middleware, `@can`, `Gate::authorize`, and `->can()` resolve to a definition — either a `Gate::define` (incl. composites `administration.users-or-permissions.manage`, `administration.data.manage`, `mboq.catalog_reference.access`, `module-configuration.manage`, `quotations.access-register`) or a `PermissionCatalog` key. **No dangling abilities.**

---

## 4. Missing-reference audit — **3 critical broken links found and FIXED**

Scanned every `route()`, `view()`/`loadView()`, `@include`/`@extends`/`@each` target.

- **Views:** all 38 static view references resolve to a file. ✓
- **Routes:** 3 `route()` calls in `layouts/app.blade.php` pointed at **names that no longer exist** (renamed in earlier releases, nav never updated). Each sits behind a `@can`, with **no `Route::has` guard**, so `route()` throws `RouteNotFoundException` → **HTTP 500 for the entire authenticated workspace** for any user holding that permission (confirmed empirically via `route()` resolution):

  | Broken call | Resolves now to | Blast radius |
  |---|---|---|
  | `route('quotations.prepare')` | `route('quotations.create')` | anyone with `quotations.create` (quotation preparers) |
  | `route('purchase-orders')` | `route('purchase-orders.index')` | anyone with `purchase_orders.view` |
  | `route('admin.settings')` | `route('admin.operations.settings')` | anyone with `administration.system.manage` (admins/super-admins) |

  **Fixed** in `resources/views/layouts/app.blade.php` (link `href` + matching `routeIs()` active-state), view cache rebuilt; the re-scan shows no remaining unregistered `route()` names except `register`, which is correctly guarded by `@if(Route::has('register'))` (vestigial starter markup, harmless).

---

## 5. Not exhaustively verified (honest limits)

- **Browser end-to-end click-through was not run.** It needs the local MariaDB + dev server + Entra/local-admin auth; the route fix is proven by `route()` resolution and a clean `view:cache`, but a live authenticated page load of the nav was not performed. Recommended as the next check now that the nav links resolve.
- **Livewire `wire:click`/`wire:model` → component method/property existence** was not statically proven for every binding (no reliable static tool); core flows are covered by the passing feature tests.
- **Permission catalog → seeder parity** (every catalog permission actually inserted on upgrade) was not re-verified here; it was a real bug class before (v1.3.5). Worth a dedicated check.

---

## 6. Summary

- **Loops:** none. All observers guarded, all loops bounded. One cross-request retry *degradation* risk in the upgrade runner (not a loop).
- **Missing points:** 3 app-breaking broken nav routes — **fixed**; all abilities and static views resolve.
- **Tests:** after the refresh (§7), **155/155 green, 795 assertions, ~40 s.** 24 of the 26 red were stale fixtures; **2 were genuine product bugs the fixtures had been masking.**
- **Biggest latent risk surfaced:** the test suite doesn't render the privileged nav layout, which is how the 500-level route bugs went unnoticed.

## 7. Fixture refresh (follow-up pass)

Classified each of the 26 red before touching it — genuine fixture drift (update the test) vs. a real behaviour gap (fix the product, never weaken the assertion). Result: **155/155 green.**

### 7.1 Real product bugs found and fixed (2)
1. **Server-side line decimals were never normalized.** `app/Livewire/QuotationEditor.php` — `normalizeDecimalPayload()` iterated `$this->payload['lines'] ?? []` by reference. `??` yields a copy, not an lvalue, so every `quantity`/`selling_rate` write was discarded; only `tax_percent` (a direct assignment) normalized. Legacy 4-dp drafts therefore reached validation unnormalized. Fixed by iterating the real array (guarded for the unset/non-array case). This repaired the hydrate test and the set→save tests honestly.
2. **MBOQ items sample template wasn't importable by the app's own rule.** `app/Http/Controllers/CsvTransferController.php::itemsSample()` emitted an example `proposed_rate` of `1250.0000` (4 dp), which the import's `decimal:0,2` rule rejects — a rate-editor who downloaded the sample and re-imported it hit a validation error on the example row. Changed to `1250.00`.

### 7.2 Fixture drift corrected (tests only)
- **4-dp payloads → 2 dp** in the direct-service paths (`commitDraft()` helper, locked-rate test, the items-CSV test rows). Model `historical_rate`/`new_rate` columns (`decimal:4`) were left alone.
- **PDF tests:** pass `export` (built via `QuotationExportPresenter::present()`) to the view/`Pdf::loadView`; corrected the repeated-header CSS needle to match the blade (`table-header-group;`).
- **CSV permission grants:** every CsvTransfer route requires `data.import`/`data.export` **and** the module permission; added the missing `data.*` keys to the scoped-permission tests.
- **Catalog:** `effective_date` is a `date` cast stored by Laravel as `… 00:00:00`, so the raw `assertDatabaseHas` string was aligned; the initial-rate test used a 4-dp `initial_rate`.
- **Submit flow (3 tests):** routed through the shipped `completionMode='completed'` → `saveQuotation` → `confirmSubmitQuotation` two-step, instead of the pre-refactor single-call commit.
- **PO workflow (1 test):** added the `po_value` + `saveLineReconciliation` (unit/qty/rate) step the PO-submit validation now requires before `transition('submit')`.
