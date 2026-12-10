<?php

use App\Enums\OperatorStatus;
use App\Models\Operator\Operator;
use App\Models\Recipient\Recipient;
use App\Models\Recipient\Report;

test('operator can fetch reports with coordinates', function () {
    $recipient = Recipient::factory()->create();
    $operator = Operator::factory()->create([
        'status' => OperatorStatus::Active,
    ]);

    Report::create([
        'recipient_id' => $recipient->id,
        'title' => 'Emergency Report',
        'location' => 'Library area',
        'urgency' => 'critical',
        'status' => 'pending',
        'latitude' => 14.123456,
        'longitude' => 121.654321,
        'profile' => 'Student | BSIT',
        'details' => 'Need help',
    ]);

    $response = $this->actingAs($operator, 'operator')->getJson('/api/operator/reports');

    $response->assertOk()
        ->assertJsonPath('data.0.latitude', 14.123456)
        ->assertJsonPath('data.0.longitude', 121.654321)
        ->assertJsonPath('data.0.profile', 'Student | BSIT');
});

test('operator can update recipient report status', function () {
    $recipient = Recipient::factory()->create();
    $operator = Operator::factory()->create([
        'status' => OperatorStatus::Active,
    ]);

    $report = Report::create([
        'recipient_id' => $recipient->id,
        'title' => 'Medical Emergency',
        'location' => 'Gymnasium',
        'urgency' => 'critical',
        'status' => 'pending',
        'latitude' => 14.123456,
        'longitude' => 121.654321,
        'profile' => 'Student | BSIT',
        'details' => 'Need medical help',
    ]);

    $response = $this->actingAs($operator, 'operator')
        ->patchJson("/api/operator/reports/{$report->id}/status", [
            'status' => 'acknowledged',
        ]);

    $response->assertOk()
        ->assertJsonPath('data.status', 'acknowledged');

    $this->assertDatabaseHas('reports', [
        'id' => $report->id,
        'status' => 'acknowledged',
    ]);
});

test('operator status update records report activity history', function () {
    $recipient = Recipient::factory()->create();
    $operator = Operator::factory()->create([
        'status' => OperatorStatus::Active,
        'first_name' => 'Op',
        'last_name' => 'Erator',
    ]);

    $report = Report::create([
        'recipient_id' => $recipient->id,
        'title' => 'Emergency Report',
        'location' => 'Library area',
        'urgency' => 'critical',
        'status' => 'pending',
        'latitude' => 14.123456,
        'longitude' => 121.654321,
        'profile' => 'Student | BSIT',
        'details' => 'Need help',
    ]);

    $this->actingAs($operator, 'operator')
        ->patchJson("/api/operator/reports/{$report->id}/status", ['status' => 'acknowledged'])
        ->assertOk();

    $this->actingAs($operator, 'operator')
        ->patchJson("/api/operator/reports/{$report->id}/status", ['status' => 'resolved'])
        ->assertOk();

    $this->assertDatabaseHas('report_activities', [
        'report_id' => $report->id,
        'action' => 'acknowledged',
        'actor_type' => 'operator',
        'actor_id' => $operator->id,
    ]);

    $this->assertDatabaseHas('report_activities', [
        'report_id' => $report->id,
        'action' => 'resolved',
        'actor_type' => 'operator',
        'actor_id' => $operator->id,
    ]);
});

