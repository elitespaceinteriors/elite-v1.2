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
        // The UUID lets a phone resend a line safely; the revision detects changes made elsewhere meanwhile.
        Schema::table('ra_measurements', function (Blueprint $table): void {
            $table->uuid('uuid')->nullable()->unique();
            $table->unsignedInteger('revision')->default(1);
        });
        DB::table('ra_measurements')->whereNull('uuid')->orderBy('id')->select('id')->chunkById(500, function ($lines): void {
            foreach ($lines as $line) DB::table('ra_measurements')->where('id', $line->id)->update(['uuid' => (string) Str::uuid()]);
        });
    }

    public function down(): void
    {
        Schema::table('ra_measurements', function (Blueprint $table): void {
            $table->dropUnique(['uuid']);
            $table->dropColumn(['uuid', 'revision']);
        });
    }
};
