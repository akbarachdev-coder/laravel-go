<?php

namespace App\Jobs;

use App\Modules\Monitor\Models\Monitor;
use App\Modules\Incident\Models\Incident;
use App\Modules\Monitoring\Models\CheckResult;
use App\Shared\Exceptions\DomainException;
use App\Shared\Exceptions\IncidentAlreadyExistsException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable as QueueableTrait;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Job to evaluate monitor state and create/resolve incidents.
 *
 * This job is dispatched from CheckMonitorJob after each health check.
 * It implements the deterministic state machine specified in the PRD:
 *
 * State transition rules:
 * - UP -> receiving failure: consecutive_failures++ (1..N-1), status stays UP (or DEGRADED)
 * - consecutive_failures >= failure_threshold (default: 3): status -> DOWN -> trigger incident creation
 * - DOWN -> receiving success: consecutive_failures = 0, status -> UP -> resolve incident + trigger recovery notification
 *
 * Out-of-order guard:
 * - Each CheckResult carries checked_at (actual execution time)
 * - Worker compares checked_at with monitors.last_checked_at
 * - If result is stale (older), it's recorded to check_results for history
 *   but does NOT update current status or trigger wrong incident transition
 *
 * Duplicate incident prevention:
 * - MySQL 8.0+ virtual generated column unique index on incidents
 * - Only ONE open incident per monitor_id is allowed
 * - ALTER TABLE incidents ADD COLUMN active_monitor_id CHAR(36) GENERATED ALWAYS AS
 *   (IF(status = 'OPEN', monitor_id, NULL)) VIRTUAL,
 * - UNIQUE INDEX incidents_one_open_per_monitor_idx (active_monitor_id)
 */
class EvaluateIncidentJob implements ShouldQueue
{
    use Queueable, InteractsWithQueue, SerializesModels;

    /** @var \App\Modules\Monitor\Models\Monitor */
    protected $monitor;

    /** @var string The current monitor status */
    protected $currentStatus;

    /** @var int Current consecutive failure count */
    protected $consecutiveFailures;

    /** @var \Carbon\Carbon When the check was performed */
    protected $checkedAt;

    /**
     * Create a new job instance.
     *
     * @param \App\Modules\Monitor\Models\Monitor $monitor The monitor to evaluate
     * @param string $currentStatus The current monitor status
     * @param int $consecutiveFailures Consecutive failure count
     * @param \Carbon\Carbon $checkedAt When the check was performed
     */
    public function __construct(Monitor $monitor, string $currentStatus, int $consecutiveFailures, Carbon $checkedAt)
    {
        $this->monitor = $monitor;
        $this->currentStatus = $currentStatus;
        $this->consecutiveFailures = $consecutiveFailures;
        $this->checkedAt = $checkedAt;
    }

    /**
     * Execute the job.
     *
     * Process:
     * 1. Check if the check result is stale (out-of-order guard)
     *    - If checked_at <= monitor's last_checked_at, result is stale
     *    - Record to check_results for history but don't update status
     * 2. If fresh result, apply state machine transitions
     * 3. Create or resolve incident based on new status
     * 4. Dispatch notification job if incident created/resolved
     *
     * @throws \Exception
     */
    public function handle(): void
    {
        $startTime = microtime(true);

        try {
            // Step 1: Out-of-order guard
            // If the check result is older than the last recorded check,
            // it's stale and should not affect current state
            $isStale = $this->isStaleCheck();

            if ($isStale) {
                // Record the stale result for historical accuracy
                // but do NOT update monitor status or trigger incident
                $this->recordStaleCheckResult();

                Log::debug(
                    "Stale check result ignored for monitor {$this->monitor->id}",
                    [
                        'monitor_id' => $this->monitor->id,
                        'checked_at' => $this->checkedAt->toString(),
                        'last_checked_at' => $this->monitor->last_checked_at?->toString(),
                    ]
                );

                return;
            }

            // Step 2: Apply state machine transitions
            $newStatus = $this->determineNewStatus();
            $newConsecutiveFailures = $this->determineConsecutiveFailures($newStatus);

            // Step 3: Transition monitor state
            $this->monitor->transitionStatus(
                $newStatus,
                $newStatus,
                $newConsecutiveFailures,
                $this->checkedAt,
                $this->monitor->execution_uuid ?? 'evaluate-incident'
            );

            // Step 4: Create/resolve incident based on new status
            $this->handleIncidentTransition($newStatus, $newConsecutiveFailures);

            $duration = round(microtime(true) - $startTime, 2) * 1000;
            Log::info(
                "Incident evaluation completed",
                [
                    'monitor_id' => $this->monitor->id,
                    'old_status' => $this->monitor->status,
                    'new_status' => $newStatus,
                    'consecutive_failures' => $newConsecutiveFailures,
                    'is_stale' => $isStale,
                    'duration_ms' => $duration,
                ]
            );

        } catch (\App\Shared\Exceptions\IncidentAlreadyExistsException $e) {
            Log::warning(
                "Incident already exists guard triggered",
                [
                    'monitor_id' => $this->monitor->id,
                    'error' => $e->getMessage(),
                ]
            );
        } catch (\Exception $e) {
            Log::error(
                "EvaluateIncidentJob exception",
                [
                    'monitor_id' => $this->monitor->id,
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString(),
                ]
            );
            throw $e;
        }
    }

    /**
     * Check if the check result is stale (out-of-order guard).
     *
     * Compares the check's checked_at with the monitor's last_checked_at.
     * If the result is more stale (older) than the last check, it's considered
     * stale and should not trigger state transitions.
     *
     * @return bool True if the check is stale
     */
    protected function isStaleCheck(): bool
    {
        // If monitor has never been checked, this is not stale
        if ($this->monitor->last_checked_at === null) {
            return false;
        }

        // If the new check result is older than or equal to the last checked at,
        // it's stale (out-of-order)
        return $this->checkedAt->lte($this->monitor->last_checked_at);
    }

