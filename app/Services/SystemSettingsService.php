<?php

namespace App\Services;

use App\Models\Admin\SystemSetting;
use Illuminate\Database\QueryException;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SystemSettingsService
{
    public const SITE_NAME = 'site_name';

    public const SITE_EMAIL = 'site_email';

    public const SITE_CONTACT_NUMBER = 'site_contact_number';

    public const MAINTENANCE_MODE = 'maintenance_mode';

    public const SESSION_TIMEOUT = 'session_timeout';

    public const MAX_LOGIN_ATTEMPTS = 'max_login_attempts';

    public const LOGIN_LOCKOUT_SECONDS = 'login_lockout_seconds';

    private const CACHE_KEY = 'system_settings.values';

    private const MEMORY_KEY = 'system_settings.memoized';

    /** @var array<string, string> */
    private const DEFAULTS = [
        self::SITE_NAME => 'Wbeams-SJC',
        self::SITE_EMAIL => 'Wbeams@gmail.com',
        self::SITE_CONTACT_NUMBER => '09123456789',
        self::MAINTENANCE_MODE => '0',
        self::SESSION_TIMEOUT => '60',
        self::MAX_LOGIN_ATTEMPTS => '5',
        self::LOGIN_LOCKOUT_SECONDS => '60',
    ];

    /**
     * Get every setting with its runtime type, falling back to defaults.
     *
     * @return array{site_name: string, site_email: string, site_contact_number: string, maintenance_mode: bool, session_timeout: int, max_login_attempts: int, login_lockout_seconds: int}
     */
    public static function all(): array
    {
        $stored = self::storedValues();

        return [
            self::SITE_NAME => (string) ($stored[self::SITE_NAME] ?? self::DEFAULTS[self::SITE_NAME]),
            self::SITE_EMAIL => (string) ($stored[self::SITE_EMAIL] ?? self::DEFAULTS[self::SITE_EMAIL]),
            self::SITE_CONTACT_NUMBER => (string) ($stored[self::SITE_CONTACT_NUMBER] ?? self::DEFAULTS[self::SITE_CONTACT_NUMBER]),
            self::MAINTENANCE_MODE => filter_var(
                $stored[self::MAINTENANCE_MODE] ?? self::DEFAULTS[self::MAINTENANCE_MODE],
                FILTER_VALIDATE_BOOLEAN
            ),
            self::SESSION_TIMEOUT => max(1, (int) ($stored[self::SESSION_TIMEOUT] ?? self::DEFAULTS[self::SESSION_TIMEOUT])),
            self::MAX_LOGIN_ATTEMPTS => max(1, (int) ($stored[self::MAX_LOGIN_ATTEMPTS] ?? self::DEFAULTS[self::MAX_LOGIN_ATTEMPTS])),
            self::LOGIN_LOCKOUT_SECONDS => max(1, (int) ($stored[self::LOGIN_LOCKOUT_SECONDS] ?? self::DEFAULTS[self::LOGIN_LOCKOUT_SECONDS])),
        ];
    }

    public static function isMaintenanceMode(): bool
    {
        return self::all()[self::MAINTENANCE_MODE];
    }

    public static function siteName(): string
    {
        return self::all()[self::SITE_NAME];
    }

    public static function siteEmail(): string
    {
        return self::all()[self::SITE_EMAIL];
    }

    public static function siteContactNumber(): string
    {
        return self::all()[self::SITE_CONTACT_NUMBER];
    }

    /**
     * Sender identity for outgoing mail, read at send time so saved changes apply immediately.
     */
    public static function mailFromAddress(): Address
    {
        return new Address(self::siteEmail(), self::siteName());
    }

    /**
     * Inactivity window in minutes used for newly issued tokens and sliding refreshes.
     */
    public static function sessionTimeoutMinutes(): int
    {
        return self::all()[self::SESSION_TIMEOUT];
    }

    /**
     * Failed sign-in attempts allowed before a login key is throttled.
     */
    public static function maxLoginAttempts(): int
    {
        return self::all()[self::MAX_LOGIN_ATTEMPTS];
    }

    /**
     * Seconds a failed login key remains throttled.
     */
    public static function loginLockoutSeconds(): int
    {
        return self::all()[self::LOGIN_LOCKOUT_SECONDS];
    }

    /**
     * Persist only known keys, then return the complete settings payload.
     *
     * @param  array<string, scalar|null>  $values
     * @return array{site_name: string, site_email: string, site_contact_number: string, maintenance_mode: bool, session_timeout: int, max_login_attempts: int, login_lockout_seconds: int}
     */
    public static function update(array $values): array
    {
        DB::transaction(function () use ($values) {
            foreach ($values as $key => $value) {
                if (! array_key_exists($key, self::DEFAULTS)) {
                    continue;
                }

                SystemSetting::query()->updateOrCreate(
                    ['key' => $key],
                    ['value' => $value === null ? null : (string) $value]
                );
            }
        });

        Cache::forget(self::CACHE_KEY);
        self::flushMemoryCache();

        return self::all();
    }

    /**
     * Clear the per-request in-memory cache (useful in tests or long-lived workers).
     */
    public static function flushMemoryCache(): void
    {
        if (app()->bound(self::MEMORY_KEY)) {
            app()->forgetInstance(self::MEMORY_KEY);
        }
    }

    /**
     * Cached key/value pairs with a safe fallback before the table is migrated.
     * Scoped to the current application container so state never leaks across
     * requests (Octane/FPM) or test cases.
     *
     * @return array<string, string>
     */
    private static function storedValues(): array
    {
        $app = app();
        if ($app->bound(self::MEMORY_KEY)) {
            /** @var array<string, string> */
            return $app->make(self::MEMORY_KEY);
        }

        try {
            $values = Cache::remember(self::CACHE_KEY, now()->addMinutes(5), function () {
                return SystemSetting::query()->pluck('value', 'key')->all();
            });
            $app->instance(self::MEMORY_KEY, $values);

            return $values;
        } catch (QueryException) {
            // The table may not exist yet; callers fall back to defaults.
            return [];
        }
    }
}
