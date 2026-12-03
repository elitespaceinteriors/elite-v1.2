<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BenchmarkMboqCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_catalog_benchmark_uses_synthetic_rows_and_rolls_them_back(): void
    {
        $this->artisan('elite:benchmark-catalog', ['--records' => 100])
            ->expectsOutputToContain('"synthetic_records": 100')
            ->expectsOutputToContain('"search_eager_load_query_count"')
            ->assertExitCode(0);

        $this->assertSame(0, DB::table('mboq_items')->where('item_code', 'like', 'BENCH-%')->count());
    }
}
