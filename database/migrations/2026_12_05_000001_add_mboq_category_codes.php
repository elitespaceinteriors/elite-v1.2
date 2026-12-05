<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mboq_categories', function (Blueprint $table): void {
            $table->string('code', 40)->nullable()->after('slug');
        });

        $used = [];
        DB::table('mboq_categories')->orderBy('id')->get(['id', 'name', 'slug'])->each(function (object $category) use (&$used): void {
            $base = Str::upper(Str::slug((string) ($category->slug ?: $category->name), '-'));
            if ($base === '') $base = 'CATEGORY';
            $candidate = Str::limit($base, 40, '');
            $suffix = 2;
            while (isset($used[mb_strtoupper($candidate)])) {
                $ending = '-'.$suffix++;
                $candidate = Str::limit($base, 40 - strlen($ending), '').$ending;
            }
            $used[mb_strtoupper($candidate)] = true;
            DB::table('mboq_categories')->where('id', $category->id)->update(['code' => $candidate]);
        });

        Schema::table('mboq_categories', function (Blueprint $table): void {
            $table->unique('code', 'mboq_categories_code_unique');
        });
    }

    public function down(): void
    {
        Schema::table('mboq_categories', function (Blueprint $table): void {
            $table->dropUnique('mboq_categories_code_unique');
            $table->dropColumn('code');
        });
    }
};
