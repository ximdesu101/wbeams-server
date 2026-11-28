<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | Comma-separated proxy IPs or CIDR ranges that may set forwarded headers.
    | Leave empty when the app is not behind a reverse proxy so that client IPs
    | used in login throttle keys cannot be spoofed via X-Forwarded-For.
    |
    */

    'proxies' => array_values(array_filter(
        array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', '')))
    )),

];
