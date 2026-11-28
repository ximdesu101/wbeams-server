<?php

use App\Models\Admin\Admin;
use App\Models\Operator\Alert;
use App\Models\Recipient\Recipient;
use App\Models\Recipient\Report;

test('admin can fetch the complete report feed for report analytics', function () {
    $admin = Admin::create([
        'first_name' => 'Admin',
        'last_name' => 'User',
        'email' => 'admin-analytics@example.com',
        'password' => 'password',
    ]);

    $recipient = Recipient::factory()->create([
        'first_name' => 'Juan',
        'last_name' => 'Dela Cruz',
    ]);

    $report = Report::create([
        'recipient_id' => $recipient->id,
        'title' => 'Medical emergency',
        'location' => 'Gymnasium',
        'urgency' => 'critical',
        'status' => 'acknowledged',
        'status_updated_at' => now(),
    ]);

    $response = $this->actingAs($admin, 'admin')->getJson('/api/admin/reports/analytics');

    $response->assertOk()
        ->assertJsonPath('data.0.id', $report->id)
        ->assertJsonPath('data.0.urgency', 'critical')
        ->assertJsonPath('data.0.status', 'acknowledged')
        ->assertJsonPath('data.0.recipient_name', 'Juan Dela Cruz')
        ->assertJsonPath('data.0.recipient_role', $recipient->role)
        ->assertJsonMissingPath('data.0.recipient_email')
        ->assertJsonMissingPath('data.0.recipient_id')
        ->assertJsonMissingPath('data.0.handled_by_operator_id')
        ->assertJsonMissingPath('data.0.details')
        ->assertJsonStructure([
            'data' => [[
                'id',
                'title',
                'location',
                'urgency',
                'status',
                'created_at',
                'status_updated_at',
                'recipient_name',
                'recipient_role',
                'operator_name',
            ]],
        ]);
});

test('report analytics feed requires authentication', function () {
    $this->getJson('/api/admin/reports/analytics')->assertUnauthorized();
});

test('response metrics format average resolution time without invalid second values', function () {
    $admin = Admin::create([
        'first_name' => 'Admin',
        'last_name' => 'User',
        'email' => 'metrics-admin@example.com',
        'password' => 'password',
    ]);

    foreach ([90, 30] as $secondsAgo) {
        Alert::factory()->create([
            'sent_at' => now()->subSeconds($secondsAgo),
            'resolved_at' => now(),
        ]);
    }

    $this->actingAs($admin, 'admin')->getJson('/api/admin/analytics/response-metrics')
        ->assertOk()
        ->assertJsonPath('data.avg_resolution_time', '1m 0s')
        ->assertJsonPath('data.avg_response_time', '—')
        ->assertJsonPath('data.peak_concurrent_alerts', 2);
});
