<?php

namespace App\Http\Middleware;

use App\Services\SystemSettingsService;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class RefreshSessionExpiry
{
    /**
     * Slide a bearer token's expiry forward on activity so the configured
     * session timeout behaves as an inactivity window rather than a hard
     * lifetime from login.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $timeoutMinutes = SystemSettingsService::sessionTimeoutMinutes();
            $now = now();
            $expiresAt = $token->expires_at;

            // Refresh only when under half the window remains to avoid a DB
            // write on every single request.
            if (! $expiresAt || $now->diffInMinutes($expiresAt, false) < ($timeoutMinutes / 2)) {
                $token->forceFill([
                    'expires_at' => $now->copy()->addMinutes($timeoutMinutes),
                ])->save();
            }
        }

        return $next($request);
    }
}
