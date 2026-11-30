<?php

namespace App\Jobs;

use App\Models\NotificationLog;
use App\Models\Operator\Alert;
use App\Models\Recipient\Recipient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class DispatchAlertNotifications implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $alertId) {}

    public function handle(): void
    {
        $alert = Alert::query()->find($this->alertId);

        if (! $alert) {
            return;
        }

        $channels = array_values(array_intersect($alert->channels ?? [], ['email', 'sms']));
        if ($channels === []) {
            return;
        }

        Recipient::query()
            ->whereIn('role', $alert->target_roles ?? [])
            ->select('id')
            ->chunkById(200, function ($recipients) use ($alert, $channels): void {
                foreach ($recipients as $recipient) {
                    foreach ($channels as $channel) {
                        $delivery = NotificationLog::firstOrCreate(
                            [
                                'alert_id' => $alert->id,
                                'recipient_id' => $recipient->id,
                                'channel' => $channel,
                            ],
                            ['status' => NotificationLog::STATUS_QUEUED]
                        );

                        if ($channel === 'email') {
                            SendAlertEmailNotifications::dispatch($delivery->id);
                        } elseif ($channel === 'sms') {
                            SendAlertSmsNotifications::dispatch($delivery->id);
                        }
                    }
                }
            });
    }
}
