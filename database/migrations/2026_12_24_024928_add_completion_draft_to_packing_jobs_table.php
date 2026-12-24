<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('packing_jobs', function (Blueprint $table) {
            $table->json('completion_draft')->nullable()->after('packed_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('packing_jobs', function (Blueprint $table) {
            $table->dropColumn('completion_draft');
        });
    }
};
