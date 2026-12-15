<?php

namespace App\Modules\Analytics\Queries;

/**
 * Query to calculate response time percentiles for a monitor.
 *
 * Calculates various percentile metrics (p50, p95, p99) for HTTP response
 * times stored in the check_results table. This helps identify performance
 * trends and detect degradation over time.
 */
class ResponseTimePercentilesQuery
{
    /**
     * Calculate response time percentiles for a monitor.
     *
     * @param \App\Modules\Monitor\Models\Monitor $monitor The monitor to calculate for
     * @param \Carbon\Carbon|null $from Calculate from this date (defaults to last 24 hours)
     * @param \Carbon\Carbon|null $to Calculate until this date (defaults to now)
     * @return array{ p50: float, p95: float, p99: float, avg: float, min: float, max: float, count: int }
     */
    public function calculate(Monitor $monitor, ?\Carbon\Carbon $from = null, ?\Carbon\Carbon $to = null): array
    {
        $from = $from ?? now()->subHours(24);
        $to = $to ?? now();

        // Get response times for this monitor within the time range
        $responseTimes = $monitor->checkResults()
            ->whereBetween('checked_at', [$from, $to])
            ->whereNotNull('response_time_ms')
            ->pluck('response_time_ms')
            ->values()
            ->toArray();

        $count = count($responseTimes);

        // If no response time data, return defaults
        if ($count === 0) {
            return [
                'p50' => 0.0,
                'p95' => 0.0,
                'p99' => 0.0,
                'avg' => 0.0,
                'min' => 0.0,
                'max' => 0.0,
                'count' => 0,
            ];
        }

        // Sort response times ascending
        sort($responseTimes);

        // Calculate percentiles
        $p50 = $this->percentile($responseTimes, 50);
        $p95 = $this->percentile($responseTimes, 95);
        $p99 = $this->percentile($responseTimes, 99);

        // Calculate average
        $avg = array_sum($responseTimes) / $count;

        return [
            'p50' => round($p50, 2),
            'p95' => round($p95, 2),
            'p99' => round($p99, 2),
            'avg' => round($avg, 2),
            'min' => round(min($responseTimes), 2),
            'max' => round(max($responseTimes), 2),
            'count' => $count,
        ];
    }

    /**
     * Calculate a specific percentile from a sorted array.
     *
     * @param array<float> $sortedSorted Sorted array of values (ascending)
     * @param int $percentile The percentile to calculate (0-100)
     * @return float The percentile value
     */
    protected function percentile(array $sorted, int $percentile): float
    {
        if (empty($sorted)) {
            return 0.0;
        }

        $k = ($percentile / 100) * (count($sorted) - 1);

        $floors = floor($k);
        $ceils = ceil($k);

        if ($floors === $ceils) {
            return $sorted[$floors];
        }

        $weight = $k - $floors;
        return $sorted[$floors] * (1 - $weight) + $sorted[$ceils] * $weight;
    }

    /**
     * Calculate percentiles for multiple monitors.
     *
     * @param array<\App\Modules\Monitor\Models\Monitor> $monitors List of monitors
     * @param \Carbon\Carbon|null $from Calculate from this date
     * @param \Carbon\Carbon|null $to Calculate until this date
     * @return array<array{monitor_id: mixed, monitor_name: mixed, p50: float, p95: float, p99: float, avg: float, min: float, max: float, count: int}> Per-monitor percentile data
     */
    public function calculateForMonitors(array $monitors, ?\Carbon\Carbon $from = null, ?\Carbon\Carbon $to = null): array
    {
        $results = [];

        foreach ($monitors as $monitor) {
            $results[] = [
                'monitor_id' => $monitor->id,
                'monitor_name' => $monitor->name,
                '...' => $this->calculate($monitor, $from, $to),
            ];
        }

        return $results;
    }
}