<?php

use App\Models\Admin\AlertType;
use App\Models\NotificationLog;
use App\Models\Operator\Alert;
use App\Models\Operator\AlertRecipientRead;
use App\Models\Recipient\Recipient;

test('public landing stats expose database-backed platform metrics', function () {
    $activeTypes = AlertType::factory()->count(2)->create(['is_active' => true]);
    AlertType::factory()->create(['is_active' => false]);

    $sentAt = now()->subSeconds(30);
    $alert = Alert::factory()->withEmail()->create([
        'alert_type_id' => $activeTypes[0]->id,
        'sent_at' => $sentAt,
    ]);
    $recipients = Recipient::factory()->student()->count(3)->create();

    NotificationLog::create([
        'alert_id' => $alert->id,
        'recipient_id' => $recipients[0]->id,
        'channel' => 'email',
        'status' => NotificationLog::STATUS_SENT,
        'sent_at' => $sentAt->copy()->addSeconds(2),
    ]);
    NotificationLog::create([
        'alert_id' => $alert->id,
        'recipient_id' => $recipients[1]->id,
        'channel' => 'email',
        'status' => NotificationLog::STATUS_DELIVERED,
        'sent_at' => $sentAt->copy()->addSeconds(4),
        'delivered_at' => $sentAt->copy()->addSeconds(5),
    ]);
    NotificationLog::create([
        'alert_id' => $alert->id,
        'recipient_id' => $recipients[2]->id,
        'channel' => 'email',
        'status' => NotificationLog::STATUS_FAILED,
        'failed_at' => $sentAt->copy()->addSeconds(3),
    ]);

    $this->getJson('/api/public/stats')
        ->assertOk()
        ->assertJsonPath('data.alert_types', 2)
        ->assertJsonPath('data.avg_dispatch_seconds', 3)
        ->assertJsonPath('data.delivery_rate', 66.7);
});

test('public landing stats fall back to recipient reads when no notification logs exist', function () {
    $sentAt = now()->subSeconds(10);
    $alert = Alert::factory()->create(['sent_at' => $sentAt]);
    $recipient = Recipient::factory()->student()->create();

    AlertRecipientRead::create([
        'alert_id' => $alert->id,
        'recipient_id' => $recipient->id,
        'read_at' => $sentAt->copy()->addSeconds(5),
        'acknowledged_via' => 'in-app',
    ]);

    $this->getJson('/api/public/stats')
        ->assertOk()
        ->assertJsonPath('data.avg_dispatch_seconds', 5)
        ->assertJsonPath('data.delivery_rate', null);
});

test('public landing stats return empty values without data', function () {
    $this->getJson('/api/public/stats')
        ->assertOk()
        ->assertJsonPath('data.alert_types', 0)
        ->assertJsonPath('data.avg_dispatch_seconds', null)
        ->assertJsonPath('data.delivery_rate', null);
});
