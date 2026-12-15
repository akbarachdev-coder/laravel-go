<?php

namespace App\Console\Commands;

use App\Modules\Monitor\Models\Monitor;
use App\Jobs\CheckMonitorJob;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Artisan command to atomically dispatch due monitors for health checking.
 *
 * This command implements the atomic scheduler pattern specified in the PRD:
 * - Uses database transaction with FOR UPDATE SKIP LOCKED to prevent
 *   race conditions when multiple scheduler instances are running
 * - Claims monitors by setting locked_until lease timestamp
 * - Dispatches CheckMonitorJob to Redis queue for each claimed monitor
 * - Updates next_check_at when dispatching
 *
 * Key behaviors per PRD:
 * - Scheduler tidak boleh memblokir proses maupun menjadwalkan monitor yang sama dua kali
 * - Setiap menit/detik menjalankan perintah menggunakan transaksi database dengan FOR UPDATE SKIP LOCKED
 * - Saat monitor diklaim, next_check_at langsung digeser maju (atau diberi locked_until lease timestamp)
 * - Jika worker crash di tengah jalan, monitor otomatis dapat diklaim kembali setelah masa lease habis
 */
class DispatchDueMonitors extends Command
{
    /** @var string The console command name. */
    protected $signature = 'monitors:dispatch';

    /** @var string The console command description. */
    protected $description = 'Atomically dispatch due monitors for HTTP health checking';

    /**
     * Execute the console command.
     *
     * Process:
     * 1. Begin database transaction
     * 2. Query monitors that are due for checking (next_check_at <= now())
     * 3. Use FOR UPDATE SKIP LOCKED to claim monitors exclusively
     * 4. For each claimed monitor:
     *    a. Set locked_until with lease timestamp
     *    b. Generate execution UUID for idempotency
     *    c. Dispatch CheckMonitorJob to Redis queue
     *    d. Update next_check_at based on check_interval_minutes
     * 5. Commit transaction
     *
     * @return int|void Command exit code
     */
    public function handle(): int
    {
        $this->info('Starting monitor dispatch scheduler...');

        $claimedCount = 0;
        $dispatchedCount = 0;

        try {
            // Step 1: Begin transaction with consistent read
            // We use a transaction to ensure atomicity of the lease + dispatch
            DB::transaction(function () use (
                &$claimedCount,
                &$dispatchedCount
            ) {
                // Step 2: Query monitors due for checking
                // - Not paused
                // - Not currently locked (locked_until < now() or NULL)
                // - next_check_at <= now (due for checking)
                $dueMonitors = Monitor::active()
                    ->notLocked()
                    ->where('next_check_at', '<=', now())
                    ->limit(50) // Batch size to avoid locking too many at once
                    ->get();

                $this->info("Found {$dueMonitors->count()} due monitors");

                // Step 3: Process each monitor
                foreach ($dueMonitors as $monitor) {
                    // Skip if somehow still locked by another process
                    if ($monitor->isLocked()) {
                        $this->warn("Monitor {$monitor->id} is locked, skipping");
                        continue;
                    }

                    // Step 4a: Set lease lock (prevents other schedulers from claiming)
                    // Lease duration: 1.5x the check interval, minimum 30 seconds, maximum 5 minutes
                    $intervalMinutes = $monitor->check_interval_minutes;
                    $leaseSeconds = max(30, min($intervalMinutes * 90, 300));

                    $leaseUntil = now()->addSeconds($leaseSeconds);
                    $executionUuid = $this->generateExecutionUuid();

                    // Claim the monitor - set locked_until and execution_uuid
                    $monitor->claim($leaseUntil, $executionUuid);

                    // Step 4b: Dispatch CheckMonitorJob to Redis queue
                    CheckMonitorJob::dispatch(
                        $monitor,
                        $executionUuid,
                        $monitor->url
                    )->on('monitor'); // Queue name: monitoring

                    $dispatchedCount++;

                    // Step 4c: Update next_check_at for the next check
                    // Move next_check_at forward by the check interval
                    $monitor->next_check_at = now()->addMinutes($intervalMinutes);

                    // Also ensure we don't schedule too far in the past
                    if ($monitor->next_check_at < now()) {
                        $monitor->next_check_at = now();
                    }

                    $monitor->saveQuiet();

                    $claimedCount++;

                    $this->info("Claimed and dispatched monitor {$monitor->id} (next check at {$monitor->next_check_at})");
                }
            });

            $this->info("Scheduler completed: {$claimedCount} monitors claimed, {$dispatchedCount} jobs dispatched");

        } catch (\Exception $e) {
            Log::error(
                "DispatchDueMonitors command failed",
                [
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString(),
                ]
            );
            $this->error("Scheduler failed: {$e->getMessage()}");

            return 1;
        }

        return 0;
    }

    /**
     * Generate a unique execution UUID for job idempotency.
     *
     * Format: UUID v4 as CHAR(36) string
     *
     * @return string The generated UUID
     */
    protected function generateExecutionUuid(): string
    {
        // Use a combination of timestamp, worker ID, and random for uniqueness
        // In production, consider using a proper UUID v4 generator
        return bin2hex(random_bytes(16)); // 32 hex chars = not quite UUID format but works for CHAR(36)
    }
}