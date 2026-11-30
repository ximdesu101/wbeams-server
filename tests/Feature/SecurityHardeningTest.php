<?php

use App\Models\Operator\Alert;
use App\Models\Recipient\Recipient;
use App\Models\Recipient\Report;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

test('media endpoint rejects invalid signatures and serves valid signed files', function () {
    Storage::fake('local');
    Storage::disk('local')->put('profiles/operators/test.jpg', 'file-content');

    $validUrl = URL::temporarySignedRoute('media.show', now()->addMinutes(5), [
        'path' => 'profiles/operators/test.jpg',
        'disk' => 'local',
    ]);

    $this->get($validUrl)
        ->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    $this->get('/api/media?path=profiles/operators/test.jpg&disk=local')
        ->assertForbidden();
});

test('media endpoint blocks path traversal and disallowed prefixes', function () {
    $url = URL::temporarySignedRoute('media.show', now()->addMinutes(5), [
        'path' => '../.env',
        'disk' => 'local',
    ]);

    $this->get($url)->assertNotFound();

    $url = URL::temporarySignedRoute('media.show', now()->addMinutes(5), [
        'path' => 'private/secret.txt',
        'disk' => 'local',
    ]);

    $this->get($url)->assertNotFound();
});

test('recipient report upload rejects disallowed media mime type', function () {
    Storage::fake('local');
    $recipient = Recipient::factory()->student()->create();

    $payload = [
        'title' => 'Test report',
        'location' => 'University gate area',
        'urgency' => 'high',
        'latitude' => 11.982806,
        'longitude' => 124.817722,
        'video' => UploadedFile::fake()->create('bad.exe', 100, 'application/octet-stream'),
    ];

    $this->actingAs($recipient, 'recipient')
        ->post('/api/recipient/reports', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('video');
});

test('recipient report store uses canonical campus coordinates', function () {
    Storage::fake('local');
    $recipient = Recipient::factory()->student()->create();

    $this->actingAs($recipient, 'recipient')
        ->postJson('/api/recipient/reports', [
            'title' => 'Canonical coords',
            'location' => 'University gate area',
            'urgency' => 'high',
            'latitude' => 0,
            'longitude' => 0,
        ])
        ->assertCreated()
        ->assertJsonPath('data.location', 'University gate area')
        ->assertJsonPath('data.latitude', 11.982806)
        ->assertJsonPath('data.longitude', 124.817722);
});

test('recipient alert and report lists return paginated shape', function () {
    $recipient = Recipient::factory()->student()->create();
    Alert::factory()->create([
        'target_roles' => [$recipient->role],
        'sent_at' => now(),
    ]);
    Report::create([
        'recipient_id' => $recipient->id,
        'title' => 'Report',
        'location' => 'University gate area',
        'urgency' => 'low',
        'status' => 'pending',
        'latitude' => 11.982806,
        'longitude' => 124.817722,
    ]);

    $alertsResponse = $this->actingAs($recipient, 'recipient')
        ->getJson('/api/recipient/alerts')
        ->assertOk();

    expect($alertsResponse->json('data'))->toBeArray()
        ->and($alertsResponse->json('current_page'))->toBe(1)
        ->and($alertsResponse->json('total'))->toBe(1);

    $reportsResponse = $this->actingAs($recipient, 'recipient')
        ->getJson('/api/recipient/reports')
        ->assertOk();

    expect($reportsResponse->json('data'))->toBeArray()
        ->and($reportsResponse->json('current_page'))->toBe(1)
        ->and($reportsResponse->json('total'))->toBe(1);
});
