<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class CloudflareTurnstile
{
    public function isConfigured(): bool
    {
        return filled(config('services.cloudflare.turnstile.site_key'))
            && filled(config('services.cloudflare.turnstile.secret_key'));
    }

    public function isRequired(): bool
    {
        // Do not silently accept unprotected public submissions in production
        // if the Turnstile credentials have not been installed yet.
        return app()->environment('production') || (bool) config('services.cloudflare.turnstile.enabled');
    }

    public function verify(?string $token, Request $request, string $expectedAction = 'contact_form'): bool
    {
        if (! $this->isConfigured() || ! filled($token)) {
            return false;
        }

        try {
            $response = Http::asForm()
                ->acceptJson()
                ->timeout(5)
                ->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', array_filter([
                    'secret' => config('services.cloudflare.turnstile.secret_key'),
                    'response' => $token,
                    'remoteip' => $request->ip(),
                ], fn ($value) => $value !== null && $value !== ''));

            if (! $response->successful() || ! $response->json('success')) {
                Log::notice('Cloudflare Turnstile rejected a public contact submission.', [
                    'errors' => $response->json('error-codes', []),
                ]);

                return false;
            }

            $hostname = (string) $response->json('hostname', '');
            $action = (string) $response->json('action', '');

            return $hostname !== ''
                && hash_equals(strtolower($request->getHost()), strtolower($hostname))
                && $action !== ''
                && hash_equals($expectedAction, $action);
        } catch (\Throwable $exception) {
            Log::error('Cloudflare Turnstile verification request failed.', [
                'exception' => $exception->getMessage(),
            ]);

            return false;
        }
    }
}
