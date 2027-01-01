<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->boolean('has_second_couple')->default(false);
        });

        Schema::table('order_couples', function (Blueprint $table): void {
            $table->text('additional_note')->nullable();
        });

        Schema::table('order_parents', function (Blueprint $table): void {
            $table->string('second_father_name')->nullable();
            $table->string('second_mother_name')->nullable();
            $table->text('additional_note')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('order_parents', function (Blueprint $table): void {
            $table->dropColumn(['second_father_name', 'second_mother_name', 'additional_note']);
        });

        Schema::table('order_couples', function (Blueprint $table): void {
            $table->dropColumn('additional_note');
        });

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn('has_second_couple');
        });
    }
};
