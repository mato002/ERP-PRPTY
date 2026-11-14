<?php

namespace App\DataTransferObjects\Property;

final readonly class BankProviderContext
{
    /** @param array<string,mixed> $settings @param array<string,string> $credentials */
    public function __construct(
        public string $provider,
        public ?int $agentUserId,
        public string $environment = 'sandbox',
        public array $credentials = [],
        public array $settings = [],
        public ?int $connectionId = null,
    ) {}
}
