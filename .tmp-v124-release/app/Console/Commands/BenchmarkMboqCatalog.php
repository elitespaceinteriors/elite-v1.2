<?php

namespace App\Console\Commands;

use App\Models\BillingUnit;
use App\Models\MboqCategory;
use App\Models\MboqItem;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class BenchmarkMboqCatalog extends Command
{
    protected $signature = 'elite:benchmark-catalog {--records=10000 : Synthetic records to create (100-50000)}';
    protected $description = 'Measure local catalog search and pagination against a rolled-back synthetic dataset.';

    public function handle(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->error('This benchmark is available only in local or testing environments.');
            return self::FAILURE;
        }

        $databaseName = (string) DB::connection()->getDatabaseName();
        $workspaceRoot = strtolower(str_replace('\\', '/', (string) realpath(base_path())));
        $databaseDirectory = $databaseName === ':memory:' ? null : realpath(dirname($databaseName));
        $insideWorkspace = $databaseDirectory !== false && $databaseDirectory !== null
            && (strtolower(str_replace('\\', '/', $databaseDirectory)) === $workspaceRoot
                || str_starts_with(strtolower(str_replace('\\', '/', $databaseDirectory)), $workspaceRoot.'/'));
        if (DB::connection()->getDriverName() !== 'sqlite'
            || ($databaseName !== ':memory:' && ! $insideWorkspace)) {
            $this->error('Benchmark requires an isolated SQLite database inside this workspace or an in-memory test database.');
            return self::FAILURE;
        }

        $count = filter_var($this->option('records'), FILTER_VALIDATE_INT);
        if ($count === false || $count < 100 || $count > 50000) {
            $this->error('Choose a record count between 100 and 50000.');
            return self::FAILURE;
        }

        $categoryId = MboqCategory::query()->value('id');
        $unitId = BillingUnit::query()->value('id');
        if (! $categoryId || ! $unitId) {
            $this->error('Seed catalog categories and units first with `php artisan db:seed`.');
            return self::FAILURE;
        }

        $connection = DB::connection();
        $connection->beginTransaction();
        try {
            $started = hrtime(true);
            $now = now();
            for ($offset = 0; $offset < $count; $offset += 500) {
                $batch = [];
                $end = min($offset + 500, $count);
                for ($i = $offset; $i < $end; $i++) {
                    $code = sprintf('BENCH-%08d', $i + 1);
                    $batch[] = [
                        'item_code' => $code,
                        'title' => 'Synthetic benchmark item '.($i + 1),
                        'description' => 'Synthetic performance dataset. No commercial data.',
                        'category_id' => $categoryId,
                        'unit_id' => $unitId,
                        'approval_status' => 'pending',
                        'rate_locked' => false,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
                DB::table('mboq_items')->insert($batch);
            }
            $seedMilliseconds = (hrtime(true) - $started) / 1_000_000;

            $statements = [];
            DB::listen(static function ($query) use (&$statements): void {
                $statements[] = $query->sql;
            });
            $started = hrtime(true);
            $page = MboqItem::query()->active()->with(['category', 'unit'])
                ->where(function ($query): void {
                    $term = '%BENCH-000099%';
                    $query->where('item_code', 'like', $term)
                        ->orWhere('title', 'like', $term)
                        ->orWhere('description', 'like', $term);
                })
                ->orderBy('item_code')->paginate(25);
            $searchMilliseconds = (hrtime(true) - $started) / 1_000_000;

            $this->line(json_encode([
                'environment' => app()->environment(),
                'database_driver' => DB::connection()->getDriverName(),
                'synthetic_records' => $count,
                'search_match_count' => $page->total(),
                'rendered_page_rows' => $page->count(),
                'search_eager_load_query_count' => count($statements),
                'seed_elapsed_ms' => round($seedMilliseconds, 2),
                'search_elapsed_ms' => round($searchMilliseconds, 2),
                'rolled_back' => true,
            ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));

            return self::SUCCESS;
        } catch (\Throwable $exception) {
            report($exception);
            $this->error('Benchmark failed; the synthetic transaction will be rolled back.');
            return self::FAILURE;
        } finally {
            if ($connection->transactionLevel() > 0) {
                $connection->rollBack();
            }
        }
    }
}
