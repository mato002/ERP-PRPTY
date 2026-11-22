<?php

namespace App\Services\Property;

use App\Models\PmInvoice;
use App\Models\PmLease;
use App\Models\PmTenant;
use App\Models\PmTenantNotice;
use Illuminate\Support\Collection;

final class PropertyLegalDocumentPdfService
{
    public function leaseAgreement(PmLease $lease): string
    {
        $lease->loadMissing(['pmTenant', 'units.property', 'rentTerms', 'depositLines']);
        $arrears = $this->tenantArrears((int) $lease->pm_tenant_id);
        $landlords = $lease->units->flatMap(fn ($unit) => $unit->property?->landlords ?? collect())
            ->pluck('name')->filter()->unique()->values();
        return $this->render('property.agent.documents.tenancy_agreement_pdf', [
            'lease' => $lease,
            'tenant' => $lease->pmTenant,
            'units' => $lease->units,
            'arrears' => $arrears,
            'invoices' => $this->tenantInvoices((int) $lease->pm_tenant_id),
            'landlordNames' => $landlords,
            'generatedAt' => now(),
        ]);
    }

    public function tenantNotice(PmTenantNotice $notice): string
    {
        $notice->loadMissing(['tenant', 'unit.property', 'events.actor']);
        return $this->render('property.agent.documents.tenant_notice_pdf', [
            'notice' => $notice,
            'tenant' => $notice->tenant,
            'unit' => $notice->unit,
            'arrears' => $this->tenantArrears((int) $notice->pm_tenant_id),
            'invoices' => $this->tenantInvoices((int) $notice->pm_tenant_id),
            'generatedAt' => now(),
        ]);
    }

    private function tenantArrears(int $tenantId): float
    {
        if ($tenantId <= 0) return 0.0;
        $invoiceBalance = (float) PmInvoice::query()->withOutstandingBalance()->where('pm_tenant_id', $tenantId)
            ->get()->sum(fn (PmInvoice $invoice): float => (float) $invoice->balanceDue());
        $unbilledOpening = PmLease::query()->with('carryForwardLines')
            ->where('pm_tenant_id', $tenantId)->get()
            ->filter(fn (PmLease $lease) => ! $lease->carryForwardLines->contains(fn ($line) => (string) $line->carry_forward_status === 'invoiced'))
            ->sum(fn (PmLease $lease) => max(0.0, (float) ($lease->opening_arrears_manual_total ?? 0)));
        $tenant = PmTenant::query()->find($tenantId);
        if (in_array((string) ($tenant?->opening_arrears_status ?? ''), ['pending', 'active'], true)) {
            $unbilledOpening = max((float) $unbilledOpening, (float) ($tenant?->opening_arrears_amount ?? 0));
        }
        return round($invoiceBalance + $unbilledOpening, 2);
    }

    private function tenantInvoices(int $tenantId): Collection
    {
        if ($tenantId <= 0) return collect();
        return PmInvoice::query()->withOutstandingBalance()->where('pm_tenant_id', $tenantId)
            ->orderBy('due_date')->get()->filter(fn (PmInvoice $invoice) => (float) $invoice->balanceDue() > 0.009)->values();
    }

    private function render(string $view, array $data): string
    {
        $options = new \Dompdf\Options();
        $options->set('isRemoteEnabled', false);
        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml(view($view, $data)->render(), 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        return (string) $dompdf->output();
    }
}
