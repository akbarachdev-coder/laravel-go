<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Incident model representing a downtime incident.
 *
 * Each incident tracks a period when a monitor was DOWN.
 * Key features per PRD:
 * - Virtual generated column active_monitor_id with UNIQUE index
 *   prevents duplicate OPEN incidents per monitor (MySQL 8.0+)
 * - One OPEN incident per monitor is allowed via:
 *   ALTER TABLE incidents ADD COLUMN active_monitor_id CHAR(36)
 *   GENERATED ALWAYS AS (IF(status = 'OPEN', monitor_id, NULL)) VIRTUAL
 *   ADD UNIQUE INDEX incidents_one_open_per_monitor_idx (active_monitor_id)
 *
 * @property int id
 * @property \App\Modules\Monitor\Models\Monitor monitor Many-to-one to Monitor
 * @property string status OPEN or RESOLVED
 * @property string title Incident title
 * @property text|null description Incident description
 * @property string monitor_url The URL being monitored
 * @property \Carbon detected_at When incident was detected
 * @property \Carbon|null resolved_at When incident was resolved
 * @property int|null duration_seconds Duration in seconds
 * @property string|null duration_formatted Human-readable duration
 * @property string active_monitor_id Virtual generated column (monitor_id if OPEN, NULL otherwise)
 *
 * @property \Carbon|null created_at
 * @property \Carbon|null updated_at
 */
class Incident extends Model
{
    /** @var array Fillable fields for mass assignment */
    protected $fillable = [
        'monitor_id',
        'status',
        'title',
        'description',
        'monitor_url',
        'detected_at',
        'resolved_at',
        'duration_seconds',
        'duration_formatted',
        'active_monitor_id',
    ];

    /** @var array Casted fields */
    protected $casts = [
        'detected_at' => 'datetime',
        'resolved_at' => 'datetime',
        'duration_seconds' => 'integer',
    ];

    /**
     * Get the monitor that triggered this incident.
     */
    public function monitor(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Monitor\Models\Monitor::class, 'monitor_id');
    }

    /**
     * Check if the incident is currently open.
     */
    public function isOpen(): bool
    {
        return $this->status === 'OPEN';
    }

    /**
     * Check if the incident has been resolved.
     */
    public function isResolved(): bool
    {
        return $this->status === 'RESOLVED';
    }

    /**
     * Get the incident duration in seconds.
     *
     * If the incident is still open, calculates duration from detected_at to now.
     * If resolved, uses the difference between resolved_at and detected_at.
     */
    public function getDurationSeconds(): ?int
    {
        if ($this->duration_seconds !== null) {
            return $this->duration_seconds;
        }

        if ($this->isOpen()) {
            return (int) $this->detected_at->diffInSeconds(now());
        }

        if ($this->resolved_at !== null && $this->detected_at !== null) {
            return $this->detected_at->diffInSeconds($this->resolved_at);
        }

        return null;
    }

    /**
     * Get the formatted incident duration.
     *
     * @return string Human-readable duration (e.g., "2 hours 30 minutes")
     */
    public function getDurationFormatted(): string
    {
        $seconds = $this->getDurationSeconds();

        if ($seconds === null) {
            return 'Unknown';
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
     * Scope query to only open incidents.
     */
    public function scopeOpen($query)
    {
        return $query->where('status', 'OPEN');
    }

    /**
     * Scope query to only resolved incidents.
     */
    public function scopeResolved($query)
    {
        return $query->where('status', 'RESOLVED');
    }

    /**
     * Scope query to incidents for a specific monitor.
     */
    public function scopeForMonitor($query, int $monitorId)
    {
        return $query->where('monitor_id', $monitorId);
    }
}