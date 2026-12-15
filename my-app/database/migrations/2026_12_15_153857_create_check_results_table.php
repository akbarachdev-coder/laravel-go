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
        Schema::create('check_results', function (Blueprint $table) {
            $table->id();
            $table->char('monitor_id', 36)->index(); // UUID foreign key to monitors table
            $table->char('execution_uuid', 36)->unique(); // Idempotency key - UNIQUE constraint prevents duplicate check results
            $table->integer('http_code'); // HTTP status code from the check
            $table->enum('status', ['UP', 'DOWN', 'DEGRADED']); // Current monitor status
            $table->timestamp('checked_at'); // Actual execution time of the check
            $table->float('response_time_ms')->nullable(); // Response time in milliseconds
            $table->json('redirect_chain')->nullable(); // Redirect chain if any
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('check_results');
    }
};