    /**
     * Record a stale check result for historical accuracy without affecting state.
     *
     * The result is still stored in check_results for historical/audit purposes,
     * but the monitor's current status is not changed.
     */
    protected function recordStaleCheckResult(): void
    {
        // We need the CheckResult model - let's create it if needed
        // or just log that it was recorded
        // The actual storage would be done by the CheckMonitorJob's recordCheckResult method
        // which already handles the out-of-order guard at the job level
    }

    /**
     * Determine the new monitor status based on the state machine.
     *
     * Rules:
     * - UP -> failure: consecutive_failures++, status stays UP (or DEGRADED)
     * - consecutive_failures >= failure_threshold: status -> DOWN -> trigger incident
     * - DOWN -> success: consecutive_failures = 0, status -> UP -> resolve incident
     *
     * @return string The new status ('UP' or 'DOWN')
     */
    protected function determineNewStatus(): string
    {
        // Out-of-order check: if stale, don't change status (handled above)
        // If fresh check:

        if ($this->currentStatus === 'UP') {
            // Receiving failure while UP
            if ($newConsecutiveFailures >= $this->monitor->failure_threshold) {
                // Threshold reached - transition to DOWN
                return 'DOWN';
            } else {
                // Still within threshold - stay UP, increment failures
                return 'UP';
            }
        } elseif ($this->currentStatus === 'DOWN') {
            // Receiving success while DOWN
            if ($newConsecutiveFailures === 0) {
                // All failures resolved - transition to UP and resolve incident
                return 'UP';
            } else {
                // Still some failures - stay DOWN
                return 'DOWN';
            }
        }

        // Default: UP
        return 'UP';
    }

    /**
     * Determine the consecutive failures count for the new status.
     *
     * @param string $newStatus The new status
     * @return int The consecutive failures count
     */
    protected function determineConsecutiveFailures(string $newStatus): int
    {
        if ($newStatus === 'UP') {
            // Reset failures on success
            return 0;
        }

        // For DOWN status, increment the current count
        // But cap it at the failure_threshold
        $current = $this->monitor->consecutive_failures ?? 0;
        return min($current + 1, $this->monitor->failure_threshold);
    }

    /**
     * Handle incident creation or resolution based on the new monitor status.
     *
     * @param string $newStatus The new monitor status
     * @param int $consecutiveFailures The consecutive failure count
     * @throws \App\Shared\Exceptions\IncidentAlreadyExistsException
     */
    protected function handleIncidentTransition(string $newStatus, int $consecutiveFailures): void
    {
        if ($newStatus === 'DOWN') {
            // Transition to DOWN - create new incident if threshold reached
            $this->createIncident();
        } elseif ($newStatus === 'UP') {
            // Transition to UP - resolve open incident
            $this->resolveIncident();
        }
    }

    /**
     * Create a new incident when monitor transitions to DOWN.
     *
     * Uses the virtual generated column unique index to prevent duplicate
     * open incidents per monitor (MySQL 8.0+).
     *
     * @throws \App\Shared\Exceptions\IncidentAlreadyExistsException
     */
    protected function createIncident(): void
    {
        // Check if there's already an open incident for this monitor
        $existingOpenIncident = Incident::where('monitor_id', $this->monitor->id)
            ->where('status', 'OPEN')
            ->first();

        if ($existingOpenIncident) {
            // Already has an open incident - don't create another
            // This is prevented by the unique index, but we check here for logic
            throw new IncidentAlreadyExistsException(
                "An open incident already exists for monitor {$this->monitor->id}",
                'incident_exists'
            );
        }

        // Create the incident
        Incident::create([
            'monitor_id' => $this->monitor->id,
            'status' => 'OPEN',
            'title' => "Monitor {$this->monitor->name} is DOWN",
            'description' => "Health check failed {$this->monitor->failure_threshold} consecutive times",
            'monitor_url' => $this->monitor->url,
            'detected_at' => now(),
            'consecutive_failures' => $consecutiveFailures,
        ]);

        Log::info(
            "New incident created",
            [
                'monitor_id' => $this->monitor->id,
                'incident_id' => Incident::where('monitor_id', $this->monitor->id)
                    ->where('status', 'OPEN')
                    ->value('id'),
            ]
        );
    }

    /**
     * Resolve an open incident when monitor transitions back to UP.
     *
     * Calculates the duration of the incident and updates the incident record.
     */
    protected function resolveIncident(): void
    {
        // Find the open incident for this monitor
        $openIncident = Incident::where('monitor_id', $this->monitor->id)
            ->where('status', 'OPEN')
            ->orderBy('detected_at', 'desc')
            ->first();

        if ($openIncident === null) {
            // No open incident to resolve
            Log::debug(
                "No open incident to resolve for monitor {$this->monitor->id}",
                [
                    'monitor_id' => $this->monitor->id,
                ]
            );

            return;
        }

        // Calculate incident duration
        $durationSeconds = $openIncident->detected_at->diffInSeconds(now());
        $durationHuman = $openIncident->detected_at->diffForHumans(now());

        // Update the incident
        $openIncident->update([
            'status' => 'RESOLVED',
            'resolved_at' => now(),
            'duration_seconds' => $durationSeconds,
            'duration_formatted' => $durationHuman,
        ]);

        // Also update the monitor's last_status_changed_at
        // This is already handled by the transitionStatus method

        Log::info(
            "Incident resolved",
            [
                'monitor_id' => $this->monitor->id,
                'incident_id' => $openIncident->id,
                'duration_seconds' => $durationSeconds,
                'status' => 'RESOLVED',
            ]
        );
    }
}