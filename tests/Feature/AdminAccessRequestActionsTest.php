<?php

use App\Models\Admin\Admin;
use App\Models\Admin\Masterlist;
use App\Models\Recipient\AccessRequest;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Admin::create([
        'first_name' => 'Admin',
        'last_name' => 'User',
        'email' => 'admin@example.com',
        'password' => 'password',
    ]);
});

test('admin cannot approve an access request twice', function () {
    Mail::fake();

    $admin = Admin::first();
    $accessRequest = AccessRequest::create([
        'id_number' => '2024-0001',
        'first_name' => 'Juan',
        'last_name' => 'Cruz',
        'email' => 'juan@example.com',
        'status' => 'pending',
    ]);

    $this->actingAs($admin, 'admin')
        ->patchJson("/api/admin/access-requests/{$accessRequest->id}/approve", [
            'role' => 'student',
            'student_program' => 'BSIT',
            'student_year' => '1st year',
        ])
        ->assertOk()
        ->assertJsonPath('data.status', 'approved');

    expect(Masterlist::where('id_number', '2024-0001')->count())->toBe(1);

    $this->actingAs($admin, 'admin')
        ->patchJson("/api/admin/access-requests/{$accessRequest->id}/approve", [
            'role' => 'student',
            'student_program' => 'BSIT',
            'student_year' => '1st year',
        ])
        ->assertStatus(409);

    expect(Masterlist::where('id_number', '2024-0001')->count())->toBe(1);
});

test('admin cannot reject a processed access request', function () {
    Mail::fake();

    $admin = Admin::first();
    $accessRequest = AccessRequest::create([
        'id_number' => '2024-0002',
        'first_name' => 'Maria',
        'last_name' => 'Santos',
        'email' => 'maria@example.com',
        'status' => 'pending',
    ]);

    $this->actingAs($admin, 'admin')
        ->patchJson("/api/admin/access-requests/{$accessRequest->id}/reject")
        ->assertOk()
        ->assertJsonPath('data.status', 'rejected');

    $this->actingAs($admin, 'admin')
        ->patchJson("/api/admin/access-requests/{$accessRequest->id}/reject")
        ->assertStatus(409);
});
