<?php

use App\Models\Recipient\Recipient;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function recipientProfilePayload(array $overrides = []): array
{
    return array_merge([
        'first_name' => 'Juan',
        'middle_name' => 'Dela',
        'last_name' => 'Cruz',
        'contact_number' => '09171234567',
        'email' => 'juan.cruz@example.com',
    ], $overrides);
}

test('recipient can update their profile information', function () {
    $recipient = Recipient::factory()->student()->create();

    $this->actingAs($recipient, 'recipient')
        ->patchJson('/api/recipient/profile', recipientProfilePayload())
        ->assertOk()
        ->assertJsonPath('data.first_name', 'Juan')
        ->assertJsonPath('data.middle_name', 'Dela')
        ->assertJsonPath('data.last_name', 'Cruz')
        ->assertJsonPath('data.email', 'juan.cruz@example.com')
        ->assertJsonPath('data.contact_number', '09171234567');

    expect($recipient->fresh()->email)->toBe('juan.cruz@example.com');
});

test('recipient can upload replace and remove their profile photo', function () {
    Storage::fake('local');

    $recipient = Recipient::factory()->student()->create();

    $response = $this->actingAs($recipient, 'recipient')
        ->patch('/api/recipient/profile', array_merge(recipientProfilePayload(), [
            'photo' => UploadedFile::fake()->image('first.jpg', 240, 240),
        ]))
        ->assertOk();

    $firstPath = $response->json('data.photo');

    expect($firstPath)->toStartWith('profiles/recipients/')
        ->and(Storage::disk('local')->exists($firstPath))->toBeTrue()
        ->and($response->json('data.photo_url'))->toContain('/api/media')
        ->and($response->json('data.photo_url'))->toContain('signature=');

    $replacementResponse = $this->actingAs($recipient, 'recipient')
        ->patch('/api/recipient/profile', array_merge(recipientProfilePayload(), [
            'photo' => UploadedFile::fake()->image('second.png', 240, 240),
        ]))
        ->assertOk();

    $secondPath = $replacementResponse->json('data.photo');

    expect($secondPath)->not->toBe($firstPath)
        ->and(Storage::disk('local')->exists($firstPath))->toBeFalse()
        ->and(Storage::disk('local')->exists($secondPath))->toBeTrue();

    $this->actingAs($recipient, 'recipient')
        ->patchJson('/api/recipient/profile', array_merge(recipientProfilePayload(), [
            'remove_photo' => true,
        ]))
        ->assertOk()
        ->assertJsonPath('data.photo', null)
        ->assertJsonPath('data.photo_url', null);

    expect(Storage::disk('local')->exists($secondPath))->toBeFalse();
});

test('recipient profile rejects invalid contact numbers', function () {
    $recipient = Recipient::factory()->student()->create();

    $this->actingAs($recipient, 'recipient')
        ->patchJson('/api/recipient/profile', recipientProfilePayload([
            'contact_number' => '091712345678',
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('contact_number');
});
