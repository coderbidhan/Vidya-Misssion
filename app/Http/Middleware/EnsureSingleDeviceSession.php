<?php

namespace App\Http\Middleware;

use App\Services\DeviceSessionService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\TransientToken;
use Symfony\Component\HttpFoundation\Response;

class EnsureSingleDeviceSession
{
    public function __construct(private readonly DeviceSessionService $deviceSessionService) {}

    /**
     * Handle an incoming request.
     * Enforce single-device session policy for authenticated users.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $bearer = $request->bearerToken();
        $inTests = app()->runningUnitTests();

        // In unit/feature test runs, the Sanctum guard singleton can retain a user across
        // multiple requests in the same PHP process; preserve strict per-request checks there.
        if ($inTests && $bearer && str_contains($bearer, '|')) {
            [$bearerId] = explode('|', $bearer, 2);
            if (ctype_digit($bearerId) && $this->deviceSessionService->isTokenSuperseded((int) $bearerId)) {
                if (Auth::guard('sanctum')->check()) {
                    Auth::guard('sanctum')->forgetUser();
                }

                return $this->sessionReplacedResponse();
            }
        }

        $user = $request->user();

        if ($inTests && $user && $bearer && str_contains($bearer, '|')) {
            [$bearerId] = explode('|', $bearer, 2);
            $currentToken = $user->currentAccessToken();
            if ($currentToken && ! ($currentToken instanceof TransientToken) && (int) $currentToken->id !== (int) $bearerId) {
                Auth::guard('sanctum')->forgetUser();
                $user = Auth::guard('sanctum')->user();
                $request->setUserResolver(fn () => $user);
            }
        }

        if (! $user) {
            return $next($request);
        }

        // Deactivated account check
        if ($user->is_active === false) {
            return response()->json([
                'success' => false,
                'message' => 'Your account has been deactivated. Contact support.',
                'code' => 'ACCOUNT_DEACTIVATED',
            ], Response::HTTP_FORBIDDEN);
        }

        $currentToken = $user->currentAccessToken();

        // Bypass check for Sanctum TransientToken (mocked tokens in automated testing)
        if ($currentToken instanceof TransientToken || ! $currentToken || ! isset($currentToken->id)) {
            return $next($request);
        }

        $tokenId = (int) $currentToken->id;

        // Fast path for production: Sanctum just verified the token in personal_access_tokens;
        // if it matches the user's current active device token ID, no extra DB/cache queries are needed.
        if (! $inTests && (int) $user->current_device_token_id === $tokenId) {
            return $next($request);
        }

        // In tests, verify the token hasn't been deleted in DB while cached in memory
        if ($inTests && ($currentToken->exists === false || ! PersonalAccessToken::where('id', $tokenId)->exists())) {
            if (Auth::guard('sanctum')->check()) {
                Auth::guard('sanctum')->forgetUser();
            }

            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], Response::HTTP_UNAUTHORIZED);
        }

        // Backward compatibility for pre-existing tokens: adopt if not set
        if ($user->current_device_token_id === null) {
            $user->update(['current_device_token_id' => $tokenId]);

            return $next($request);
        }

        // Authoritative check: ensure presented token ID matches active device session
        if (! $this->deviceSessionService->isTokenActive($user, $tokenId)) {
            $currentToken->delete();

            return $this->sessionReplacedResponse();
        }

        return $next($request);
    }

    private function sessionReplacedResponse(): Response
    {
        return response()->json([
            'success' => false,
            'message' => 'Your account has been logged in on another device. Please log in again.',
            'code' => 'SESSION_REPLACED',
        ], Response::HTTP_UNAUTHORIZED);
    }
}
