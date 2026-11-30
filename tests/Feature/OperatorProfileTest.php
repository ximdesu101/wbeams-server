<?php

use App\Models\Operator\Operator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function operatorProfilePayload(array $overrides = []): array
{
    return array_merge([
        'first_name' => 'Maria',
        'last_name' => 'Santos',
        'contact_number' => '09171234567',
        'email' => 'maria.santos@example.com',
    ], $overrides);
}

test('operator can update their profile information', function () {
    $operator = Operator::factory()->create();

    $response = $this->actingAs($operator, 'operator')
        ->patchJson('/api/operator/profile', operatorProfilePayload())
        ->assertOk()
        ->assertJsonPath('operator.first_name', 'Maria')
        ->assertJsonPath('operator.last_name', 'Santos')
        ->assertJsonPath('operator.email', 'maria.santos@example.com')
        ->assertJsonPath('operator.contact_number', '09171234567');

    expect($operator->fresh()->full_name)->toBe('Maria Santos');
});

test('operator can upload replace and remove their profile photo', function () {
    Storage::fake('local');

    $operator = Operator::factory()->create();

    $response = $this->actingAs($operator, 'operator')
        ->patch('/api/operator/profile', array_merge(operatorProfilePayload(), [
            'photo' => UploadedFile::fake()->image('first.jpg', 240, 240),
        ]))
        ->assertOk();

    $firstPath = $response->json('operator.photo');

    expect($firstPath)->toStartWith('profiles/operators/')
        ->and(Storage::disk('local')->exists($firstPath))->toBeTrue()
        ->and($response->json('operator.photo_url'))->toContain('/api/media')
        ->and($response->json('operator.photo_url'))->toContain('signature=');

    $replacementResponse = $this->actingAs($operator, 'operator')
        ->patch('/api/operator/profile', array_merge(operatorProfilePayload(), [
            'photo' => UploadedFile::fake()->image('second.png', 240, 240),
        ]))
        ->assertOk();

    $secondPath = $replacementResponse->json('operator.photo');

    expect($secondPath)->not->toBe($firstPath)
        ->and(Storage::disk('local')->exists($firstPath))->toBeFalse()
        ->and(Storage::disk('local')->exists($secondPath))->toBeTrue();

    $this->actingAs($operator, 'operator')
        ->patchJson('/api/operator/profile', array_merge(operatorProfilePayload(), [
            'remove_photo' => true,
        ]))
        ->assertOk()
        ->assertJsonPath('operator.photo', null)
        ->assertJsonPath('operator.photo_url', null);

    expect(Storage::disk('local')->exists($secondPath))->toBeFalse();
});

test('operator profile rejects invalid contact numbers', function () {
    $operator = Operator::factory()->create(['contact_number' => '09180000000']);

    $this->actingAs($operator, 'operator')
        ->patchJson('/api/operator/profile', operatorProfilePayload([
            'contact_number' => '091712345678',
        ]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('contact_number');
});
