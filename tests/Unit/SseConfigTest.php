<?php

use Tests\TestCase;

uses(TestCase::class);

test('sse max_seconds default stays below common nginx fastcgi timeout', function () {
    expect(config('sse.max_seconds'))->toBe(45);
});
