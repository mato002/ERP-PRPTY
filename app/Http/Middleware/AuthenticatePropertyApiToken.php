<?php

namespace App\Http\Middleware;

use App\Models\PmApiToken;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticatePropertyApiToken
{
    public function handle(Request $request, Closure $next, string ...$abilities): Response
    {
        $plainText = trim((string) $request->bearerToken());
        if (! preg_match('/^pe_live_[a-f0-9]{64}$/', $plainText)) {
            return $this->unauthorized();
        }

        $token = PmApiToken::query()
            ->where('token_hash', hash('sha256', $plainText))
            ->whereNull('revoked_at')
            ->first();

        if (! $token || ($token->expires_at && $token->expires_at->isPast())) {
            return $this->unauthorized();
        }

        $granted = (array) $token->abilities;
        foreach ($abilities as $ability) {
            if (! in_array($ability, $granted, true)) {
                return response()->json(['message' => 'This API token does not have the required access.'], 403);
            }
        }

        $token->forceFill(['last_used_at' => now()])->save();
        $request->attributes->set('property_api_agent_user_id', (int) $token->agent_user_id);
        $request->attributes->set('property_api_token_id', (int) $token->id);

        return $next($request);
    }

    private function unauthorized(): JsonResponse
    {
        return response()->json(['message' => 'A valid Property ERP API bearer token is required.'], 401, [
            'WWW-Authenticate' => 'Bearer',
        ]);
    }
}
