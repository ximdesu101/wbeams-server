<?php

use App\Models\Admin\Admin;
use App\Models\Admin\Masterlist;
use App\Models\Recipient\Recipient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

function samplePsgcAddress(array $overrides = []): array
{
    return array_merge([
        'region' => ['code' => '020000000', 'name' => 'Cagayan Valley'],
        'province' => ['code' => '021500000', 'name' => 'Cagayan'],
        'city_municipality' => ['code' => '022101000', 'name' => 'Tuguegarao City'],
        'barangay' => ['code' => '022101001', 'name' => 'Balzain East'],
        'street' => 'Purok 3, Maharlika Highway',
    ], $overrides);
}

test('admin can store a masterlist entry with a middle name and address', function () {
    $admin = Admin::create([
        'first_name' => 'Admin',
        'last_name' => 'User',
        'email' => 'admin@example.com',
        'password' => 'password',
    ]);
    $address = samplePsgcAddress();

    $response = $this->actingAs($admin, 'admin')->postJson('/api/admin/masterlists', [
        'id_number' => '2026-00123',
        'first_name' => 'Juan',
        'middle_name' => 'Santos',
        'last_name' => 'Dela Cruz',
        'role' => 'student',
        'student_program' => 'BSIT',
        'student_year' => '1st year',
        'address' => $address,
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.middle_name', 'Santos')
        ->assertJsonPath('data.address.region.code', '020000000')
        ->assertJsonPath('data.address.street', 'Purok 3, Maharlika Highway');

    $masterlist = Masterlist::where('id_number', '2026-00123')->firstOrFail();

    expect($masterlist->middle_name)->toBe('Santos')
        ->and($masterlist->address)->toBe($address);
});

test('verification returns the matched masterlist middle name and address', function () {
    $address = samplePsgcAddress();
    Masterlist::create([
        'id_number' => '2026-00456',
        'first_name' => 'Maria',
        'middle_name' => 'Reyes',
        'last_name' => 'Santos',
        'role' => 'faculty',
        'address' => $address,
    ]);

    $response = $this->postJson('/api/recipient/verify', [
        'id_number' => '2026-00456',
        'first_name' => 'maria',
        'middle_name' => 'Not Used For Matching',
        'last_name' => 'SANTOS',
    ]);

    $response->assertOk()
        ->assertJsonPath('verified', true)
        ->assertJsonPath('data.middle_name', 'Reyes')
        ->assertJsonPath('data.address.region.name', 'Cagayan Valley')
        ->assertJsonPath('data.address.province.code', '021500000')
        ->assertJsonPath('data.address.city_municipality.name', 'Tuguegarao City')
        ->assertJsonPath('data.address.barangay.code', '022101001')
        ->assertJsonPath('data.address.street', 'Purok 3, Maharlika Highway');
});

test('registration uses the masterlist identity and address and deletes the masterlist entry', function () {
    $masterlistAddress = samplePsgcAddress();
    $masterlist = Masterlist::create([
        'id_number' => '2026-00789',
        'first_name' => 'Juan',
        'middle_name' => 'Masterlist Middle',
        'last_name' => 'Dela Cruz',
        'role' => 'student',
        'student_program' => 'BSIT',
        'student_year' => '2nd year',
        'address' => $masterlistAddress,
    ]);
    $email = 'juan@example.com';
    Cache::put('recipient-registration-otp:'.$email, Hash::make('123456'), now()->addMinutes(10));

    $response = $this->postJson('/api/recipient/register', [
        'id_number' => '2026-00789',
        'first_name' => 'Juan',
        'last_name' => 'Dela Cruz',
        'contact_number' => '09171234567',
        'email' => $email,
        'email_code' => '123456',
        'password' => 'NewPassword123!',
        'password_confirmation' => 'NewPassword123!',
    ]);

    $response->assertCreated()
        ->assertJsonPath('data.middle_name', 'Masterlist Middle')
        ->assertJsonPath('data.address.street', 'Purok 3, Maharlika Highway');

    $recipient = Recipient::where('email', $email)->firstOrFail();

    expect($recipient->middle_name)->toBe('Masterlist Middle')
        ->and($recipient->address)->toBe($masterlistAddress)
        ->and($recipient->first_name)->toBe($masterlist->first_name)
        ->and($recipient->role)->toBe('student');

    $this->assertDatabaseMissing('masterlists', [
        'id_number' => '2026-00789',
    ]);

    $this->assertDatabaseHas('user_logs', [
        'loggable_id' => $recipient->id,
        'loggable_type' => Recipient::class,
        'activity' => 'Registered account',
    ]);
});

test('recipient registration rejects contact numbers longer than 11 digits', function () {
    Masterlist::create([
        'id_number' => '2026-00790',
        'first_name' => 'Juan',
        'middle_name' => null,
        'last_name' => 'Dela Cruz',
        'role' => 'student',
        'student_program' => 'BSIT',
        'student_year' => '2nd year',
        'address' => samplePsgcAddress(),
    ]);

    $email = 'long-contact@example.com';
    Cache::put('recipient-registration-otp:'.$email, Hash::make('123456'), now()->addMinutes(10));

    $this->postJson('/api/recipient/register', [
        'id_number' => '2026-00790',
        'first_name' => 'Juan',
        'last_name' => 'Dela Cruz',
        'contact_number' => '091712345678',
        'email' => $email,
        'email_code' => '123456',
        'password' => 'NewPassword123!',
        'password_confirmation' => 'NewPassword123!',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors('contact_number');
});
