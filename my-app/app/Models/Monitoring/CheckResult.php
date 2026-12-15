<?php

namespace App\Models\Monitoring;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * CheckResult model representing a single HTTP health check result.
 *
 * Each check execution creates a CheckResult record with:
 * - monitor_id: Which monitor was checked
 * - execution_uuid: Unique ID for idempotency (prevents duplicate results)
 * - http_code: HTTP response status code
 * - status: Current monitor status after this check
 * - checked_at: When the check was actually performed
 * - response_time_ms: Response time in milliseconds
 * - redirect_chain: Redirect chain if any occurred
 *
 * The execution_uuid has a UNIQUE constraint on the table,
 * ensuring that retrying the same job with the same UUID
 * will not create duplicate CheckResult rows.
 *
 * @property int id
 * @property \App\Modules\Monitor\Models\Monitor monitor Many-to-one to Monitor
 * @property string execution_uuid UUID for idempotency
 * @property int http_code HTTP status code
 * @property string status UP, DOWN, or DEGRADED
 * @property \Carbon|null checked_at When the check was performed
 * @property float|null response_time_ms Response time in ms
 * @property array|null redirect_chain Redirect history
 *
 * @property \Carbon|null created_at
 * @property \Carbon|null updated_at
 */
class CheckResult extends Model
{
    /** @var array Fillable fields for mass assignment */
    protected $fillable = [
        'monitor_id',
        'execution_uuid',
        'http_code',
        'status',
        'checked_at',
        'response_time_ms',
        'redirect_chain',
    ];

    /** @var array Casted fields */
    protected $casts = [
        'checked_at' => 'datetime',
        'response_time_ms' => 'float',
        'redirect_chain' => 'array',
    ];

    /**
     * Get the monitor that was checked.
     */
    public function monitor(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Monitor\Models\Monitor::class, 'monitor_id');
    }

    /**
     * Get the age of this check result in minutes.
     */
    public function getAgeInMinutes(): ?int
    {
        if ($this->checked_at === null) {
            return null;
        }

        return (int) $this->checked_at->diffInMinutes(now());
    }

    /**
     * Get the formatted age of this check result.
     */
    public function getAgeFormatted(): string
    {
        $minutes = $this->getAgeInMinutes();

        if ($minutes === null) {
            return 'Never checked';
        }

        if ($minutes < 1) {
            return "{$minutes} minute" . ($minutes > 1 ? 's' : '') . ' ago';
        }

        if ($minutes < 60) {
            return "{$minutes} minutes ago";
        }

        $hours = floor($minutes / 60);
        $remainingMinutes = $minutes % 60;

        if ($remainingMinutes === 0) {
            return "{$hours} hour" . ($hours > 1 ? 's' : '') . ' ago';
        }

        return "{$hours} hour" . ($hours > 1 ? 's' : '') . " {$remainingMinutes} minute" . ($remainingMinutes > 1 ? 's' : '') . ' ago';
    }

    /**
     * Scope query to only recent check results (within last 24 hours).
     */
    public function scopeRecent($query)
    {
        return $query->where('checked_at', '>=', now()->subHours(24));
    }

    /**
     * Scope query to only UP status results.
     */
    public function scopeUpStatus($query)
    {
        return $query->where('status', 'UP');
    }

    /**
     * Scope query to only DOWN status results.
     */
    public function scopeDownStatus($query)
    {
        return $query->where('status', 'DOWN');
    }
}