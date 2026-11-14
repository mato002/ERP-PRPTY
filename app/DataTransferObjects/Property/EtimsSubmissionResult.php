<?php

namespace App\DataTransferObjects\Property;

final readonly class EtimsSubmissionResult
{
    /** @param array<string,mixed> $response */
    public function __construct(
        public bool $accepted,
        public ?string $controlNumber = null,
        public ?string $receiptNumber = null,
        public ?string $signature = null,
        public ?string $qrCode = null,
        public ?string $errorCode = null,
        public ?string $message = null,
        public array $response = [],
        public bool $simulated = false,
    ) {}
}
