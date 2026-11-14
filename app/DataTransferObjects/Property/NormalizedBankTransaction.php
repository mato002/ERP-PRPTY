<?php

namespace App\DataTransferObjects\Property;

use Carbon\CarbonImmutable;

final readonly class NormalizedBankTransaction
{
    /** @param array<string,mixed> $raw */
    public function __construct(
        public string $provider,
        public string $transactionId,
        public float $amount,
        public string $currency,
        public ?string $accountNumber,
        public ?string $payerName,
        public ?string $payerPhone,
        public ?string $reference,
        public CarbonImmutable $occurredAt,
        public array $raw = [],
    ) {
        if (trim($this->provider) === '' || trim($this->transactionId) === '') {
            throw new \InvalidArgumentException('Bank transactions require a provider and transaction id.');
        }
        if (! is_finite($this->amount) || $this->amount <= 0) {
            throw new \InvalidArgumentException('Bank transaction amount must be positive and finite.');
        }
        if (! preg_match('/^[A-Z]{3}$/', strtoupper($this->currency))) {
            throw new \InvalidArgumentException('Bank transaction currency must be a three-letter code.');
        }
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'provider' => $this->provider,
            'transaction_id' => $this->transactionId,
            'amount' => round($this->amount, 2),
            'currency' => strtoupper($this->currency),
            'account_number' => $this->accountNumber,
            'payer_name' => $this->payerName,
            'phone' => $this->payerPhone,
            'reference' => $this->reference,
            'transaction_date' => $this->occurredAt,
            'raw_payload' => $this->raw,
        ];
    }
}
