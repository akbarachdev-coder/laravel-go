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
        Schema::create('incidents', function (Blueprint $table) {
            $table->id();
            $table->char('monitor_id', 36)->index(); // UUID foreign key to monitors table
            $table->enum('status', ['OPEN', 'RESOLVED']); // Incident status
            $table->string('title'); // Human-readable incident title
            $table->text('description')->nullable(); // Incident description
            $table->string('monitor_url'); // URL being monitored when incident occurred
            $table->timestamp('detected_at'); // When incident was detected
            $table->timestamp('resolved_at')->nullable(); // When incident was resolved
            $table->integer('duration_seconds')->nullable(); // Duration in seconds
            $table->string('duration_formatted')->nullable(); // Human-readable duration

            // Virtual generated column for preventing duplicate open incidents per monitor
            // MySQL 8.0+ doesn't support partial indexes, so we use a virtual generated column
            // with UNIQUE constraint. NULL values are ignored by MySQL's unique index,
            // allowing only one OPEN incident per monitor_id.
            $table->char('active_monitor_id', 36)
                  ->generatedAlwaysAs('(IF(status = "OPEN", monitor_id, NULL))', 'virtual');

            // Unique index to prevent multiple OPEN incidents per monitor
            $table->unique('active_monitor_id', 'incidents_one_open_per_monitor_idx');

            // Index for common queries
            $table->index(['monitor_id', 'status'], 'idx_incidents_monitor_status');
            $table->index('detected_at', 'idx_incidents_detected_at');

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('incidents');
    }
};