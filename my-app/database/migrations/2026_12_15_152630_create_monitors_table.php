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
        Schema::create('monitors', function (Blueprint $table) {
            $table->uuid('id')->unique(); // UUID as primary identifier
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('plan_type')->default('free');
            $table->string('name')->notNull();
            $table->text('url')->notNull();
            $table->integer('check_interval_minutes')->default(60);
            $table->smallInteger('failure_threshold')->default(3);
            $table->integer('consecutive_failures')->default(0);
            $table->enum('status', ['UP', 'DOWN', 'DEGRADED'])->default('UP');
            $table->timestamp('last_checked_at')->nullable();
            $table->timestamp('next_check_at')->nullable();
            $table->timestamp('last_status_changed_at')->nullable();
            $table->timestamp('locked_until')->nullable(); // For scheduler/lease locking
            $table->char('execution_uuid', 36)->nullable()->unique(); // Idempotency key
            $table->boolean('is_paused')->default(false);
            $table->timestamps();

            // Index for scheduler: query monitors by status and next_check_at
            $table->index(['status', 'next_check_at'], 'idx_monitors_status_next_check');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('monitors');
    }
};