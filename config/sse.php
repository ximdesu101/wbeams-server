<?php

return [

    /*
    |--------------------------------------------------------------------------
    | SSE Connection Max Duration (seconds)
    |--------------------------------------------------------------------------
    |
    | Maximum time a single SSE HTTP connection is held before the server closes
    | it. Shorter durations recycle PHP workers more often; clients should
    | auto-reconnect. For high concurrency, use a dedicated realtime service.
    |
    */
    'max_seconds' => (int) env('SSE_MAX_SECONDS', 120),

    /*
    |--------------------------------------------------------------------------
    | SSE Cache Store
    |--------------------------------------------------------------------------
    |
    | Cache store used for channel update timestamps. In multi-instance
    | deployments this must be a shared store (e.g. redis, database).
    |
    */
    'cache_store' => env('SSE_CACHE_STORE'),

];
