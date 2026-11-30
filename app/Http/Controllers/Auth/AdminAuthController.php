<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminLoginRequest;
use App\Models\Admin\Admin;
use App\Services\SystemSettingsService;
use App\Services\UserLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

class AdminAuthController extends Controller
{
    // ============================================================
    // 1. AUTH / LOGIN - Authenticate admin and issue token
    // ============================================================

    /**
     * Authenticate an admin user and issue a Sanctum token
     * Implements configurable failed-attempt throttling.
     */
    public function login(AdminLoginRequest $request): JsonResponse
    {
        $throttleKey = 'admin-login:'.strtolower($request->email).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, SystemSettingsService::maxLoginAttempts())) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return response()->json([
                'message' => "Too many login attempts. Please try again in {$seconds} seconds.",
            ], 429);
        }

        $admin = Admin::where('email', $request->email)->first();

        $passwordValid = Hash::check(
            $request->password,
            $admin->password ?? '$2y$10$invalidplaceholderhashvalueeeeeeeeeeeeeeeeeeeeeeeeeeeeeeeee'
        );

        if (! $admin || ! $passwordValid) {
            RateLimiter::hit($throttleKey, SystemSettingsService::loginLockoutSeconds());

            return response()->json([
                'message' => 'Invalid credentials.',
            ], 401);
        }

        RateLimiter::clear($throttleKey);

        UserLogService::log($admin, 'Logged in');

        $token = $admin->createToken(
            'admin-token',
            ['*'],
            now()->addMinutes(SystemSettingsService::sessionTimeoutMinutes())
        )->plainTextToken;

        return response()->json([
            'message' => 'Login successful.',
            'token' => $token,
            'admin' => [
                'first_name' => $admin->first_name,
                'last_name' => $admin->last_name,
                'email' => $admin->email,
            ],
        ]);
    }

    // ============================================================
    // 2. AUTH / ME - Get authenticated admin profile
    // ============================================================

    /**
     * Get the currently authenticated admin user
     */
    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'admin' => $request->user(),
        ]);
    }

    // ============================================================
    // 3. AUTH / LOGOUT - Revoke current access token
    // ============================================================

    /**
     * Logout the authenticated admin by revoking their current token
     */
    public function logout(Request $request): JsonResponse
    {
        /** @var Admin $user */
        $user = $request->user();
        $user->currentAccessToken()?->delete();

        UserLogService::log($user, 'Logged out');

        return response()->json([
            'message' => 'Logged out successfully.',
        ]);
    }
}
