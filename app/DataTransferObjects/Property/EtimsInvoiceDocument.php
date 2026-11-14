<?php

namespace App\DataTransferObjects\Property;

final readonly class EtimsInvoiceDocument
{
    /** @param list<array{description:string,quantity:float,unit_price:float,net_amount:float,tax_rate:?float,tax_amount:float,tax_category_code:?string,item_code:?string}> $lines */
    public function __construct(
        public string $documentKey,
        public string $issuerPin,
        public string $branchId,
        public string $deviceSerial,
        public string $invoiceNumber,
        public string $issuedAt,
        public string $currency,
        public ?string $buyerPin,
        public string $buyerName,
        public array $lines,
        public float $netAmount,
        public float $taxAmount,
        public float $grossAmount,
        public string $environment = 'sandbox',
        public string $documentType = 'invoice',
        public ?string $originalInvoiceNumber = null,
    ) {
        foreach ([$this->documentKey, $this->issuerPin, $this->branchId, $this->deviceSerial, $this->invoiceNumber, $this->buyerName] as $required) {
            if (trim($required) === '') {
                throw new \InvalidArgumentException('eTIMS invoice is missing a required taxpayer, device, buyer, or invoice field.');
            }
        }
        if ($this->lines === []) {
            throw new \InvalidArgumentException('eTIMS invoice requires at least one line.');
        }
        if (! in_array($this->environment, ['sandbox', 'production'], true)) {
            throw new \InvalidArgumentException('eTIMS environment must be sandbox or production.');
        }
        if (abs(round($this->netAmount + $this->taxAmount, 2) - round($this->grossAmount, 2)) > 0.01) {
            throw new \InvalidArgumentException('eTIMS invoice totals are inconsistent.');
        }
        $lineNet = round((float) array_sum(array_column($this->lines, 'net_amount')), 2);
        $lineTax = round((float) array_sum(array_column($this->lines, 'tax_amount')), 2);
        if (abs($lineNet - round($this->netAmount, 2)) > 0.01 || abs($lineTax - round($this->taxAmount, 2)) > 0.01) {
            throw new \InvalidArgumentException('eTIMS line totals do not match the document totals.');
        }
    }

    /** @return array<string,mixed> */
    public function toArray(): array
    {
        return [
            'document_key' => $this->documentKey,
            'issuer' => ['pin' => $this->issuerPin, 'branch_id' => $this->branchId, 'device_serial' => $this->deviceSerial],
            'invoice_number' => $this->invoiceNumber,
            'document_type' => $this->documentType,
            'original_invoice_number' => $this->originalInvoiceNumber,
            'issued_at' => $this->issuedAt,
            'currency' => strtoupper($this->currency),
            'buyer' => ['pin' => $this->buyerPin, 'name' => $this->buyerName],
            'lines' => $this->lines,
            'totals' => [
                'net' => round($this->netAmount, 2),
                'tax' => round($this->taxAmount, 2),
                'gross' => round($this->grossAmount, 2),
            ],
            'environment' => $this->environment,
        ];
    }

    /** @param array<string,mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            documentKey: (string) ($data['document_key'] ?? ''),
            issuerPin: (string) data_get($data, 'issuer.pin', ''),
            branchId: (string) data_get($data, 'issuer.branch_id', ''),
            deviceSerial: (string) data_get($data, 'issuer.device_serial', ''),
            invoiceNumber: (string) ($data['invoice_number'] ?? ''),
            issuedAt: (string) ($data['issued_at'] ?? ''),
            currency: (string) ($data['currency'] ?? ''),
            buyerPin: data_get($data, 'buyer.pin') !== null ? (string) data_get($data, 'buyer.pin') : null,
            buyerName: (string) data_get($data, 'buyer.name', ''),
            lines: (array) ($data['lines'] ?? []),
            netAmount: (float) data_get($data, 'totals.net', 0),
            taxAmount: (float) data_get($data, 'totals.tax', 0),
            grossAmount: (float) data_get($data, 'totals.gross', 0),
            environment: (string) ($data['environment'] ?? 'sandbox'),
            documentType: (string) ($data['document_type'] ?? 'invoice'),
            originalInvoiceNumber: isset($data['original_invoice_number']) ? (string) $data['original_invoice_number'] : null,
        );
    }
}
