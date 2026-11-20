<?php

namespace App\Services\Property;

use App\Models\PmFinanceAuditLog;
use App\Models\PmInvoice;
use App\Models\PmInvoiceEvent;
use App\Models\PmInvoicePenaltyApplication;
use App\Models\PmPenaltyRule;
use App\Models\PropertyPortalSetting;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class RentPenaltyService
{
    public function __construct(private readonly PenaltyEngineService $engine) {}

    /** @return Collection<int, array<string, mixed>> */
    public function simulate(string $asOfDate): Collection
    {
        $rows = collect();
        foreach ($this->rules() as $rule) {
            $this->invoices($rule, $asOfDate)->get()->each(function (PmInvoice $invoice) use ($rule, $asOfDate, $rows) {
                if ($this->engine->hasBlockingApplication($invoice, $rule, $asOfDate)) return;
                $invoice = $this->engine->prepareInvoiceForPenalty((int) $invoice->id);
                if (! $invoice) return;
                $grace = $invoice->lease?->penalty_grace_days;
                $simulation = $this->engine->simulate($rule, $invoice, $asOfDate, $asOfDate, $grace === null ? null : (int) $grace);
                if ($simulation['penalty'] <= 0) return;
                $rows->push(['invoice_id' => (int) $invoice->id, 'invoice_no' => $invoice->invoice_no, 'rule' => $rule->name, 'amount' => $simulation['penalty'], 'base' => $simulation['base'], 'days_overdue' => $simulation['days_overdue'], 'mode' => $simulation['compounding_mode']]);
            });
        }
        return $rows;
    }

    /** @return array{applied:int,skipped:int} */
    public function apply(string $asOfDate, ?User $actor = null, string $source = 'rent:apply-penalties'): array
    {
        $applied = 0; $skipped = 0;
        foreach ($this->rules() as $rule) {
            foreach ($this->invoices($rule, $asOfDate)->pluck('id') as $invoiceId) {
                try {
                    $didApply = DB::transaction(function () use ($rule, $asOfDate, $actor, $source, $invoiceId) {
                        $invoice = $this->engine->prepareInvoiceForPenalty((int) $invoiceId);
                        if (! $invoice || ! $this->engine->isPenaltyEligible($invoice, 'rent') || $this->engine->hasBlockingApplication($invoice, $rule, $asOfDate)) return false;
                        $grace = $invoice->lease?->penalty_grace_days;
                        $simulation = $this->engine->simulate($rule, $invoice, $asOfDate, $asOfDate, $grace === null ? null : (int) $grace);
                        $amount = (float) $simulation['penalty'];
                        if ($amount <= 0) return false;
                        $application = PmInvoicePenaltyApplication::query()->create([
                            'pm_invoice_id' => $invoice->id, 'pm_penalty_rule_id' => $rule->id,
                            'threshold_date' => $asOfDate, 'amount' => round($amount, 2),
                            'base_amount' => round((float) $simulation['base'], 2),
                            'compounding_mode' => $simulation['compounding_mode'], 'days_overdue' => $simulation['days_overdue'], 'applied_at' => now(),
                        ]);
                        $invoice = PmInvoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
                        $invoice->syncAmountPaidFromAllocations();
                        $invoice->ensureDefaultRentLineItem((float) $invoice->amount, 'Rent');
                        $invoice->amount = round((float) $invoice->amount + $amount, 2);
                        $invoice->total_amount = $invoice->amount;
                        $invoice->description = trim((string) $invoice->description.' | Rent penalty '.$rule->name.' '.$asOfDate);
                        $invoice->save();
                        $invoice->syncAmountPaidFromAllocations();
                        app(PenaltyInvoiceLineService::class)->add(
                            $invoice,
                            $application,
                            'Late rent penalty — '.$rule->name.' ('.$asOfDate.')',
                        );
                        PropertyAccountingPostingService::postRentPenalty($invoice, $amount, (int) $application->id, $actor);
                        PmInvoiceEvent::record((int) $invoice->id, PmInvoiceEvent::EVENT_PENALTY_APPLIED, $actor?->id, 'Rent penalty applied: '.$rule->name.' (KES '.number_format($amount, 2).')', ['rule_id' => (int) $rule->id, 'application_id' => (int) $application->id, 'source' => $source, 'days_overdue' => $simulation['days_overdue'], 'grace_days' => $grace]);
                        PmFinanceAuditLog::record(PmFinanceAuditLog::ACTION_PENALTY_APPLIED, 'pm_invoice_penalty_application', (int) $application->id, ['pm_invoice_id' => (int) $invoice->id, 'actor_user_id' => $actor?->id, 'summary' => 'Rent penalty applied on '.$invoice->invoice_no.': KES '.number_format($amount, 2), 'payload' => ['rule' => $rule->name, 'amount' => $amount, 'source' => $source, 'days_overdue' => $simulation['days_overdue'], 'grace_days' => $grace]]);
                        app(InvoiceStateIntegrityService::class)->assertHealthy($invoice);
                        return true;
                    });
                    $didApply ? $applied++ : $skipped++;
                } catch (\Throwable $e) {
                    report($e); $skipped++;
                }
            }
        }
        return compact('applied', 'skipped');
    }

    public function reverseApplication(PmInvoicePenaltyApplication $application, User $actor, string $reason): bool
    {
        return DB::transaction(function () use ($application, $actor, $reason) {
            $application = PmInvoicePenaltyApplication::query()->whereKey($application->id)->lockForUpdate()->firstOrFail();
            if ($application->reversed_at) return false;
            $invoice = $this->engine->prepareInvoiceForPenalty((int) $application->pm_invoice_id);
            if (! $invoice || (string) $invoice->invoice_type !== PmInvoice::TYPE_RENT) return false;
            $amount = round((float) $application->amount, 2);
            if ($amount <= 0 || (float) $invoice->amount < $amount) return false;
            $invoice->amount = round((float) $invoice->amount - $amount, 2);
            $invoice->total_amount = $invoice->amount;
            $invoice->description = trim(preg_replace('/\s*\|\s*Rent penalty[^|]*/', '', (string) $invoice->description) ?: (string) $invoice->description);
            $invoice->save();
            $invoice->syncAmountPaidFromAllocations();
            app(PenaltyInvoiceLineService::class)->remove($application);
            PropertyAccountingPostingService::reverseRentPenalty($invoice, $amount, (int) $application->id, $actor, $reason);
            $application->update(['reversed_at' => now(), 'reversed_by' => $actor->id, 'reversal_reason' => trim($reason)]);
            PmInvoiceEvent::record((int) $invoice->id, PmInvoiceEvent::EVENT_PENALTY_APPLIED, $actor->id, 'Rent penalty reversed: KES '.number_format($amount, 2), ['penalty_application_id' => (int) $application->id, 'reversed' => true, 'reason' => trim($reason)]);
            PmFinanceAuditLog::record(PmFinanceAuditLog::ACTION_PENALTY_REVERSED, 'pm_invoice_penalty_application', (int) $application->id, ['pm_invoice_id' => (int) $invoice->id, 'actor_user_id' => $actor->id, 'summary' => 'Rent penalty waived/reversed on '.$invoice->invoice_no.': KES '.number_format($amount, 2), 'payload' => ['amount' => $amount, 'reason' => trim($reason), 'reaccrual_allowed' => true]]);
            app(InvoiceStateIntegrityService::class)->assertHealthy($invoice);
            return true;
        });
    }

    private function rules(): Collection
    {
        return PmPenaltyRule::query()->where('scope', PmPenaltyRule::SCOPE_GLOBAL)->where('is_active', true)->where(function ($q) { $q->whereNull('effective_from')->orWhereDate('effective_from', '<=', now()->toDateString()); })->orderBy('id')->get();
    }

    private function invoices(PmPenaltyRule $rule, string $asOfDate)
    {
        $query = $this->engine->eligibleInvoiceQuery('rent')->where('invoice_type', PmInvoice::TYPE_RENT)->whereDate('due_date', '<', $asOfDate)->orderBy('due_date')->limit(1000);
        if ($rule->property_id) $query->whereHas('unit', fn ($q) => $q->where('property_id', $rule->property_id));
        if ($rule->unit_id) $query->where('property_unit_id', $rule->unit_id);
        return $query;
    }
}
