<?php

use App\Models\Admin\Admin;
use App\Models\Operator\Alert;
use App\Models\Operator\AlertRecipientRead;
use App\Models\Operator\Operator;
use App\Models\Recipient\Recipient;
use App\Models\Recipient\Report;

function roleAnalyticsAdmin(): Admin
{
    return Admin::create([
        'first_name' => 'Admin',
        'last_name' => 'Role Analytics',
        'email' => fake()->unique()->safeEmail(),
        'password' => 'password',
    ]);
}

test('operator performance compares alert dispatch and report handling per operator', function () {
    $admin = roleAnalyticsAdmin();
    $topOperator = Operator::factory()->create(['first_name' => 'Alice', 'last_name' => 'Operator']);
    $otherOperator = Operator::factory()->create(['first_name' => 'Bob', 'last_name' => 'Operator']);
    $recipient = Recipient::factory()->create();

    foreach ([1, 2, 3] as $ignored) {
        Alert::factory()->create(['operator_id' => $topOperator->id]);
    }
    $otherAlert = Alert::factory()->create(['operator_id' => $otherOperator->id]);

    foreach (['acknowledged', 'acknowledged', 'resolved'] as $status) {
        Report::create([
            'recipient_id' => $recipient->id,
            'title' => 'Handled incident',
            'location' => 'Gymnasium',
            'handled_by_operator_id' => $topOperator->id,
            'status' => $status,
            'status_updated_at' => now(),
        ]);
    }
    Report::create([
        'recipient_id' => $recipient->id,
        'title' => 'Open incident',
        'location' => 'Library',
        'handled_by_operator_id' => $otherOperator->id,
        'status' => 'pending',
    ]);

    AlertRecipientRead::create([
        'alert_id' => Alert::where('operator_id', $topOperator->id)->first()->id,
        'recipient_id' => $recipient->id,
        'read_at' => now(),
        'acknowledged_via' => 'in-app',
    ]);
    AlertRecipientRead::create([
        'alert_id' => $otherAlert->id,
        'recipient_id' => $recipient->id,
        'read_at' => now(),
        'acknowledged_via' => 'email',
    ]);

    $response = $this->actingAs($admin, 'admin')->getJson('/api/admin/analytics/operator-performance?days=30');

    $response->assertOk()
        ->assertJsonPath('data.summary.totalOperators', 2)
        ->assertJsonPath('data.summary.totalAlertsSent', 4)
        ->assertJsonPath('data.summary.totalReportsHandled', 4)
        ->assertJsonPath('data.summary.totalAcknowledgedReports', 2)
        ->assertJsonPath('data.summary.totalAlertAcknowledgements', 2)
        ->assertJsonPath('data.summary.alertAcknowledgementRate', 50)
        ->assertJsonPath('data.summary.reportStatusCounts.pending', 1)
        ->assertJsonPath('data.summary.reportStatusCounts.acknowledged', 2)
        ->assertJsonPath('data.summary.reportStatusCounts.resolved', 1)
        ->assertJsonPath('data.operators.0.name', 'Alice Operator')
        ->assertJsonPath('data.operators.0.alertsSent', 3)
        ->assertJsonPath('data.operators.0.reportsAcknowledged', 2)
        ->assertJsonPath('data.operators.0.alertAcknowledgements', 1)
        ->assertJsonMissingPath('data.operators.0.email')
        ->assertJsonStructure([
            'data' => [
                'summary' => ['totalOperators', 'activeOperators', 'totalAlertsSent', 'totalReportsHandled', 'totalAcknowledgedReports', 'totalAlertAcknowledgements', 'alertAcknowledgementRate', 'avgAcknowledgementTime', 'avgResolutionTime', 'reportStatusCounts', 'operatorStatusCounts'],
                'trend' => [['key', 'label', 'count']],
                'operators' => [['id', 'operatorId', 'name', 'statusKey', 'status', 'alertsSent', 'reportsHandled', 'reportsAcknowledged', 'alertAcknowledgementRate']],
                'topByAlerts',
                'topByReports',
            ],
        ]);

    expect($response->json('data.trend'))->toHaveCount(30);
});

