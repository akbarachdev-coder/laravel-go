<?php

namespace App\Modules\Monitor\Actions;

use App\Modules\Monitor\DTOs\CreateMonitorDto;
use App\Modules\Monitor\Models\Monitor;
use App\Shared\Exceptions\DomainException;
use App\Shared\Responses\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Action to create a new monitor.
 *
 * This represents a single use case: "Create a new monitor for HTTP health checking."
 * The controller merely parses the request and passes a DTO to this action.
 */
class CreateMonitorAction
{
    /**
     * Execute the action.
     *
     * @throws DomainException
     */
    public function execute(CreateMonitorDto $dto, Request $request): Monitor
    {
        // Validate URL security (SSRF protection) before saving
        $this->validateUrlSecurity($dto->url);

        // Check plan quota for monitor creation
        $user = Auth::user();
        $plan = $user->plan; // Relationship to Plan model

        if ($plan->isExceededMaxMonitors($user->monitors_count ?? 0)) {
            throw new DomainException(
                "You have reached the maximum number of monitors for your {$plan->name} plan",
                422,
                'plan_quota_exceeded'
            );
        }

        // Validate check interval is appropriate for the plan
        if (!$plan->isIntervalAllowed($dto->check_interval_minutes)) {
            throw new DomainException(
                "Check interval {$dto->check_interval_minutes}min is not allowed for {$plan->name} plan",
                422,
                'plan_interval_not_allowed'
            );
        }

        // Create the monitor
        $monitor = $user->monitors()->create([
            'name' => $dto->name,
            'url' => $dto->url,
            'plan_type' => $dto->plan_type,
            'check_interval_minutes' => $dto->check_interval_minutes,
            'failure_threshold' => $dto->failure_threshold,
            'is_paused' => $dto->is_paused,
            'status' => 'UP', // New monitors start as UP
            'consecutive_failures' => 0,
        ]);

        return $monitor;
    }

    /**
     * Validate URL security against SSRF and DNS Rebinding attacks.
     *
     * @throws DomainException\SsrfAttemptException
     */
    protected function validateUrlSecurity(string $url): void
    {
        $validator = new \App\Modules\Monitoring\Validators\UrlSecurityValidator();
        if (!$validator->isValidUrl($url)) {
            $errorMsg = $validator->getLastError() ?? 'URL failed security validation';
            throw new DomainException($errorMsg, 400, 'ssrf_attempt');
        }
    }
}