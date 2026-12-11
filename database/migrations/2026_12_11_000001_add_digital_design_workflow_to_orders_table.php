<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->foreignId('digital_designer_assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('digital_design_completed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('digital_designer_assigned_user_id');
            $table->dropColumn('digital_design_completed_at');
        });
    }
};
