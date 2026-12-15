<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Monitor model representing a website or REST API to be monitored.
 *
 * @property string uuid Identyfikator monitor (CHAR(36))
 * @property string name Nama monitor
 * @property string url URL yang dipantau
 * @property string plan_type Tipe paket (free, pro, enterprise)
 * @property int check_interval_minutes Interval pengecekan dalam menit
 * @property int failure_threshold Ambil gagal sebelum status DOWN
 * @property int consecutive_failures Jumlah kegagalan beruntun
 * @property string status Status saat ini (UP, DOWN, DEGRADED)
 * @property \Carbon|null last_checked_at Waktu pengecekan terakhir
 * @property \Carbon|null next_check_at Waktu pengecekan selanjutnya
 * @property \Carbon|null last_status_changed_at Waktu status terakhir berubah
 * @property \Carbon|null locked_until Waktu locking oleh scheduler/worker
 * @property string|null execution_uuid UUID eksekusi untuk idempotency
 * @property bool is_paused Status pause
 *
 * @property \App\Models\User user Relationship to owner
 * @property \Illuminate\Database\Eloquent\Collection|CheckResult[] checkResults Relationship to check results
 * @property \Illuminate\Database\Eloquent\Collection|Incident[] incidents Relationship to incidents
 */
class Monitor extends Model
{
    /** @var array Fillable fields for mass assignment */
    protected $fillable = [
        'id',
        'user_id',
        'plan_type',
        'name',
        'url',
        'check_interval_minutes',
        'failure_threshold',
        'consecutive_failures',
        'status',
        'last_checked_at',
        'next_check_at',
        'last_status_changed_at',
        'locked_until',
        'execution_uuid',
        'is_paused',
    ];

    /** @var array Casted fields */
    protected $casts = [
        'id' => 'string',
        'check_interval_minutes' => 'integer',
        'failure_threshold' => 'integer',
        'consecutive_failures' => 'integer',
        'last_checked_at' => 'datetime',
        'next_check_at' => 'datetime',
        'last_status_changed_at' => 'datetime',
        'locked_until' => 'datetime',
        'is_paused' => 'boolean',
    ];

    /**
     * The accessor name for the "id" attribute.
     *
     * Note: Using UUID as the primary key, so we cast it to string.
     */
    public function getIdAttribute($value)
    {
        return $value;
    }

    /**
     * Get the user that owns the monitor.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the check results for the monitor.
     */
    public function checkResults(): HasMany
    {
        return $this->hasMany(CheckResult::class);
    }

    /**
     * Get the incidents for the monitor.
     */
    public function incidents(): HasMany
    {
        return $this->hasMany(Incident::class);
    }

    /**
     * Get the latest check result.
     */
    public function latestCheckResult(): ?CheckResult
    {
        return $this->checkResults()
            ->latest('checked_at')
            ->first();
    }

    /**
     * Check if the monitor is currently paused.
     */
    public function isPaused(): bool
    {
        return $this->is_paused;
    }

    /**
     * Check if the monitor is currently locked by scheduler/worker.
     */
    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until > now();
    }

    /**
     * Check if the monitor can be claimed by scheduler/worker.
     */
    public function canBeClaimed(): bool
    {
        return !$this->isPaused() && !$this->isLocked() && $this->status === 'UP';
    }

    /**
     * Get the duration of current status in seconds.
     *
     * Uses last_status_changed_at to avoid scanning all check_results.
     */
    public function getStatusDurationSeconds(): ?int
    {
        if ($this->last_status_changed_at === null) {
            return null;
        }

        return (int) $this->last_status_changed_at->diffInSeconds(now());
    }

    /**
     * Get the formatted status duration (e.g., "2 hours 30 minutes").
     */
    public function getStatusDurationFormatted(): string
    {
        $seconds = $this->getStatusDurationSeconds();

        if ($seconds === null) {
            return 'Never';
        }

        $hours = floor($seconds / 3600);
        $minutes = floor(($seconds % 3600) / 60);
        $secs = $seconds % 60;

        $parts = [];
        if ($hours > 0) {
            $parts[] = "{$hours} hour" . ($hours > 1 ? 's' : '');
        }
        if ($minutes > 0) {
            $parts[] = "{$minutes} minute" . ($minutes > 1 ? 's' : '');
        }
        if ($secs > 0 && !isset($parts[1])) {
            $parts[] = "{$secs} second" . ($secs > 1 ? 's' : '');
        }

        return implode(' ', $parts);
    }

    /**
     * Update the monitor's status deterministically.
     *
     * Follows the state machine rules:
     * - UP -> failure: consecutive_failures++, status stays UP (or DEGRADED)
     * - consecutive_failures >= failure_threshold: status -> DOWN, trigger incident
     * - DOWN -> success: consecutive_failures = 0, status -> UP, resolve incident
     *
     * @param string $newStatus The new status (UP or DOWN)
     * @param string $checkResultStatus The HTTP status code or 'UP'/'DOWN'
     * @param int $consecutiveFailures New consecutive failures count
     * @param \Carbon|null $checkedAt The actual time the check was performed
     * @param string|null $executionUuid The execution UUID for idempotency
     * @return bool True if status changed, false if no change
     */
    public function transitionStatus(
        string $newStatus,
        string $checkResultStatus = 'UP',
        int $consecutiveFailures = 0,
        ?\Carbon\Carbon $checkedAt = null,
        ?string $executionUuid = null
    ): bool {
        // Idempotency guard: if execution_uuid is the same as current, skip
        if ($executionUuid !== null && $this->execution_uuid === $executionUuid) {
            return false;
        }

        $oldStatus = $this->status;

        // Update fields
        $this->status = $newStatus;
        $this->consecutive_failures = $consecutiveFailures;
        $this->last_checked_at = $checkedAt ?? now();
        $this->execution_uuid = $executionUuid;
        $this->last_status_changed_at = now();

        // When transitioning to DOWN, create incident
        if ($newStatus === 'DOWN' && $oldStatus !== 'DOWN') {
            // Incident will be created by the action/service, not here
            // Just mark that we transitioned to DOWN
        }

        // When transitioning to UP, resolve open incidents
        if ($newStatus === 'UP' && $oldStatus === 'DOWN') {
            // Incident resolution handled by EvaluateIncidentAction
        }

        $this->save();

        return true;
    }

    /**
     * Mark monitor as claimed by scheduler/worker (set lease lock).
     *
     * @param \Carbon\Carbon $leaseUntil When the lease expires
     * @param string $executionUuid The execution UUID
     */
    public function claim(string $leaseUntil, string $executionUuid): void
    {
        $this->locked_until = $leaseUntil;
        $this->execution_uuid = $executionUuid;
        $this->saveQuiet();
    }

    /**
     * Release the monitor lease (clear the lock).
     */
    public function release(): void
    {
        $this->locked_until = null;
        $this->execution_uuid = null;
        $this->saveQuiet();
    }

    /**
     * Scope query to only active (not paused) monitors.
     */
    public function scopeActive($query)
    {
        return $query->where('is_paused', false);
    }

    /**
     * Scope query to only non-locked monitors.
     */
    public function scopeNotLocked($query)
    {
        return $query->where(function ($query) {
            $query->where('locked_until', null)
                  ->orWhere('locked_until', '<', now());
        });
    }

    /**
     * Check if the plan type allows the given check interval.
     */
    public function isIntervalAllowed(int $intervalMinutes): bool
    {
        $plan = $this->plan(); // Relationship to Plan model

        if (!$plan) {
            return true; // No plan = allow all
        }

        return $plan->isIntervalAllowed($intervalMinutes);
    }
}