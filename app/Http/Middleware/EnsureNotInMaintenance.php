<?php

namespace App\Http\Middleware;

use App\Services\SystemSettingsService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureNotInMaintenance
{
    /**
     * Keep admin access available while blocking operator and recipient APIs.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (SystemSettingsService::isMaintenanceMode()) {
            return response()->json([
                'message' => 'The system is currently under maintenance. Please try again later.',
            ], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        return $next($request);
    }
}
