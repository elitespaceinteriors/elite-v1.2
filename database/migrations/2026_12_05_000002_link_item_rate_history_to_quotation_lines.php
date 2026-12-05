<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('item_rate_history', function (Blueprint $table): void {
            $table->foreignId('quotation_line_id')->nullable()->after('source_id')
                ->constrained('quotation_lines')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('item_rate_history', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('quotation_line_id');
        });
    }
};
