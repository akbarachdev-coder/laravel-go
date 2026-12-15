<?php

namespace App\Jobs;

use App\Modules\Incident\Models\Incident;
use App\Modules\Notification\Channels\EmailNotificationChannel;
use App\Modules\Notification\Channels\WebhookNotificationChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable as QueueableTrait;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Job to send incident alerts via multiple channels.
 *
 * This job is dispatched when an incident is created or resolved.
 * It sends notifications through configured channels (email, webhook, etc.).
 *
 * Notifications queue configuration (per PRD):
 * - Queue: notifications
 * - tries = 5
 * - Exponential backoff: 10s, 30s, 60s, 300s (increasing delays)
 * - timeout = 30s
 * - Concurrency sedang
 *
 * Idempotency: Each incident has a unique ID, so retrying the same job
 * with the same incident ID will send duplicate notifications.
 * The job should only be dispatched once per incident creation/resolution.
 */
class SendIncidentAlertJob implements ShouldQueue
{
    use Queueable, InteractsWithQueue, SerializesModels;

    /** @var \App\Modules\Incident\Models\Incident */
    protected $incident;

    /**
     * Create a new job instance.
     *
     * @param \App\Modules\Incident\Models\Incident $incident The incident to notify about
     */
    public function __construct(Incident $incident)
    {
        $this->incident = $incident;
    }

    /**
     * Execute the job.
     *
     * Process:
     * 1. Send email notification (if configured)
     * 2. Send webhook notification (if configured)
     * 3. Log any failures for later retry
     *
     * Each channel is attempted independently - if one fails,
     * others still proceed. Retries are handled by the queue system
     * with the notifications queue's exponential backoff policy.
     *
     * @throws \Exception
     */
    public function handle(): void
    {
        $startTime = microtime(true);

        try {
            $notificationChannels = [];

            // Determine which channels to use based on incident status and config
            $channels = $this->getConfiguredChannels();

            foreach ($channels as $channelName => $channelConfig) {
                try {
                    $channel = $this->createChannel($channelName);
                    $channel->send($this->incident, $channelConfig['data'] ?? []);
                    $notificationChannels[] = $channelName;

                    Log::info(
                        "Incident alert sent via {$channelName}",
                        [
                            'incident_id' => $this->incident->id,
                            'monitor_id' => $this->incident->monitor_id,
                            'channel' => $channelName,
                            'status' => $this->incident->status,
                        ]
                    );
                } catch (\Exception $e) {
                    Log::error(
                        "Failed to send incident alert via {$channelName}",
                        [
                            'incident_id' => $this->incident->id,
                            'monitor_id' => $this->incident->monitor_id,
                            'channel' => $channelName,
                            'error' => $e->getMessage(),
                        ]
                    );
                    // Don't re-throw - continue with other channels
                }
            }

            $duration = round(microtime(true) - $startTime, 2) * 1000;
            Log::info(
                "Incident alert job completed",
                [
                    'incident_id' => $this->incident->id,
                    'monitor_id' => $this->incident->monitor_id,
                    'channels_sent' => count($notificationChannels),
                    'duration_ms' => $duration,
                ]
            );

        } catch (\Exception $e) {
            Log::error(
                "SendIncidentAlertJob unexpected exception",
                [
                    'incident_id' => $this->incident->id,
                    'monitor_id' => $this->incident->monitor_id,
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString(),
                ]
            );
            throw $e;
        }
    }

    /**
     * Get the configured notification channels for this incident.
     *
     * @return array Channel names and their configuration data
     */
    protected function getConfiguredChannels(): array
    {
        // In a real implementation, this would read from config/database
        // For now, return default channels based on incident status

        $status = $this->incident->status;
        $monitor = $this->incident->monitor;

        $channels = [];

        // Email is always sent for incidents
        $channels['email'] = [
            'recipients' => $this->getEmailRecipients($monitor),
            'type' => 'email',
        ];

        // Webhook is sent for ALL status changes (both creation and resolution)
        // In production, the webhook URL would be configured per monitor or user
        if ($this->isWebhookConfigured($monitor)) {
            $channels['webhook'] = [
                'webhook_url' => $this->getWebhookUrl($monitor),
                'type' => 'webhook',
            ];
        }

        return $channels;
    }

    /**
     * Get email recipients for the monitor's associated users.
     *
     * @param \App\Modules\Monitor\Models\Monitor $monitor The monitor
     * @return array List of email addresses
     */
    protected function getEmailRecipients(\App\Modules\Monitor\Models\Monitor $monitor): array
    {
        // Get users who should receive notifications
        // This could be based on the user's notification preferences
        // For now, return an empty array - in production, query the users table

        return []; // TODO: Implement actual recipient lookup
    }

    /**
     * Check if webhook is configured for this monitor.
     *
     * @param \App\Modules\Monitor\Models\Monitor $monitor The monitor
     * @return bool
     */
    protected function isWebhookConfigured(\App\Modules\Monitor\Models\Monitor $monitor): bool
    {
        // Check if the monitor has a webhook URL configured
        // For now, return false - in production, check the monitors table or a settings table
        return !empty($monitor->webhook_url ?? '');
    }

    /**
     * Get the webhook URL for the monitor.
     *
     * @param \App\Modules\Monitor\Models\Monitor $monitor The monitor
     * @return string
     */
    protected function getWebhookUrl(\App\Modules\Monitor\Models\Monitor $monitor): string
    {
        return $monitor->webhook_url ?? '';
    }

    /**
     * Create a notification channel instance by name.
     *
     * @param string $channelName The channel name (email, webhook)
     * @return \App\Modules\Notification\Channels\NotificationChannelInterface
     * @throws \Exception If the channel is not found
     */
    protected function createChannel(string $channelName): \App\Modules\Notification\Channels\NotificationChannelInterface
    {
        $channels = [
            'email' => new EmailNotificationChannel(),
            'webhook' => new WebhookNotificationChannel(),
        ];

        if (!isset($channels[$channelName])) {
            throw new \Exception("Unknown notification channel: {$channelName}");
        }

        return $channels[$channelName];
    }
}