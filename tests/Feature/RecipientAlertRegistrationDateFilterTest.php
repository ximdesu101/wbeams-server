<?php

use App\Models\Operator\Alert;
use App\Models\Operator\AlertRecipientRead;
use App\Models\Recipient\Recipient;
use Illuminate\Support\Carbon;

test('newly registered recipient does not see alerts generated before registration in notification history', function () {
    $registrationDate = Carbon::parse('2026-11-21 12:00:00');

    $recipient = Recipient::factory()->student()->create([
        'created_at' => $registrationDate,
        'updated_at' => $registrationDate,
    ]);

    $oldAlert = Alert::factory()->forRoles(['student'])->create([
        'sent_at' => $registrationDate->copy()->subMinute(),
        'created_at' => $registrationDate->copy()->subMinute(),
    ]);

    $newAlert = Alert::factory()->forRoles(['student'])->create([
        'sent_at' => $registrationDate->copy()->addMinute(),
        'created_at' => $registrationDate->copy()->addMinute(),
    ]);

    $response = $this->actingAs($recipient, 'recipient')
        ->getJson('/api/recipient/alerts')
        ->assertOk();

    $ids = collect($response->json('data'))->pluck('id')->all();

    expect($ids)->toContain($newAlert->id)
        ->not->toContain($oldAlert->id);
});

test('recipient can see alerts generated on or after their registration date', function () {
    $registrationDate = Carbon::parse('2026-11-21 12:00:00');

    $recipient = Recipient::factory()->student()->create([
        'created_at' => $registrationDate,
        'updated_at' => $registrationDate,
    ]);

    $boundaryAlert = Alert::factory()->forRoles(['student'])->create([
        'sent_at' => $registrationDate->copy(),
    ]);

    $response = $this->actingAs($recipient, 'recipient')
        ->getJson('/api/recipient/alerts')
        ->assertOk();

    $ids = collect($response->json('data'))->pluck('id')->all();

    expect($ids)->toContain($boundaryAlert->id);
});

test('unread count excludes alerts generated before recipient registration', function () {
    $registrationDate = Carbon::parse('2026-11-21 12:00:00');

    $recipient = Recipient::factory()->student()->create([
        'created_at' => $registrationDate,
        'updated_at' => $registrationDate,
    ]);

    Alert::factory()->forRoles(['student'])->create([
        'sent_at' => $registrationDate->copy()->subHour(),
    ]);

    Alert::factory()->forRoles(['student'])->create([
        'sent_at' => $registrationDate->copy()->addHour(),
    ]);

    $this->actingAs($recipient, 'recipient')
        ->getJson('/api/recipient/alerts/unread-count')
        ->assertOk()
        ->assertJson(['count' => 1]);
});

test('pending alerts exclude alerts generated before recipient registration', function () {
    $registrationDate = Carbon::parse('2026-11-21 12:00:00');

    $recipient = Recipient::factory()->student()->create([
        'created_at' => $registrationDate,
        'updated_at' => $registrationDate,
    ]);

    $oldAlert = Alert::factory()->forRoles(['student'])->create([
        'sent_at' => $registrationDate->copy()->subDay(),
    ]);

    $newAlert = Alert::factory()->forRoles(['student'])->create([
        'sent_at' => $registrationDate->copy()->addDay(),
    ]);

    $response = $this->actingAs($recipient, 'recipient')
        ->getJson('/api/recipient/alerts/pending')
        ->assertOk();

    $ids = collect($response->json('data'))->pluck('id')->all();

    expect($ids)->toContain($newAlert->id)
        ->not->toContain($oldAlert->id);
});

test('mark all read does not mark alerts generated before recipient registration', function () {
    $registrationDate = Carbon::parse('2026-11-21 12:00:00');

    $recipient = Recipient::factory()->student()->create([
        'created_at' => $registrationDate,
        'updated_at' => $registrationDate,
    ]);

    $oldAlert = Alert::factory()->forRoles(['student'])->create([
        'sent_at' => $registrationDate->copy()->subDay(),
    ]);

    $newAlert = Alert::factory()->forRoles(['student'])->create([
        'sent_at' => $registrationDate->copy()->addDay(),
    ]);

    $this->actingAs($recipient, 'recipient')
        ->patchJson('/api/recipient/alerts/read-all')
        ->assertNoContent();

    expect(AlertRecipientRead::where('alert_id', $oldAlert->id)
        ->where('recipient_id', $recipient->id)
        ->exists())->toBeFalse();

    expect(AlertRecipientRead::where('alert_id', $newAlert->id)
        ->where('recipient_id', $recipient->id)
        ->exists())->toBeTrue();
});

test('recipient cannot mark a pre-registration alert as read', function () {
    $registrationDate = Carbon::parse('2026-11-21 12:00:00');

    $recipient = Recipient::factory()->student()->create([
        'created_at' => $registrationDate,
        'updated_at' => $registrationDate,
    ]);

    $oldAlert = Alert::factory()->forRoles(['student'])->create([
        'sent_at' => $registrationDate->copy()->subDay(),
    ]);

    $this->actingAs($recipient, 'recipient')
        ->patchJson("/api/recipient/alerts/{$oldAlert->id}/read")
        ->assertNotFound();

    $this->assertDatabaseMissing('alert_recipient_reads', [
        'alert_id' => $oldAlert->id,
        'recipient_id' => $recipient->id,
    ]);
});

test('existing recipients still see alerts generated before a newer recipient registered', function () {
    $existingRecipient = Recipient::factory()->student()->create([
        'created_at' => Carbon::parse('2026-01-01 00:00:00'),
        'updated_at' => Carbon::parse('2026-01-01 00:00:00'),
    ]);

    $newRecipient = Recipient::factory()->student()->create([
        'created_at' => Carbon::parse('2026-11-21 12:00:00'),
        'updated_at' => Carbon::parse('2026-11-21 12:00:00'),
    ]);

    $alert = Alert::factory()->forRoles(['student'])->create([
        'sent_at' => Carbon::parse('2026-06-01 00:00:00'),
    ]);

    $existingIds = collect($this->actingAs($existingRecipient, 'recipient')
        ->getJson('/api/recipient/alerts')
        ->assertOk()
        ->json('data'))->pluck('id')->all();

    $newIds = collect($this->actingAs($newRecipient, 'recipient')
        ->getJson('/api/recipient/alerts')
        ->assertOk()
        ->json('data'))->pluck('id')->all();

    expect($existingIds)->toContain($alert->id);
    expect($newIds)->not->toContain($alert->id);
});
