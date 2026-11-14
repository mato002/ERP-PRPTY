<?php

namespace Tests\Unit\Property;

use App\DataTransferObjects\Property\EtimsInvoiceDocument;
use App\DataTransferObjects\Property\EtimsProviderContext;
use App\DataTransferObjects\Property\NormalizedBankTransaction;
use App\Services\Property\Integrations\EtimsDocumentReadiness;
use App\Services\Property\Integrations\LocalEtimsSandboxProvider;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class IntegrationContractsTest extends TestCase
{
    public function test_bank_transactions_enforce_normalized_identifiers_and_positive_amounts(): void
    {
        $transaction = new NormalizedBankTransaction(
            'bank_alpha', 'TX-123', 1200.50, 'KES', 'TENANT-1', 'A Tenant', '+254700000000',
            'TENANT-1', CarbonImmutable::parse('2026-11-14T10:00:00+03:00'),
        );

        $this->assertSame('TX-123', $transaction->toArray()['transaction_id']);
        $this->assertSame('KES', $transaction->toArray()['currency']);
        $this->assertSame(1200.5, $transaction->toArray()['amount']);
    }

    public function test_etims_document_requires_balanced_totals_and_maps_tax_and_items(): void
    {
        $document = new EtimsInvoiceDocument(
            'invoice:1', 'A000000000A', '001', 'DEV-1', 'INV-1', '2026-11-14', 'KES', null, 'Tenant',
            [[
                'description' => 'Rent', 'quantity' => 1, 'unit_price' => 100, 'net_amount' => 100,
                'tax_rate' => 0.0, 'tax_amount' => 0.0, 'tax_category_code' => 'EXEMPT', 'item_code' => 'RENT',
            ]],
            100, 0, 100, 'sandbox',
        );

        $this->assertSame([], (new EtimsDocumentReadiness())->issues($document, ['0' => 'EXEMPT']));
        $this->assertSame('invoice:1', $document->toArray()['document_key']);
    }

    public function test_local_sandbox_is_explicitly_simulated_and_refuses_production(): void
    {
        $document = new EtimsInvoiceDocument(
            'invoice:2', 'A000000000A', '001', 'DEV-1', 'INV-2', '2026-11-14', 'KES', null, 'Tenant',
            [['description' => 'Rent', 'quantity' => 1, 'unit_price' => 50, 'net_amount' => 50, 'tax_rate' => 0, 'tax_amount' => 0, 'tax_category_code' => 'EXEMPT', 'item_code' => 'RENT']],
            50, 0, 50, 'sandbox',
        );
        $context = new EtimsProviderContext('local_sandbox', 'sandbox', 'A000000000A', '001', 'DEV-1', 'KEY-1');
        $result = (new LocalEtimsSandboxProvider())->submitInvoice($document, $context);

        $this->assertTrue($result->accepted);
        $this->assertTrue($result->simulated);
        $this->assertStringStartsWith('LOCAL-', (string) $result->controlNumber);

        $production = EtimsInvoiceDocument::fromArray(array_replace($document->toArray(), ['environment' => 'production']));
        $blocked = (new LocalEtimsSandboxProvider())->submitInvoice($production, new EtimsProviderContext('local_sandbox', 'production', 'A000000000A', '001', 'DEV-1', 'KEY-2'));
        $this->assertFalse($blocked->accepted);
        $this->assertSame('ENVIRONMENT_MISMATCH', $blocked->errorCode);
    }

    public function test_etims_document_rejects_unbalanced_totals(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new EtimsInvoiceDocument(
            'invoice:3', 'A000000000A', '001', 'DEV-1', 'INV-3', '2026-11-14', 'KES', null, 'Tenant',
            [['description' => 'Rent', 'quantity' => 1, 'unit_price' => 100, 'net_amount' => 100, 'tax_rate' => 0, 'tax_amount' => 0, 'tax_category_code' => 'EXEMPT', 'item_code' => 'RENT']],
            100, 0, 99, 'sandbox',
        );
    }
}
