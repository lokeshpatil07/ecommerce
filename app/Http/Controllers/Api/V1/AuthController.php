<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\User;
use App\Services\Auth\TokenService;
use App\Services\Security\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    public function __construct(private readonly TokenService $tokens)
    {
    }

    /**
     * Register a new customer account.
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $user = new User([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
            'phone' => $validated['phone'] ?? null,
            'is_active' => true,
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ]);
        $user->role = 'customer';
        $user->save();

        AuditLogger::log(
            'auth.register',
            'success',
            $user,
            'user',
            $user->public_id,
            ['role' => 'customer'],
            $request
        );

        return ApiResponse::success(
            $this->tokens->issue($user, 'storefront'),
            201
        );
    }

    /**
     * Customer login endpoint.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        return $this->authenticate($request, false);
    }

    /**
     * Admin portal login endpoint (requires staff/admin role).
     */
    public function adminLogin(LoginRequest $request): JsonResponse
    {
        return $this->authenticate($request, true);
    }

    /**
     * Shared authentication worker with per-account + per-IP throttling and security telemetry.
     */
    private function authenticate(LoginRequest $request, bool $requireAdmin): JsonResponse
    {
        $validated = $request->validated();
        $email = $validated['email'];
        $loginType = $requireAdmin ? 'admin' : 'storefront';

        $throttleKey = sprintf(
            'auth:%s:%s:%s',
            $loginType,
            hash('sha256', Str::lower($email)),
            (string) $request->ip()
        );
        $maxAttempts = $requireAdmin ? 5 : 10;

        if (RateLimiter::tooManyAttempts($throttleKey, $maxAttempts)) {
            $retryAfter = RateLimiter::availableIn($throttleKey);
            AuditLogger::log(
                'auth.login_throttled',
                'blocked',
                null,
                'user',
                null,
                ['login_type' => $loginType, 'retry_after' => $retryAfter],
                $request
            );

            return ApiResponse::error(
                'TOO_MANY_ATTEMPTS',
                "Too many login attempts. Please try again in {$retryAfter} seconds.",
                429
            );
        }

        $user = User::where('email', $email)->first();

        if (!$user || !Hash::check($validated['password'], $user->password)) {
            RateLimiter::hit($throttleKey, 300);

            Log::warning('Login failed: Invalid credentials', [
                'login_type' => $loginType,
                'ip' => $request->ip(),
            ]);

            AuditLogger::log(
                'auth.login_failed',
                'failure',
                $user,
                'user',
                $user?->public_id,
                ['login_type' => $loginType, 'reason' => 'invalid_credentials'],
                $request
            );

            return ApiResponse::error(
                'INVALID_CREDENTIALS',
                'The supplied credentials are invalid.',
                401
            );
        }

        if (!$user->is_active) {
            RateLimiter::hit($throttleKey, 300);

            AuditLogger::log(
                'auth.login_failed',
                'blocked',
                $user,
                'user',
                $user->public_id,
                ['login_type' => $loginType, 'reason' => 'inactive_account'],
                $request
            );

            return ApiResponse::error(
                'INVALID_CREDENTIALS',
                'The supplied credentials are invalid.',
                401
            );
        }

        if ($requireAdmin && !$user->isStaff()) {
            RateLimiter::hit($throttleKey, 300);

            AuditLogger::log(
                'auth.admin_login_denied',
                'forbidden',
                $user,
                'user',
                $user->public_id,
                ['reason' => 'insufficient_role'],
                $request
            );

            return ApiResponse::error(
                'INVALID_CREDENTIALS',
                'The supplied credentials are invalid.',
                401
            );
        }

        RateLimiter::clear($throttleKey);

        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        AuditLogger::log(
            'auth.login',
            'success',
            $user,
            'user',
            $user->public_id,
            ['login_type' => $loginType],
            $request
        );

        $tokens = $this->tokens->issue($user, $loginType);

        return ApiResponse::success($tokens);
    }

    /**
     * Rotate refresh token to issue a new access token.
     */
    public function refresh(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'refreshToken' => 'required|string',
        ]);

        try {
            $tokens = $this->tokens->rotate($validated['refreshToken']);
            return ApiResponse::success($tokens);
        } catch (\Throwable $e) {
            AuditLogger::log('auth.token_refresh_failed', 'failure', null, null, null, [], $request);

            return ApiResponse::error(
                'INVALID_REFRESH_TOKEN',
                'Refresh token is invalid, expired, or already used.',
                401
            );
        }
    }

    /**
     * Logout and revoke tokens.
     */
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user) {
            $user->currentAccessToken()?->delete();
            if ($request->boolean('allDevices', false)) {
                $user->tokens()->delete();
            }
            $this->tokens->revokeAll($user);

            AuditLogger::log(
                'auth.logout',
                'success',
                $user,
                'user',
                $user->public_id,
                ['all_devices' => $request->boolean('allDevices', false)],
                $request
            );
        }

        return ApiResponse::success(['loggedOut' => true]);
    }

    /**
     * Get current authenticated user profile.
     */
    public function me(Request $request): JsonResponse
    {
        return ApiResponse::success($this->tokens->userPayload($request->user()));
    }
}
