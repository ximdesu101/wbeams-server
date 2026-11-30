<?php

use Illuminate\Support\Facades\Route;

beforeEach(function () {
    if (! Route::has('home')) {
        $this->markTestSkipped('Web starter routes are disabled in this deployment.');
    }
});

test('returns a successful response', function () {
    $response = $this->get(route('home'));

    $response->assertOk();
});