test('operator can view report details with activity history', function () {
    $recipient = Recipient::factory()->create([
        'first_name' => 'Juan',
        'last_name' => 'Dela Cruz',
    ]);
    $operator = Operator::factory()->create([
        'status' => OperatorStatus::Active,
        'first_name' => 'Op',
        'last_name' => 'Erator',
    ]);

    $report = Report::create([
        'recipient_id' => $recipient->id,
        'title' => 'Emergency Report',
        'location' => 'Library area',
        'urgency' => 'critical',
        'status' => 'pending',
        'latitude' => 14.123456,
        'longitude' => 121.654321,
        'profile' => 'Student | BSIT',
        'details' => 'Need help',
    ]);

    $report->activities()->create([
        'action' => 'submitted',
        'actor_type' => 'recipient',
        'actor_id' => $recipient->id,
        'actor_name' => 'Juan Dela Cruz',
        'notes' => 'Report submitted.',
    ]);

    $this->actingAs($operator, 'operator')
        ->patchJson("/api/operator/reports/{$report->id}/status", ['status' => 'acknowledged'])
        ->assertOk();

    $response = $this->actingAs($operator, 'operator')
        ->getJson("/api/operator/reports/{$report->id}");

    $response->assertOk()
        ->assertJsonPath('data.id', $report->id)
        ->assertJsonPath('data.ReportedBy', 'Juan Dela Cruz')
        ->assertJsonPath('data.activities.0.action', 'submitted')
        ->assertJsonPath('data.activities.1.action', 'acknowledged');
});

test('recipient report submission records submitted activity', function () {
    $recipient = Recipient::factory()->create([
        'first_name' => 'Jane',
        'last_name' => 'Doe',
    ]);

    $response = $this->actingAs($recipient, 'recipient')->postJson('/api/recipient/reports', [
        'title' => 'Fire Alarm',
        'location' => 'Library area',
        'urgency' => 'high',
        'latitude' => 11.982056,
        'longitude' => 124.816639,
    ]);

    $response->assertCreated();

    $reportId = $response->json('data.id');

    $this->assertDatabaseHas('report_activities', [
        'report_id' => $reportId,
        'action' => 'submitted',
        'actor_type' => 'recipient',
        'actor_id' => $recipient->id,
    ]);
});

test('operator must provide a reason when rejecting a report', function () {
    $recipient = Recipient::factory()->create();
    $operator = Operator::factory()->create([
        'status' => OperatorStatus::Active,
    ]);

    $report = Report::create([
        'recipient_id' => $recipient->id,
        'title' => 'Emergency Report',
        'location' => 'Library area',
        'urgency' => 'critical',
        'status' => 'pending',
        'latitude' => 14.123456,
        'longitude' => 121.654321,
        'profile' => 'Student | BSIT',
        'details' => 'Need help',
    ]);

    $response = $this->actingAs($operator, 'operator')
        ->patchJson("/api/operator/reports/{$report->id}/status", [
            'status' => 'rejected',
        ]);

    $response->assertUnprocessable()
        ->assertJsonValidationErrors(['reason']);
});

test('operator can reject a report with a reason and recipient can see it', function () {
    $recipient = Recipient::factory()->create();
    $operator = Operator::factory()->create([
        'status' => OperatorStatus::Active,
        'first_name' => 'Op',
        'last_name' => 'Erator',
    ]);

    $report = Report::create([
        'recipient_id' => $recipient->id,
        'title' => 'Emergency Report',
        'location' => 'Library area',
        'urgency' => 'critical',
        'status' => 'pending',
        'latitude' => 14.123456,
        'longitude' => 121.654321,
        'profile' => 'Student | BSIT',
        'details' => 'Need help',
    ]);

    $response = $this->actingAs($operator, 'operator')
        ->patchJson("/api/operator/reports/{$report->id}/status", [
            'status' => 'rejected',
            'reason' => 'Duplicate report / no emergency found.',
        ]);

    $response->assertOk()
        ->assertJsonPath('data.status', 'rejected')
        ->assertJsonPath('data.rejection_reason', 'Duplicate report / no emergency found.');

    $this->assertDatabaseHas('reports', [
        'id' => $report->id,
        'status' => 'rejected',
        'rejection_reason' => 'Duplicate report / no emergency found.',
    ]);

    $this->assertDatabaseHas('report_activities', [
        'report_id' => $report->id,
        'action' => 'rejected',
        'actor_type' => 'operator',
    ]);

    $recipientResponse = $this->actingAs($recipient, 'recipient')->getJson('/api/recipient/reports');
    $recipientResponse->assertOk()
        ->assertJsonPath('data.0.rejection_reason', 'Duplicate report / no emergency found.');
});
