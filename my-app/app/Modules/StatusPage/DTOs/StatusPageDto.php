<?php

namespace App\Modules\StatusPage\DTOs;

/**
 * Data Transfer Object for status page data.
 *
 * @property string status Overall status (UP, DOWN, PARTIAL)
 * @property array<array{name: string, status: string, url: string}> monitors List of monitors with their status
 * @property \Carbon\Carbon last_checked_at When the status was last checked
 * @property float|int availability Percentage availability (0-100)
 */
class StatusPageDto
{
    public string $status;
    public array $monitors;
    public \Carbon\Carbon $last_checked_at;
    public float $availability;

    /**
     * Create DTO from monitor data.
     */
    public static function fromMonitors(array $monitors, \Carbon\Carbon $lastCheckedAt): self
    {
        $dto = new self();
        $dto->status = 'UP'; // Default, will be calculated
        $dto->monitors = [];
        $dto->last_checked_at = $lastCheckedAt;
        $dto->availability = 100.0;

        // Calculate status and availability from monitors
        $upCount = 0;
        $totalCount = count($monitors);

        foreach ($monitors as $monitor) {
            $monitorStatus = $monitor->status ?? 'UNKNOWN';
            if ($monitorStatus === 'UP') {
                $upCount++;
            }
            $dto->monitors[] = [
                'id' => $monitor->id,
                'name' => $monitor->name,
                'url' => $monitor->url,
                'status' => $monitorStatus,
                'is_paused' => $monitor->is_paused,
            ];

            // If any monitor is DOWN, status becomes DOWN
            // If any monitor is DEGRADED and none are DOWN, status becomes DEGRADED
            if ($monitorStatus === 'DOWN') {
                $dto->status = 'DOWN';
                $dto->availability = 0.0;
            } elseif ($monitorStatus === 'DEGRADED' && $dto->status !== 'DOWN') {
                $dto->status = 'DEGRADED';
                $dto->availability = max($dto->availability, ($upCount / $totalCount) * 100);
            }
        }

        // If all monitors are UP, availability is 100%
        if ($dto->status !== 'DOWN' && $dto->status !== 'DEGRADED') {
            $dto->availability = 100.0;
        }

        return $dto;
    }
}