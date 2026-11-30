<?php

use App\Enums\OperatorStatus;
use App\Models\Operator\Operator;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

test('operator forgot password route is available and sends reset link for active operator', function () {
    Mail::fake();

    $operator = Operator::factory()->create([
        'email' => 'operator@example.com',
        'status' => OperatorStatus::Active,
    ]);

    $this->postJson('/api/operator/forgot-password', [
        'email' => 'operator@example.com',
    ])->assertOk()
        ->assertJsonPath('status', 'sent');

    $operator->refresh();

    expect($operator->password_reset_token)->not->toBeNull()
        ->and($operator->password_reset_token_expires_at)->not->toBeNull();
});

test('operator can validate and reset password using exposed routes', function () {
    $operator = Operator::factory()->create([
        'status' => OperatorStatus::Active,
        'password' => 'old-password',
    ]);

    $plainToken = Str::random(64);
    $operator->update([
        'password_reset_token' => hash('sha256', $plainToken),
        'password_reset_token_expires_at' => now()->addMinutes(30),
    ]);

    $this->getJson('/api/operator/validate-reset-token?token='.$plainToken)
        ->assertOk()
        ->assertJsonPath('status', 'valid')
        ->assertJsonPath('data.email', $operator->email);

    $this->postJson('/api/operator/reset-password', [
        'token' => $plainToken,
        'password' => 'NewPassword123!',
        'password_confirmation' => 'NewPassword123!',
    ])->assertOk()
        ->assertJsonPath('status', 'reset');

    $operator->refresh();

    expect(Hash::check('NewPassword123!', $operator->password))->toBeTrue()
        ->and($operator->password_reset_token)->toBeNull()
        ->and($operator->password_reset_token_expires_at)->toBeNull();
});

test('operator reset route rejects invalid token', function () {
    $this->postJson('/api/operator/reset-password', [
        'token' => 'invalid-token',
        'password' => 'NewPassword123!',
        'password_confirmation' => 'NewPassword123!',
    ])->assertNotFound()
        ->assertJsonPath('status', 'invalid');
});
