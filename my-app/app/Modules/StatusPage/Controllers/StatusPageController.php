<?php

namespace App\Modules\StatusPage\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\StatusPage\DTOs\StatusPageDto;
use App\Modules\Monitor\Models\Monitor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Status Page Controller.
 *
 * Provides public status pages for monitors.
 * Controllers should only handle HTTP parsing, validation, authorization,
 * and JSON formatting - following the modular monolith architecture.
 */
class StatusPageController extends Controller
{
    /**
     * Get the status page for a specific monitor or user.
     *
     * @param  \App\Modules\Monitor\Models\Monitor  $monitor The monitor (optional)
     * @return \Illuminate\Http\JsonResponse
     */
    public function show(Monitor $monitor = null): JsonResponse
    {
        // Get the last checked_at timestamp from cache or database
        $lastCheckedAt = Cache::remember(
            'status_page_last_checked',
            now()->addMinutes(5),
            function () {
                // Get the most recent check result across all monitors
                $latest = \App\Modules\Monitoring\Models\CheckResult::latest('checked_at')->first();

                return $latest?->checked_at ?? now();
            }
        );

        $monitors = Monitor::active()->get();

        $dto = StatusPageDto::fromMonitors($monitors->toArray(), $lastCheckedAt);

        return \App\Shared\Responses\ApiResponse::success(
            'Status page data retrieved successfully',
            [
                'status_page' => [
                    'status' => $dto->status,
                    'availability' => number_format($dto->availability, 2),
                    'last_checked_at' => $dto->last_checked_at->toISOString(),
                    'monitors' => $dto->monitors,
                ],
            ]
        );
    }

    /**
     * Get status page for a specific monitor.
     *
     * @param  \App\Modules\Monitor\Models\Monitor  $monitor The monitor
     * @return \Illuminate\Http\JsonResponse
     */
    public function monitor(Monitor $monitor): JsonResponse
    {
        $monitors = Monitor::where('id', $monitor->id)->get();

        $dto = StatusPageDto::fromMonitors(
            $monitors->isNotEmpty() ? [$monitor] : [],
            now()
        );

        return \App\Shared\Responses\ApiResponse::success(
            'Monitor status retrieved successfully',
            [
                'status_page' => [
                    'status' => $dto->status,
                    'availability' => number_format($dto->availability, 2),
                    'last_checked_at' => $dto->last_checked_at->toISOString(),
                    'monitors' => $dto->monitors,
                ],
            ]
        );
    }
}