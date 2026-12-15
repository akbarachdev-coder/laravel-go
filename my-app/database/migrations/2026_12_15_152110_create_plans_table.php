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
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique(); // free, pro, enterprise
            $table->string('display_name'); // Human-readable name
            $table->text('features')->nullable(); // JSON description of features
            $table->integer('max_monitors'); // Maximum monitors allowed
            $table->integer('check_interval_minutes'); // How often to check (e.g., 60, 300)
            $table->integer('failure_threshold'); // Consecutive failures before DOWN
            $table->integer('max_notifications_per_day')->default(100);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('plans');
    }
};
