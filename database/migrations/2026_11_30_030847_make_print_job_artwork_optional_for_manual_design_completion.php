<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('print_jobs', function (Blueprint $table): void {
            $table->unsignedBigInteger('artwork_version_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('print_jobs')->whereNull('artwork_version_id')->exists()) {
            throw new RuntimeException('Manual design completion print jobs exist. Link their artwork before reverting this migration.');
        }

        Schema::table('print_jobs', function (Blueprint $table): void {
            $table->unsignedBigInteger('artwork_version_id')->nullable(false)->change();
        });
    }
};
