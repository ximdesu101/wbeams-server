<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    if (! Route::has('dashboard')) {
        $this->markTestSkipped('Web starter routes are disabled in this deployment.');
    }
});

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});
