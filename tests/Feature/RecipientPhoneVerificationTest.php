<?php

use App\Models\Recipient\Recipient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;

function phoneOtpKeyFor(int $recipientId): string
{
    return 'recipient-phone-otp:'.$recipientId;
}

beforeEach(function () {
    config([
        'services.philsms.api_token' => 'test-api-token',
        'services.philsms.sender_id' => 'WBEAMS',
        'services.philsms.endpoint' => 'https://app.philsms.com/api/v3/sms/send',
    ]);

    Http::fake([
        'app.philsms.com/*' => Http::response(['status' => 'success', 'data' => []], 200),
    ]);
});

test('recipient can request a phone verification code by sms', function () {
    $recipient = Recipient::factory()->student()->create([
        'contact_number' => '09171234567',
    ]);

    $this->actingAs($recipient, 'recipient')
        ->postJson('/api/recipient/phone/send-code')
        ->assertOk()
        ->assertJsonPath('message', 'Verification code sent via SMS.');

    $sentCode = null;

    Http::assertSent(function ($request) use (&$sentCode) {
        $data = $request->data();

        if (preg_match('/code is (\d{6})/', $data['message'] ?? '', $matches) === 1) {
            $sentCode = $matches[1];
        }

        return $data['recipient'] === '+639171234567'
            && $data['sender_id'] === 'WBEAMS'
            && $data['type'] === 'plain'
            && $sentCode !== null;
    });

    $otp = Cache::get(phoneOtpKeyFor($recipient->id));

    expect($otp)->toBeArray()
        ->and(Hash::check($sentCode, $otp['code_hash']))->toBeTrue()
        ->and($otp['contact_number'])->toBe('09171234567');
});

test('recipient can verify their phone number with a valid sms code', function () {
    $recipient = Recipient::factory()->student()->create([
        'contact_number' => '09171234567',
    ]);

    Cache::put(phoneOtpKeyFor($recipient->id), [
        'code_hash' => Hash::make('123456'),
        'contact_number' => $recipient->contact_number,
    ], now()->addMinutes(10));

    $this->actingAs($recipient, 'recipient')
        ->postJson('/api/recipient/phone/verify-code', ['code' => '123456'])
        ->assertOk()
        ->assertJsonPath('verified', true)
        ->assertJsonPath('data.phone_verified', true);

    expect($recipient->fresh()->phone_verified_at)->not->toBeNull()
        ->and(Cache::has(phoneOtpKeyFor($recipient->id)))->toBeFalse();
});

test('recipient cannot verify their phone number with an invalid code', function () {
    $recipient = Recipient::factory()->student()->create([
        'contact_number' => '09171234567',
    ]);

    Cache::put(phoneOtpKeyFor($recipient->id), [
        'code_hash' => Hash::make('123456'),
        'contact_number' => $recipient->contact_number,
    ], now()->addMinutes(10));

    $this->actingAs($recipient, 'recipient')
        ->postJson('/api/recipient/phone/verify-code', ['code' => '999999'])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'The verification code is invalid or expired. Please request a new code.');

    expect($recipient->fresh()->phone_verified_at)->toBeNull()
        ->and(Cache::has(phoneOtpKeyFor($recipient->id)))->toBeTrue();
});

test('changing the contact number resets phone verification', function () {
    $recipient = Recipient::factory()->student()->create([
        'contact_number' => '09171234567',
        'phone_verified_at' => now(),
    ]);

    Cache::put(phoneOtpKeyFor($recipient->id), [
        'code_hash' => Hash::make('123456'),
        'contact_number' => $recipient->contact_number,
    ], now()->addMinutes(10));

    $this->actingAs($recipient, 'recipient')
        ->patchJson('/api/recipient/profile', [
            'first_name' => $recipient->first_name,
            'middle_name' => $recipient->middle_name,
            'last_name' => $recipient->last_name,
            'contact_number' => '09181234567',
            'email' => $recipient->email,
        ])
        ->assertOk()
        ->assertJsonPath('data.contact_number', '09181234567')
        ->assertJsonPath('data.phone_verified', false);

    expect($recipient->fresh()->phone_verified_at)->toBeNull()
        ->and(Cache::has(phoneOtpKeyFor($recipient->id)))->toBeFalse();
});

test('recipient me endpoint exposes phone verification status', function () {
    $verified = Recipient::factory()->student()->create([
        'phone_verified_at' => now(),
    ]);
    $unverified = Recipient::factory()->student()->create();

    $this->actingAs($verified, 'recipient')
        ->getJson('/api/recipient/me')
        ->assertOk()
        ->assertJsonPath('data.phone_verified', true);

    $this->actingAs($unverified, 'recipient')
        ->getJson('/api/recipient/me')
        ->assertOk()
        ->assertJsonPath('data.phone_verified', false);
});

test('sms delivery failure does not leave a usable verification code', function () {
    config([
        'services.philsms.endpoint' => 'https://failing.philsms.test/api/v3/sms/send',
    ]);

    Http::fake([
        'failing.philsms.test/*' => Http::response(['status' => 'error', 'message' => 'Rejected'], 400),
    ]);

    $recipient = Recipient::factory()->student()->create([
        'contact_number' => '09171234567',
    ]);

    $this->actingAs($recipient, 'recipient')
        ->postJson('/api/recipient/phone/send-code')
        ->assertStatus(502)
        ->assertJsonPath('message', 'Unable to send the verification code via SMS. Please try again later.')
        ->assertJsonPath('error_code', 'SMS_DELIVERY_FAILED');

    expect(Cache::has(phoneOtpKeyFor($recipient->id)))->toBeFalse();
});
