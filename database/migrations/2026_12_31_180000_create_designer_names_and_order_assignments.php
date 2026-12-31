<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('designer_names', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->foreignId('designer_name_id')->nullable()->constrained('designer_names')->nullOnDelete();
            $table->timestamp('designer_claimed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('designer_name_id');
            $table->dropColumn('designer_claimed_at');
        });

        Schema::dropIfExists('designer_names');
    }
};
