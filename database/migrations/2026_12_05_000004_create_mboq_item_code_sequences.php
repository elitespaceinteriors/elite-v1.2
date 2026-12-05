<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mboq_item_code_sequences', function (Blueprint $table): void {
            $table->string('prefix', 3)->primary();
            $table->unsignedSmallInteger('next_number')->default(1);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mboq_item_code_sequences');
    }
};
