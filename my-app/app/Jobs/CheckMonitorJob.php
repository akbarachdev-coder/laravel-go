<?php

namespace App\Jobs;

use App\Modules\Monitor\Models\Monitor;
use App\Modules\Monitoring\Clients\SafeHttpClient;
use App\Modules\Monitoring\Validators\UrlSecurityValidator;
use App\Modules\Monitoring\Jobs\EvaluateIncidentJob;
use App\Modules\Monitor\Actions\CreateMonitorAction;
use App\Shared\Exceptions\SsrfAttemptException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable as QueueableTrait;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\Features\RateLimitedFeature;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Job to check a monitor's health.
 *
 * This job executes the HTTP health check against a monitor's URL with full
 * SSRF protection, stores the CheckResult, and triggers incident evaluation
 * if the failure threshold is reached.
 *
 * Queue characteristics (per PRD):
 * - Queue: monitoring
 * - Concurrency: high, timeout pendek
 * - tries = 1 (gagal = tercatat sebagai check failure)
 * - timeout = 15s
 *
 * Important: Execution idempotency is ensured via execution_uuid on CheckResult.
 */
class CheckMonitorJob implements ShouldQueue
{
    use Queueable, InteractsWithQueue, SerializesModels;

    /** @var \App\Modules\Monitor\Models\Monitor */
    protected $monitor;

    /** @var string The execution UUID for idempotency */
    protected $executionUuid;

    /** @var string The target URL */
    protected $url;

    /**
     * Create a new job instance.
     *
     * @param \App\Modules\Monitor\Models\Monitor $monitor The monitor to check
     * @param string $executionUuid Unique execution ID for idempotency
     * @param string $url The target URL
     */
    public function __construct(Monitor $monitor, string $executionUuid, string $url)
    {
        $this->monitor = $monitor;
        $this->executionUuid = $executionUuid;
        $this->url = $url;
    }

    /**
     * Execute the job.
     *
     * Process:
     * 1. Validate URL security (SSRF check)
     * 2. Execute HTTP health check via SafeHttpClient
     * 3. Save CheckResult to MySQL with execution_uuid for idempotency
     * 4. If consecutive failures >= failure_threshold, dispatch EvaluateIncidentJob
     * 5. If successful after failures, reset consecutive_failures and resolve incident
     *
     * @throws \Exception
     */
    public function handle(): void
    {
        $startTime = microtime(true);

        try {
            // Step 1: Validate URL security
            $validator = new UrlSecurityValidator();
            if (!$validator->isValidUrl($this->url)) {
                $this->recordCheckResult(
                    status: 'DOWN',
                    http_code: 0,
                    checked_at: now(),
                    execution_uuid: $this->executionUuid,
                    error: $validator->getLastError()
                );

                // Log SSRF attempt
                Log::warning(
                    "SSRF attempt detected for monitor {$this->monitor->id}",
                    [
                        'monitor_id' => $this->monitor->id,
                        'url' => $this->url,
                        'error' => $validator->getLastError(),
                    ]
                );

                // Dispatch incident evaluation even for SSRF (monitor goes DOWN)
                $this->dispatchIncidentEvaluation('DOWN', 1, now());

                return;
            }

            // Step 2: Execute HTTP health check
            $httpClient = new SafeHttpClient();
            $checkResult = $httpClient->check($this->url);

            $httpCode = $checkResult['status_code'] ?? 0;
            $responseTime = ($checkResult['response_time'] ?? 0) * 1000; // Convert to ms
            $redirectChain = $checkResult['redirect_chain'] ?? [];

            // Step 3: Record the CheckResult
            $this->recordCheckResult(
                status: $this->determineStatus($httpCode),
                http_code: $httpCode,
                checked_at: now(),
                execution_uuid: $this->executionUuid,
                response_time_ms: round($responseTime, 2),
                redirect_chain: $redirectChain
            );

            // Step 4: Evaluate if we need to create/update incident
            $this->dispatchIncidentEvaluation(
                status: $this->determineStatus($httpCode),
                consecutiveFailures: $this->monitor->consecutive_failures,
                checkedAt: now()
            );

            // Log the check
            $duration = round(microtime(true) - $startTime, 2) * 1000;
            Log::info(
                "Monitor check completed",
                [
                    'monitor_id' => $this->monitor->id,
                    'execution_uuid' => $this->executionUuid,
                    'url' => $this->url,
                    'http_code' => $httpCode,
                    'status' => $this->determineStatus($httpCode),
                    'duration_ms' => $duration,
                ]
            );

        } catch (\App\Shared\Exceptions\SsrfAttemptException $e) {
            // SSRF attack detected - log and mark as DOWN
            Log::warning(
                "SSRF exception in CheckMonitorJob",
                [
                    'monitor_id' => $this->monitor->id,
                    'url' => $this->url,
                    'error' => $e->getMessage(),
                ]
            );

            $this->recordCheckResult(
                status: 'DOWN',
                http_code: 0,
                checked_at: now(),
                execution_uuid: $this->executionUuid,
                error: $e->getMessage()
            );

            $this->dispatchIncidentEvaluation('DOWN', 1, now());

        } catch (\Exception $e) {
            // General exception during check
            $duration = round(microtime(true) - $startTime, 2) * 1000;

            Log::error(
                "CheckMonitorJob exception",
                [
                    'monitor_id' => $this->monitor->id,
                    'url' => $this->url,
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString(),
                ]
            );

            // Record as failure even on exception
            $this->recordCheckResult(
                status: 'DOWN',
                http_code: 0,
                checked_at: now(),
                execution_uuid: $this->executionUuid,
                error: $e->getMessage()
            );

            // Still evaluate incident - network error counts as failure
            $this->dispatchIncidentEvaluation('DOWN', 1, now());
        }
    }

