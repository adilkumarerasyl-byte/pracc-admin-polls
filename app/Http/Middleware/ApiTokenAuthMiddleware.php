<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class ApiTokenAuthMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $plainToken = $request->bearerToken();
        if ($plainToken === null || trim($plainToken) === '') {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $tokenHash = hash('sha256', $plainToken);
        /** @var ApiToken|null $apiToken */
        $apiToken = ApiToken::query()
            ->where('token_hash', $tokenHash)
            ->whereNull('revoked_at')
            ->first();

        if ($apiToken === null) {
            return response()->json(['message' => 'Invalid or revoked token.'], 401);
        }

        $limitKey = 'api-token:' . $apiToken->id;
        $maxPerMinute = (int) config('polls.api_rate_limit_per_minute', 60);

        if (RateLimiter::tooManyAttempts($limitKey, $maxPerMinute)) {
            $retryAfter = max(1, RateLimiter::availableIn($limitKey));

            return response()->json([
                'message' => 'Too many requests.',
                'retry_after' => $retryAfter,
            ], 429, ['Retry-After' => (string) $retryAfter]);
        }

        RateLimiter::hit($limitKey, 60);

        $apiToken->forceFill(['last_used_at' => now()->utc()])->saveQuietly();
        $request->attributes->set('api_token', $apiToken);

        return $next($request);
    }
}
