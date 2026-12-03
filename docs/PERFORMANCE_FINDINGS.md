# Performance findings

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

Catalog results are server-paginated (10–100 rows per page) and eager-load category and unit. Search checks code/title/description with a substring pattern. The database has category/unit/approval and code/title indexes; a leading-wildcard description search may still scan rows. Before launch, benchmark a realistic MySQL/MariaDB dataset, inspect query plans, and decide whether full-text search is appropriate for description searches.

Quotation lines are capped at 500 per draft, with calculations performed on exact decimal strings. No multi-user load, long-quotation PDF, 10,000-quotation register, or hosting-resource benchmark has been run yet. Record those results from the target-class environment before setting capacity claims.
