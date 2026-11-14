<?php

namespace App\DataTransferObjects\Property;

final readonly class EtimsProviderContext
{
    /** @param array<string,string> $credentials */
    public function __construct(
        public string $provider,
        public string $environment,
        public string $issuerPin,
        public string $branchId,
        public string $deviceSerial,
        public string $idempotencyKey,
        public array $credentials = [],
        public int $connectTimeout = 10,
        public int $requestTimeout = 45,
    ) {}
}
