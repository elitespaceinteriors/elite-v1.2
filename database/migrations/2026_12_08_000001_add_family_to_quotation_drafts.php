<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotation_drafts', function (Blueprint $table): void {
            $table->foreignId('quotation_family_id')->nullable()->after('source_revision_id')
                ->constrained('quotation_families')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('quotation_drafts', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('quotation_family_id');
        });
    }
};
