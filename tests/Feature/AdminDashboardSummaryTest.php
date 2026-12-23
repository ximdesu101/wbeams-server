<?php

use App\Models\Admin\Admin;
use App\Models\Operator\Alert;
use App\Models\Operator\AlertRecipientRead;
use App\Models\Recipient\Recipient;
use App\Models\Recipient\Report;

test('admin dashboard summary returns combined dashboard payload', function () {
    $admin = Admin::create([
        'first_name' => 'Admin',
        'last_name' => 'User',
        'email' => 'admin-dashboard@example.com',
        'password' => 'password',
    ]);

    $recipient = Recipient::factory()->create();

    Alert::factory()->create([
        'status' => 'sent',
        'channels' => ['email', 'sms'],
        'sent_at' => now()->subMinute(),
    ]);

    $alert = Alert::factory()->create([
        'status' => 'resolved',
        'channels' => ['email'],
        'sent_at' => now(),
    ]);

    AlertRecipientRead::create([
        'alert_id' => $alert->id,
        'recipient_id' => $recipient->id,
        'acknowledged_at' => now(),
        'acknowledged_via' => 'email',
    ]);

    Report::create([
        'recipient_id' => $recipient->id,
        'title' => 'Fire alarm',
        'location' => 'Building A',
        'details' => 'Smoke reported',
        'status' => 'pending',
    ]);

    Report::create([
        'recipient_id' => $recipient->id,
        'title' => 'Flood',
        'location' => 'Building B',
        'details' => 'Water rising',
        'status' => 'resolved',
        'status_updated_at' => now(),
    ]);

    $response = $this->actingAs($admin, 'admin')->getJson('/api/admin/dashboard/summary');

    $response->assertOk()
        ->assertJsonPath('data.alert_stats.total', 2)
        ->assertJsonPath('data.alert_stats.sent', 1)
        ->assertJsonPath('data.alert_stats.resolved', 1)
        ->assertJsonPath('data.alert_stats.acknowledged', 1)
        ->assertJsonPath('data.report_stats.total', 2)
        ->assertJsonPath('data.report_stats.pending', 1)
        ->assertJsonPath('data.report_stats.resolved', 1)
        ->assertJsonPath('data.dispatch_stats.total_messages', 3)
        ->assertJsonPath('data.dispatch_stats.total_acked', 1)
        ->assertJsonCount(2, 'data.recent_alerts')
        ->assertJsonCount(2, 'data.recent_reports')
        ->assertJsonStructure([
            'data' => [
                'alert_stats' => ['total', 'sent', 'resolved', 'cancelled', 'acknowledged'],
                'report_stats' => ['total', 'pending', 'resolved', 'rejected', 'acknowledged'],
                'dispatch_stats' => [
                    'channels' => [[
                        'key',
                        'name',
                        'total',
                        'delivered',
                        'acked',
                        'queued',
                    ]],
                    'total_messages',
                    'total_acked',
                ],
                'recent_alerts' => [[
                    'id',
                    'EmergencyType',
                    'alert_type',
                    'Description',
                    'severity',
                    'status',
                    'reportedBy',
                    'time',
                    'date',
                ]],
                'recent_reports' => [[
                    'id',
                    'EmergencyType',
                    'Description',
                    'location',
                    'latitude',
                    'longitude',
                    'profile',
                    'ReportedBy',
                    'DateReported',
                    'status',
                    'AssignedOperator',
                    'ReviewAt',
                ]],
            ],
        ]);
});

test('dashboard summary requires admin authentication', function () {
    $this->getJson('/api/admin/dashboard/summary')->assertUnauthorized();
});
