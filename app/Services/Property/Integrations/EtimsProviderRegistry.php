<?php

namespace App\Services\Property\Integrations;

use App\Contracts\Property\EtimsProvider;
use RuntimeException;

final class EtimsProviderRegistry
{
    public function resolve(?string $key = null): EtimsProvider
    {
        $key ??= (string) config('etims.provider', 'disabled');
        $class = config('etims.providers.'.$key);
        if (! is_string($class) || ! class_exists($class)) {
            throw new RuntimeException('No eTIMS adapter is registered for provider ['.$key.'].');
        }
        $provider = app($class);
        if (! $provider instanceof EtimsProvider) {
            throw new RuntimeException('The configured eTIMS adapter must implement '.EtimsProvider::class.'.');
        }

        return $provider;
    }
}
