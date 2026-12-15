<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Plan model representing subscription plans (free, pro, enterprise).
 *
 * Each plan defines:
 * - Maximum number of monitors allowed
 * - Check interval options
 * - Failure threshold defaults
 * - Notification limits
 */
class Plan extends Model
{
    protected $fillable = [
        'name',
        'display_name',
        'features',
        'max_monitors',
        'check_interval_minutes',
        'failure_threshold',
        'max_notifications_per_day',
    ];

    protected $casts = [
        'max_monitors' => 'integer',
        'check_interval_minutes' => 'integer',
        'failure_threshold' => 'integer',
        'max_notifications_per_day' => 'integer',
    ];

    /**
     * Check if the given check interval is allowed for this plan.
     *
     * @param int $intervalMinutes
     * @return bool
     */
    public function isIntervalAllowed(int $intervalMinutes): bool
    {
        // If plan specifies specific intervals, check against those
        if (!empty($this->check_interval_minutes)) {
            // Allow the plan's default interval or multiples
            return $intervalMinutes === $this->check_interval_minutes ||
                   $this->isIntervalMultiple($intervalMinutes, $this->check_interval_minutes);
        }

        // No specific interval configured, allow all reasonable intervals
        return true;
    }

    /**
     * Check if interval is a multiple of the plan's default interval.
     */
    private function isIntervalMultiple(int $interval, int $baseInterval): bool
    {
        if ($baseInterval === 0) {
            return true;
        }

        return $interval % $baseInterval === 0;
    }

    /**
     * Get the human-readable display name.
     */
    public function getDisplayName(): string
    {
        return $this->display_name ?? ucfirst($this->name);
    }

    /**
     * Get the maximum number of monitors allowed.
     */
    public function getMaxMonitors(): int
    {
        return $this->max_monitors;
    }

    /**
     * Get the default failure threshold for this plan.
     */
    public function getFailureThreshold(): int
    {
        return $this->failure_threshold ?? 3;
    }

    /**
     * Get the maximum notifications per day for this plan.
     */
    public function getMaxNotificationsPerDay(): int
    {
        return $this->max_notifications_per_day ?? 100;
    }
}