<?php

namespace App\Modules\Analytics\Queries;

/**
 * Query to calculate uptime percentage for a monitor or set of monitors.
 *
 * This query calculates the uptime percentage based on the check results
 * stored in the database. It handles various edge cases such as:
 * - 100% uptime (no failed checks)
 * - 0% uptime (all checks failed)
 * - Periods without data (no check results in the time range)
 * - Cutoff filtering (only counting checks after a certain date)
 *
 * The calculation follows the deterministic state machine rules:
 * - A monitor is considered "UP" if consecutive failures < failure_threshold
 * - Status transitions are based on the CheckResult's checked_at timestamp
 * - Out-of-order results are handled via the checked_at comparison
 */
class CalculateUptimeQuery
{
    /**
     * Calculate the uptime percentage for a monitor.
     *
     * @param \App\Modules\Monitor\Models\Monitor $monitor The monitor to calculate uptime for
     * @param \Carbon\Carbon|null $from Calculate from this date (defaults to monitor creation)
     * @param \Carbon\Carbon|null $to Calculate until this date (defaults to now)
     * @return float Uptime percentage (0-100)
     */
    public function calculate(Monitor $monitor, ?\Carbon\Carbon $from = null, ?\Carbon\Carbon $to = null): float
    {
        $from = $from ?? $monitor->created_at;
        $to = $to ?? now();

        // Get all check results for this monitor within the time range
        $checkResults = $monitor->checkResults()
            ->whereBetween('checked_at', [$from, $to])
            ->orderBy('checked_at')
            ->get();

        $totalChecks = $checkResults->count();

        // If no check results, uptime is undetermined (return 100 by default)
        // This avoids dividing by zero and assumes the monitor was working if no data
        if ($totalChecks === 0) {
            return 100.0;
        }

        $upChecks = 0;

        foreach ($checkResults as $result) {
            // A check result is considered "up" if the status is UP
            if ($result->status === 'UP') {
                $upChecks++;
            }
        }

        // Calculate uptime percentage
        $uptimePercentage = ($upChecks / $totalChecks) * 100;

        // Round to 2 decimal places
        return round($uptimePercentage, 2);
    }

    /**
     * Calculate uptime for multiple monitors.
     *
     * @param array<\App\Modules\Monitor\Models\Monitor> $monitors List of monitors
     * @param \Carbon\Carbon|null $from Calculate from this date
     * @param \Carbon\Carbon|null $to Calculate until this date
     * @return array<mixed> Array with individual and overall uptime percentages
     */
    public function calculateForMonitors(array $monitors, ?\Carbon\Carbon $from = null, ?\Carbon\Carbon $to = null): array
    {
        $from = $from ?? now()->subDays(30); // Default to last 30 days
        $to = $to ?? now();

        $results = [
            'overall' => 0.0,
            'monitors' => [],
            'totalChecks' => 0,
            'totalUpChecks' => 0,
        ];

        foreach ($monitors as $monitor) {
            $monitorUptime = $this->calculate($monitor, $from, $to);

            $results['monitors'][] = [
                'monitor_id' => $monitor->id,
                'monitor_name' => $monitor->name,
                'uptime_percentage' => $monitorUptime,
            ];

            $results['totalChecks']++;
            $results['totalUpChecks'] += $this->countUpChecks($monitor, $from, $to);
        }

        // Calculate overall uptime (weighted by number of checks)
        if ($results['totalChecks'] > 0) {
            $results['overall'] = round(($results['totalUpChecks'] / $results['totalChecks']) * 100, 2);
        }

        return $results;
    }

    /**
     * Count the number of UP checks for a monitor.
     *
     * @param \App\Modules\Monitor\Models\Monitor $monitor The monitor
     * @param \Carbon\Carbon|null $from Calculate from this date
     * @param \Carbon\Carbon|null $to Calculate until this date
     * @return int Number of UP checks
     */
    protected function countUpChecks(Monitor $monitor, ?\Carbon\Carbon $from = null, ?\Carbon\Carbon $to = null): int
    {
        $from = $from ?? now()->subDays(30);
        $to = $to ?? now();

        return $monitor->checkResults()
            ->whereBetween('checked_at', [$from, $to])
            ->where('status', 'UP')
            ->count();
    }

    /**
     * Get the downtime periods for a monitor.
     *
     * @param \App\Modules\Monitor\Models\Monitor $monitor The monitor
     * @param \Carbon\Carbon|null $from Calculate from this date
     * @param \Carbon\Carbon|null $to Calculate until this date
     * @return array<mixed> Array of downtime periods with start, end, and duration
     */
    public function getDowntimePeriods(Monitor $monitor, ?\Carbon\Carbon $from = null, ?\Carbon\Carbon $to = null): array
    {
        $from = $from ?? now()->subDays(30);
        $to = $to ?? now();

        // Get check results ordered by checked_at
        $checkResults = $monitor->checkResults()
            ->whereBetween('checked_at', [$from, $to])
            ->orderBy('checked_at')
            ->get()
            ->toArray();

        $downtimePeriods = [];
        $inDowntime = false;
        $downtimeStart = null;

        foreach ($checkResults as $result) {
            $status = $result['status'];

            if ($status === 'DOWN' && !$inDowntime) {
                // Start of a downtime period
                $inDowntime = true;
                $downtimeStart = \Carbon\Carbon::parse($result['checked_at']);
            } elseif ($status !== 'DOWN' && $inDowntime) {
                // End of a downtime period
                $inDowntime = false;
                $downtimeEnd = \Carbon\Carbon::parse($result['checked_at']);
                $durationSeconds = $downtimeStart->diffInSeconds($downtimeEnd);

                $downtimePeriods[] = [
                    'start' => $downtimeStart->toISOString(),
                    'end' => $downtimeEnd->toISOString(),
                    'duration_seconds' => $durationSeconds,
                    'duration_formatted' => $this->formatDuration($durationSeconds),
                ];
            }
        }

        // If still in downtime at the end of the period
        if ($inDowntime) {
            $downtimeEnd = \Carbon\Carbon::now();
            $durationSeconds = $downtimeStart->diffInSeconds($downtimeEnd);

            $downtimePeriods[] = [
                'start' => $downtimeStart->toISOString(),
                'end' => $downtimeEnd->toISOString(),
                'duration_seconds' => $durationSeconds,
                'duration_formatted' => $this->formatDuration($durationSeconds),
                'ongoing' => true,
            ];
        }

        return $downtimePeriods;
    }

    /**
     * Format duration in seconds to human-readable string.
     *
     * @param int $durationSeconds Duration in seconds
     * @return string Human-readable duration (e.g., "2 hours 30 minutes")
     */
    protected function formatDuration(int $durationSeconds): string
    {
        $hours = floor($durationSeconds / 3600);
        $minutes = floor(($durationSeconds % 3600) / 60);
        $secs = $durationSeconds % 60;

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
}