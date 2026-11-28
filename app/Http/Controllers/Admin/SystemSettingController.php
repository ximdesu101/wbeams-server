<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\SystemSettingsService;
use App\Services\UserLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SystemSettingController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => SystemSettingsService::all(),
        ]);
    }

    /**
     * Public-facing site identity used by the recipient landing page.
     */
    public function publicIndex(): JsonResponse
    {
        $settings = SystemSettingsService::all();

        return response()->json([
            'data' => [
                SystemSettingsService::SITE_NAME => $settings[SystemSettingsService::SITE_NAME],
                SystemSettingsService::SITE_EMAIL => $settings[SystemSettingsService::SITE_EMAIL],
                SystemSettingsService::SITE_CONTACT_NUMBER => $settings[SystemSettingsService::SITE_CONTACT_NUMBER],
            ],
        ]);
    }

    /**
     * Let client apps detect maintenance mode without an authenticated session.
     */
    public function maintenanceStatus(): JsonResponse
    {
        return response()->json([
            'data' => [
                SystemSettingsService::MAINTENANCE_MODE => SystemSettingsService::isMaintenanceMode(),
            ],
        ]);
    }

    public function updateSite(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'site_name' => ['required', 'string', 'max:255'],
            'site_email' => ['required', 'email', 'max:255'],
            'site_contact_number' => ['required', 'string', 'regex:/^09\d{9}$/'],
        ], [
            'site_contact_number.regex' => 'Site contact number must be 11 digits (e.g. 09171234567).',
        ]);

        $before = SystemSettingsService::all();
        $settings = SystemSettingsService::update($validated);
        $this->logChanges($request, 'Updated site settings', $before, $settings, array_keys($validated));

        return response()->json([
            'message' => 'Site settings saved successfully.',
            'data' => $settings,
        ]);
    }

    public function updateSession(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'session_timeout' => ['required', 'integer', 'min:1', 'max:10080'],
            'max_login_attempts' => ['required', 'integer', 'min:1', 'max:100'],
            'login_lockout_seconds' => ['sometimes', 'integer', 'min:1', 'max:86400'],
        ]);

        $before = SystemSettingsService::all();
        $settings = SystemSettingsService::update($validated);
        $this->logChanges($request, 'Updated session settings', $before, $settings, array_keys($validated));

        return response()->json([
            'message' => 'Session settings saved successfully.',
            'data' => $settings,
        ]);
    }

    public function toggleMaintenance(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'maintenance_mode' => ['required', 'boolean'],
        ]);

        $before = SystemSettingsService::all();
        $settings = SystemSettingsService::update($validated);
        $this->logChanges($request, 'Updated maintenance mode', $before, $settings, ['maintenance_mode']);

        return response()->json([
            'message' => $settings['maintenance_mode']
                ? 'System maintenance enabled.'
                : 'System maintenance disabled.',
            'data' => $settings,
        ]);
    }

    /**
     * Record only the values that actually changed, excluding the actor's token.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @param  array<int, string>  $keys
     */
    private function logChanges(Request $request, string $label, array $before, array $after, array $keys): void
    {
        $changes = [];

        foreach ($keys as $key) {
            if (($before[$key] ?? null) === ($after[$key] ?? null)) {
                continue;
            }

            $changes[] = sprintf(
                '%s: %s -> %s',
                $key,
                $this->formatValue($before[$key] ?? null),
                $this->formatValue($after[$key] ?? null)
            );
        }

        if ($changes === []) {
            return;
        }

        UserLogService::log($request->user(), $label.' ('.implode(', ', $changes).')');
    }

    private function formatValue(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            is_null($value) => 'null',
            default => (string) $value,
        };
    }
}
