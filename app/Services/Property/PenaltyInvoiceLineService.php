<?php

namespace App\Services\Property;

use App\Models\PmInvoice;
use App\Models\PmInvoiceItem;
use App\Models\PmInvoicePenaltyApplication;
use Illuminate\Support\Facades\Schema;

final class PenaltyInvoiceLineService
{
    public function add(PmInvoice $invoice, PmInvoicePenaltyApplication $application, string $description): void
    {
        if (! Schema::hasTable('pm_invoice_items')) {
            return;
        }

        $line = PmInvoiceItem::query()->firstOrNew([
            'source_type' => 'penalty',
            'source_id' => (int) $application->id,
        ]);
        $amount = round((float) $application->amount, 2);
        $line->pm_invoice_id = (int) $invoice->id;
        $line->line_no = $line->exists
            ? (int) $line->line_no
            : ((int) PmInvoiceItem::query()->where('pm_invoice_id', $invoice->id)->max('line_no') + 1);
        $line->description = mb_substr($description, 0, 255);
        $line->quantity = 1;
        $line->unit_price = $amount;
        $line->line_subtotal = $amount;
        $line->discount_pct = 0;
        $line->discount_amount = 0;
        // Keep the invoice gross unchanged and let the taxpayer's eTIMS mapping
        // decide the category; this line does not invent a VAT rate.
        $line->tax_pct = 0;
        $line->tax_amount = 0;
        $line->line_total = $amount;

        if (Schema::hasColumn('pm_invoice_items', 'type')) {
            $line->type = 'penalty';
        }
        if (Schema::hasColumn('pm_invoice_items', 'tax_type')) {
            $line->tax_type = 'pass_through';
        }
        if (Schema::hasColumn('pm_invoice_items', 'amount')) {
            $line->amount = $amount;
        }

        $line->save();
    }

    public function remove(PmInvoicePenaltyApplication $application): void
    {
        if (! Schema::hasTable('pm_invoice_items')) {
            return;
        }

        PmInvoiceItem::query()
            ->where('source_type', 'penalty')
            ->where('source_id', (int) $application->id)
            ->delete();
    }
}