    /**
     * Determine the monitor status based on HTTP response code.
     *
     * @param int $httpCode The HTTP status code from the check
     * @return string 'UP' or 'DOWN' or 'DEGRADED'
     */
    protected function determineStatus(int $httpCode): string
    {
        // 2xx status codes = UP
        if ($httpCode >= 200 && $httpCode < 300) {
            return 'UP';
        }

        // 3xx, 4xx, 5xx = potentially DOWN
        // Some services return 404 for valid resources, so we check the failure threshold
        // If consecutive failures haven't reached threshold, we might mark DEGRADED
        // But for simplicity, non-2xx = not UP

        return 'DOWN';
    }

    /**
     * Record the CheckResult to the database.
     *
     * Uses the execution_uuid for idempotency:
     * - If a CheckResult with the same execution_uuid already exists,
     *   the existing record is kept and no duplicate is created.
     * - MySQL UNIQUE constraint on execution_uuid prevents duplicates.
     *
     * @param string $status The monitor status (UP/DOWN/DEGRADED)
     * @param int $httpCode The HTTP status code
     * @param \Carbon\Carbon $checked_at When the check was performed
     * @param string $execution_uuid The execution UUID for idempotency
     * @param float $response_time_ms Response time in milliseconds
     * @param array $redirect_chain Redirect chain if any
     * @return \App\Modules\Monitor\Models\CheckResult The created or existing CheckResult
     */
    protected function recordCheckResult(
        string $status,
        int $httpCode,
        Carbon $checked_at,
        string $execution_uuid,
        float $response_time_ms = 0,
        array $redirect_chain = []
    ): \App\Modules\Monitoring\Models\CheckResult {
        // Use updateOrCreate with execution_uuid for idempotency
        // If a result with this UUID already exists, it will be updated (not duplicated)
        $result = \App\Modules\Monitoring\Models\CheckResult::updateOrCreate(
            ['execution_uuid' => $execution_uuid],
            [
                'monitor_id' => $this->monitor->id,
                'http_code' => $httpCode,
                'status' => $status,
                'checked_at' => $checked_at,
                'response_time_ms' => $response_time_ms,
                'redirect_chain' => $redirect_chain,
            ]
        );

        // Update the monitor's last_checked_at and consecutive_failures
        $consecutiveFailures = $status === 'DOWN' 
            ? ($this->monitor->consecutive_failures + 1) 
            : 0;

        $newStatus = $consecutiveFailures >= $this->monitor->failure_threshold 
            ? 'DOWN' 
            : $status;

        // Only update if status changes
        if ($this->monitor->status !== $newStatus || $this->monitor->consecutive_failures !== $consecutiveFailures) {
            $this->monitor->transitionStatus(
                $newStatus,
                $status,
                $consecutiveFailures,
                $checked_at,
                $execution_uuid
            );
        } else {
            // Still update the consecutive_failures and last_checked_at without full status transition
            $this->monitor->consecutive_failures = $consecutiveFailures;
            $this->monitor->last_checked_at = $checked_at;
            $this->monitor->saveQuiet();
        }

        return $result;
    }

    /**
     * Dispatch the EvaluateIncidentJob to evaluate state and create/resolve incidents.
     *
     * This is dispatched to the 'incidents' queue which has:
     * - tries = 3, exponential backoff (2s, 5s, 10s), timeout = 10s
     * - Concurrency sedang
     *
     * @param string $status The current monitor status
     * @param int $consecutiveFailures Current consecutive failure count
     * @param \Carbon\Carbon $checkedAt When the check was performed
     */
    protected function dispatchIncidentEvaluation(string $status, int $consecutiveFailures, Carbon $checkedAt): void
    {
        // Fire and forget to the incidents queue for evaluation
        // The incidents queue has more conservative retry policies
        dispatch(new EvaluateIncidentJob(
            $this->monitor,
            $status,
            $consecutiveFailures,
            $checkedAt
        ));
    }
}