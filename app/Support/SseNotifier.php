<?php

namespace App\Support;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Cache;

class SseNotifier
{
    /**
     * SSE channel timestamps are stored in cache. In multi-instance deployments,
     * use a shared cache store (e.g. Redis/database) so all instances observe updates.
     */
    public const CHANNELS = [
        'emergency-categories',
        'alert-types',
        'access-requests',
        'masterlist',
        'operators',
        'recipient-alerts',
        'alerts',
        'reports',
        'recipients',
    ];

    /** Channels streamed on GET /admin/sse */
    public const ADMIN_CHANNELS = [
        'emergency-categories',
        'alert-types',
        'access-requests',
        'masterlist',
        'operators',
        'alerts',
        'reports',
        'recipients',
    ];

    /** Channels streamed on GET /operator/sse */
    public const OPERATOR_CHANNELS = [
        'emergency-categories',
        'alert-types',
        'alerts',
        'reports',
    ];

    /** Channels streamed on GET /recipient/sse */
    public const RECIPIENT_CHANNELS = [
        'recipient-alerts',
        'reports',
    ];

    public static function touch(string $channel): void
    {
        self::cache()->put("sse:{$channel}:updated_at", now()->toISOString(), now()->addHour());
    }

    public static function lastUpdated(string $channel): ?string
    {
        return self::cache()->get("sse:{$channel}:updated_at");
    }

    private static function cache(): Repository
    {
        $store = config('sse.cache_store');

        return $store ? Cache::store($store) : Cache::store();
    }
}
