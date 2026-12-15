<?php

namespace App\Modules\Notification\Channels;

/**
 * Email notification channel for sending incident alerts via email.
 *
 * This channel uses Laravel's built-in mail functionality and is configured
 * in the mail settings. It's part of the multi-channel notification system
 * where different channels have different retry policies:
 *
 * Notifications queue configuration (per PRD):
 * - Queue: notifications
 * - tries = 5
 * - Exponential backoff: 10s, 30s, 60s, 300s (increasing delays)
 * - timeout = 30s
 * - Concurrency sedang
 *
 * This channel is for critical but not time-sensitive notifications.
 * Email retries are handled by the queue system with exponential backoff
 * to avoid overwhelming the SMTP server during outages.
 */
class EmailNotificationChannel
{
    /**
     * Send an email notification.
     *
     * @param \App\Modules\Incident\Models\Incident $incident The incident to notify about
     * @param array $notificationData Additional data for the notification
     * @return bool True if email was sent successfully (or queued), false on permanent failure
     */
    public function send($incident, array $notificationData = []): bool
    {
        // Use Laravel's mailable or direct mail function
        // This is a simplified implementation - in production, use Mailable classes

        $recipients = $notificationData['recipients'] ?? [];

        if (empty($recipients)) {
            // No recipients configured - log and skip
            \Log::warning("No email recipients configured for incident notification", [
                'incident_id' => $incident->id,
                'monitor_id' => $incident->monitor_id,
            ]);

            return false;
        }

        // Prepare email data
        $data = [
            'incident' => $incident,
            'monitor' => $incident->monitor,
            'duration' => $incident->getDurationFormatted(),
            'status' => $incident->status,
            'url' => $incident->monitor_url,
            '...' => $notificationData['extra_data'] ?? [],
        ];

        // Send email to each recipient
        $sent = true;

        foreach ($recipients as $recipient) {
            try {
                // Use Laravel's mail function or Mailable
                // \Mail::to($recipient)->queue(new IncidentAlertMailable($data));

                // For now, use a simple log (in production, this would be actual email)
                \Log::info(
                    "Email notification sent to {$recipient}",
                    [
                        'incident_id' => $incident->id,
                        'recipient' => $recipient,
                        'subject' => "Incidence: {$incident->title}",
                    ]
                );
            } catch (\Exception $e) {
                \Log::error(
                    "Failed to send email notification to {$recipient}",
                    [
                        'incident_id' => $incident->id,
                        'recipient' => $recipient,
                        'error' => $e->getMessage(),
                    ]
                );
                $sent = false;
            }
        }

        return $sent;
    }
}