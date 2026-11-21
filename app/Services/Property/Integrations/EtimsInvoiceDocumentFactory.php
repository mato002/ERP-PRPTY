<?php

namespace App\Services\Property\Integrations;

use App\DataTransferObjects\Property\EtimsInvoiceDocument;
use App\Models\PmInvoice;
use App\Models\PmLandlordCommissionInvoice;
use InvalidArgumentException;

final class EtimsInvoiceDocumentFactory
{
    public function fromCommissionInvoice(PmLandlordCommissionInvoice $invoice, array $issuer, array $taxCodeMap = [], array $itemCodeMap = []): EtimsInvoiceDocument
    {
        $invoice->loadMissing('landlord');
        $profile = \Illuminate\Support\Facades\DB::table('pm_landlord_portal_profiles')->where('user_id', $invoice->landlord_id)->first();
        $vatRate = (float) $invoice->vat_rate;
        $taxType = $vatRate > 0 ? 'vat_16' : 'exempt';
        $rateKey = $taxType === 'vat_16' ? 'vat_16' : 'exempt';
        return new EtimsInvoiceDocument(
            documentKey: 'pm_landlord_commission_invoice:'.$invoice->id,
            issuerPin: (string) ($issuer['pin'] ?? ''),
            branchId: (string) ($issuer['branch_id'] ?? ''),
            deviceSerial: (string) ($issuer['device_serial'] ?? ''),
            invoiceNumber: (string) $invoice->invoice_no,
            issuedAt: $invoice->issue_date?->toDateString() ?? now()->toDateString(),
            currency: (string) $invoice->currency,
            buyerPin: trim((string) ($profile->kra_pin ?? '')) ?: null,
            buyerName: (string) ($invoice->landlord?->name ?? ''),
            lines: [[
                'description' => 'Property management commission — '.$invoice->period_month,
                'quantity' => 1.0,
                'unit_price' => (float) $invoice->commission_amount,
                'net_amount' => (float) $invoice->commission_amount,
                'tax_rate' => $vatRate > 0 ? $vatRate : null,
                'tax_type' => $taxType,
                'tax_amount' => (float) $invoice->vat_amount,
                'tax_category_code' => $taxCodeMap[$rateKey] ?? $taxCodeMap[(string) $vatRate] ?? null,
                'item_code' => $itemCodeMap['management_commission'] ?? null,
            ]],
            netAmount: (float) $invoice->commission_amount,
            taxAmount: (float) $invoice->vat_amount,
            grossAmount: (float) $invoice->total_amount,
            environment: (string) ($issuer['environment'] ?? 'sandbox'),
        );
    }

    /**
     * Build the provider-neutral document from the accounting invoice.
     * Tax code mapping is intentionally a separate taxpayer configuration step.
     *
     * @param array{pin:string,branch_id:string,device_serial:string,environment?:string} $issuer
     */
    public function fromInvoice(PmInvoice $invoice, array $issuer, array $taxCodeMap = [], array $itemCodeMap = []): EtimsInvoiceDocument
    {
        $invoice->loadMissing(['tenant', 'items', 'originalInvoice']);
        if ($invoice->invoice_kind === PmInvoice::KIND_CREDIT_NOTE && ! $invoice->original_invoice_id) {
            throw new InvalidArgumentException('An eTIMS credit note must point to its original invoice.');
        }

        $lines = $invoice->items->map(function ($item) use ($taxCodeMap, $itemCodeMap): array {
            $qty = max(0.001, (float) ($item->quantity ?? 1));
            $lineGross = (float) ($item->line_total ?? $item->amount ?? 0);
            $tax = round((float) ($item->tax_amount ?? 0), 2);
            $net = round($lineGross - $tax, 2);
            $type = (string) ($item->type ?: $item->source_type ?: '');
            $taxType = trim((string) ($item->tax_type ?? ''));
            $rateKey = match ($taxType) {
                'vat_16' => 'vat_16',
                'zero_rated' => 'zero_rated',
                'exempt' => 'exempt',
                'pass_through' => 'pass_through',
                default => $item->tax_pct === null ? 'exempt' : (string) (float) $item->tax_pct,
            };

            return [
                'description' => trim((string) ($item->description ?: $item->type ?: $item->source_type ?: 'Property charge')),
                'quantity' => $qty,
                'unit_price' => round((float) ($item->unit_price ?? ($lineGross / $qty)), 2),
                'net_amount' => $net,
                'tax_rate' => $item->tax_pct !== null ? (float) $item->tax_pct : null,
                'tax_type' => $taxType,
                'tax_amount' => $tax,
                'tax_category_code' => isset($taxCodeMap[$rateKey])
                    ? (string) $taxCodeMap[$rateKey]
                    : (isset($taxCodeMap[$item->tax_pct === null ? 'exempt' : (string) (float) $item->tax_pct]) ? (string) $taxCodeMap[$item->tax_pct === null ? 'exempt' : (string) (float) $item->tax_pct] : null),
                'item_code' => isset($itemCodeMap[$type]) ? (string) $itemCodeMap[$type] : null,
            ];
        })->values()->all();

        if ($lines === []) {
            throw new InvalidArgumentException('The invoice has no itemized lines for eTIMS.');
        }

        $taxTotal = round((float) collect($lines)->sum('tax_amount'), 2);
        $gross = round((float) ($invoice->total_amount ?? $invoice->amount), 2);

        return new EtimsInvoiceDocument(
            documentKey: 'pm_invoice:'.$invoice->id.':'.($invoice->invoice_kind ?: PmInvoice::KIND_INVOICE),
            issuerPin: (string) ($issuer['pin'] ?? ''),
            branchId: (string) ($issuer['branch_id'] ?? ''),
            deviceSerial: (string) ($issuer['device_serial'] ?? ''),
            invoiceNumber: (string) $invoice->invoice_no,
            issuedAt: $invoice->issue_date?->toDateString() ?? now()->toDateString(),
            currency: strtoupper((string) ($invoice->currency ?: 'KES')),
            buyerPin: trim((string) ($invoice->tenant?->kra_pin ?? '')) ?: null,
            buyerName: (string) ($invoice->tenant?->name ?? ''),
            lines: $lines,
            netAmount: round($gross - $taxTotal, 2),
            taxAmount: $taxTotal,
            grossAmount: $gross,
            environment: (string) ($issuer['environment'] ?? 'sandbox'),
            documentType: $invoice->invoice_kind === PmInvoice::KIND_CREDIT_NOTE ? 'credit_note' : 'invoice',
            originalInvoiceNumber: $invoice->originalInvoice?->invoice_no,
        );
    }
}