test('recipient performance compares received acknowledged and pending alerts per recipient', function () {
    $admin = roleAnalyticsAdmin();
    $studentA = Recipient::factory()->student()->create(['first_name' => 'Ana', 'last_name' => 'Student']);
    $studentB = Recipient::factory()->student()->create(['first_name' => 'Ben', 'last_name' => 'Student']);
    $faculty = Recipient::factory()->faculty()->create(['first_name' => 'Cara', 'last_name' => 'Faculty']);

    $studentAlerts = Alert::factory()->forRoles(['student'])->count(2)->create();
    $facultyAlert = Alert::factory()->forRoles(['faculty'])->create();

    foreach ($studentAlerts as $alert) {
        AlertRecipientRead::create([
            'alert_id' => $alert->id,
            'recipient_id' => $studentA->id,
            'read_at' => now(),
            'acknowledged_via' => 'in-app',
        ]);
    }
    AlertRecipientRead::create([
        'alert_id' => $studentAlerts[0]->id,
        'recipient_id' => $studentB->id,
        'read_at' => now(),
        'acknowledged_via' => 'email',
    ]);
    AlertRecipientRead::create([
        'alert_id' => $facultyAlert->id,
        'recipient_id' => $faculty->id,
        'read_at' => now(),
        'acknowledged_via' => 'sms',
    ]);

    $response = $this->actingAs($admin, 'admin')->getJson('/api/admin/analytics/recipient-performance?days=30');

    $studentAName = trim($studentA->first_name.' '.$studentA->middle_name.' '.$studentA->last_name);
    $studentBName = trim($studentB->first_name.' '.$studentB->middle_name.' '.$studentB->last_name);

    $response->assertOk()
        ->assertJsonPath('data.summary.totalRecipients', 3)
        ->assertJsonPath('data.summary.totalAlertsReceived', 5)
        ->assertJsonPath('data.summary.totalAlertsAcknowledged', 4)
        ->assertJsonPath('data.summary.totalPendingAlerts', 1)
        ->assertJsonPath('data.summary.overallAcknowledgementRate', 80)
        ->assertJsonPath('data.summary.acknowledgementStatusCounts.acknowledged', 4)
        ->assertJsonPath('data.summary.acknowledgementStatusCounts.pending', 1)
        ->assertJsonPath('data.summary.roleCounts.student', 2)
        ->assertJsonPath('data.summary.roleCounts.faculty', 1)
        ->assertJsonPath('data.topByAcknowledged.0.name', $studentAName)
        ->assertJsonPath('data.topByPending.0.name', $studentBName)
        ->assertJsonPath('data.topByPending.0.pendingAlerts', 1)
        ->assertJsonPath('data.acknowledgementChannels.0.channel', 'In-App')
        ->assertJsonPath('data.acknowledgementChannels.0.count', 2)
        ->assertJsonMissingPath('data.recipients.0.email')
        ->assertJsonStructure([
            'data' => [
                'summary' => ['totalRecipients', 'totalAlertsReceived', 'totalAlertsAcknowledged', 'totalPendingAlerts', 'overallAcknowledgementRate', 'avgAcknowledgementTime', 'acknowledgementStatusCounts', 'roleCounts', 'totalReportsSubmitted', 'totalFeedbackSubmitted'],
                'trend' => [['key', 'label', 'count']],
                'recipients' => [['id', 'name', 'role', 'statusKey', 'status', 'alertsReceived', 'alertsAcknowledged', 'pendingAlerts', 'acknowledgementRate', 'avgAcknowledgementTime', 'reportsSubmitted', 'feedbackSubmitted']],
                'topByAcknowledged',
                'topByPending',
                'acknowledgementChannels',
            ],
        ]);

    $ben = collect($response->json('data.recipients'))->firstWhere('name', $studentBName);

    expect($ben['alertsReceived'])->toBe(2)
        ->and($ben['alertsAcknowledged'])->toBe(1)
        ->and($ben['acknowledgementRate'])->toBe(50);
});

test('role performance analytics require admin authentication', function () {
    $this->getJson('/api/admin/analytics/operator-performance')->assertUnauthorized();
    $this->getJson('/api/admin/analytics/recipient-performance')->assertUnauthorized();
});

test('role performance analytics honor the selected date range', function () {
    $admin = roleAnalyticsAdmin();
    $operator = Operator::factory()->create();

    Alert::factory()->create(['operator_id' => $operator->id, 'sent_at' => now()]);
    Alert::factory()->create(['operator_id' => $operator->id, 'sent_at' => now()->subDays(40)]);

    $this->actingAs($admin, 'admin')->getJson('/api/admin/analytics/operator-performance?days=7')
        ->assertOk()
        ->assertJsonPath('data.summary.totalAlertsSent', 1);
});

test('role performance analytics honor explicit from and to dates', function () {
    $admin = roleAnalyticsAdmin();
    $operator = Operator::factory()->create();
    $student = Recipient::factory()->student()->create();

    Alert::factory()->forRoles(['student'])->create([
        'operator_id' => $operator->id,
        'sent_at' => now()->subDays(3),
    ]);
    Alert::factory()->forRoles(['student'])->create([
        'operator_id' => $operator->id,
        'sent_at' => now()->subDays(10),
    ]);

    $createReport = function (string $title, $createdAt) use ($student, $operator) {
        $report = Report::create([
            'recipient_id' => $student->id,
            'title' => $title,
            'location' => 'Gymnasium',
            'handled_by_operator_id' => $operator->id,
            'status' => 'resolved',
            'status_updated_at' => now(),
        ]);
        $report->created_at = $createdAt;
        $report->save();
    };

    $createReport('In range', now()->subDays(3));
    $createReport('Out of range', now()->subDays(10));

    $from = now()->subDays(5)->toDateString();
    $to = now()->toDateString();

    $this->actingAs($admin, 'admin')->getJson("/api/admin/analytics/operator-performance?from={$from}&to={$to}")
        ->assertOk()
        ->assertJsonPath('data.summary.totalAlertsSent', 1)
        ->assertJsonPath('data.summary.totalReportsHandled', 1)
        ->assertJsonCount(6, 'data.trend');

    $this->actingAs($admin, 'admin')->getJson("/api/admin/analytics/recipient-performance?from={$from}&to={$to}")
        ->assertOk()
        ->assertJsonPath('data.summary.totalAlertsReceived', 1)
        ->assertJsonPath('data.summary.totalReportsSubmitted', 1)
        ->assertJsonCount(6, 'data.trend');
});
