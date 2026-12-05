# Performance findings

## Authorization and dashboard improvements

The users/permissions screen previously issued eight SQL statements for each permission explanation. Sidebar and action gates added further repeated queries. Across the 36-permission registry, an isolated synthetic SQLite comparison of the old resolver (checkpoint `7d97cb9`) against the optimized resolver measured:

| Permission explanation grid | Before | After |
|---|---:|---:|
| SQL statements | 288 | 4 |
| Local elapsed time | 35.86 ms | 3.79 ms |

These are one-run local query timings, not a production/browser latency claim. Avoiding 284 database round trips is especially relevant when the app and database are in different regions. The durable regression test requires four queries for all permission explanations plus repeated gates.

The resolver now holds a snapshot only in a request-scoped service, keyed by the actual user model instance. It does not cache authorization across requests or in Redis. Administrative role, account-state and override writes invalidate all current snapshots. Approval status and the permission catalog remain checked on every decision. Tests cover deny precedence, protected recovery permissions, invalidation after revocation and denial for pending/disabled accounts.

Dashboard catalog totals now use one aggregate query rather than three count queries; quotation status totals use one grouped query rather than five. Repeated table-existence probes were removed from the migrated application dashboard. Unauthorized catalog/quotation counts are neither queried nor exposed. Tenant/owner scoping remains on quotation, draft, purchase-order and activity queries. The new dashboard authorization regression test passed together with the resolver tests (9 tests, 25 assertions).

The final combined suite passed after installer hardening and the quotation editor action fix (73 tests, 305 assertions). This includes authorization resolver, dashboard and quotation commit regression coverage.

## Local synthetic catalog benchmark

Measured on 3 December 2026 with `php artisan elite:benchmark-catalog --records=10000`. The command is restricted to local/testing and an in-workspace or in-memory SQLite database. It inserts only `BENCH-*` synthetic items in a transaction and rolls the transaction back after the measurement.

| Metric | Observed |
|---|---:|
| Synthetic catalog rows | 10,000 |
| Synthetic insert elapsed time | 131.25 ms |
| Substring-search matches | 100 |
| Rows loaded for one page | 25 |
| Search plus eager-load SQL statements | 4 |
| Search/pagination elapsed time | 7.66 ms |
| Synthetic rows left after run | 0 (transaction rolled back) |

The four statements are the pagination count, current-page query, and category/unit eager-load queries. This is a local SQLite observation, not a MySQL/MariaDB, shared-hosting, concurrent-user, or production performance claim. The benchmark does not render a browser response or exercise concurrent edits.

## Query design and remaining measurements

## Edit form metadata request cache (5 December 2026)

Local MariaDB/Livewire profiling of the MBOQ item details flow showed the view and save were quick on localhost, but the edit save issued 53 SQL statements (~131.7 ms total; ~49.4 ms SQL time). Repeated application-module schema and row lookups accounted for 12 schema probes and 12 lookups for the same `mboq_items` metadata during the profiled lifecycle. This was a round-trip amplification risk on hosted deployments where the application and database are separated.

`ModuleConfigurationService` is now request-scoped and memoizes the `application_modules` table check and per-module row. Form display, custom-field validation, and required-field checks share the same loaded configuration for the duration of one request. Admin updates replace the cached row immediately; a later HTTP/Livewire request resolves fresh state. This cache is request-local and is not an authorization cache or a cross-request shared cache.

The change does not alter SQL work for the item/rate-history graph, database network distance, hosting CPU, or concurrent-user load. Re-run a realistic MariaDB production-class benchmark and inspect query plans before making a production capacity claim. Browser automation was unable to obtain a local tab response during this diagnosis, so browser responsiveness after this optimization remains to be confirmed.

Catalog results are server-paginated (10–100 rows per page) and eager-load category and unit. Search checks code/title/description with a substring pattern. The database has category/unit/approval and code/title indexes; a leading-wildcard description search may still scan rows. Before launch, benchmark a realistic MySQL/MariaDB dataset, inspect query plans, and decide whether full-text search is appropriate for description searches.

Quotation lines are capped at 500 per draft, with calculations performed on exact decimal strings. No multi-user load, long-quotation PDF, 10,000-quotation register, or hosting-resource benchmark has been run yet. Record those results from the target-class environment before setting capacity claims.
