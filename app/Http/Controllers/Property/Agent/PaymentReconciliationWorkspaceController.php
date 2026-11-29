<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Models\PmBankStatementLine;
use App\Models\PmPayment;
use App\Models\PmPaymentAllocation;
use App\Models\UnassignedPayment;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Support\Carbon;

final class PaymentReconciliationWorkspaceController extends Controller
{
    public function index(Request $request): View
    {
        $periodStart = Carbon::now()->startOfMonth();
        $periodEnd = Carbon::now()->endOfMonth();
        $periodPayments = PmPayment::query()->where('status', PmPayment::STATUS_COMPLETED)
            ->whereBetween('paid_at', [$periodStart, $periodEnd]);
        $periodReceived = (float) (clone $periodPayments)->sum('amount');
        $periodAllocated = (float) PmPaymentAllocation::query()
            ->where('is_reversed', false)
            ->whereHas('payment', fn ($query) => $query->where('status', PmPayment::STATUS_COMPLETED)->whereBetween('paid_at', [$periodStart, $periodEnd]))
            ->sum('amount');
        $unmatchedPayments = PmPayment::query()
            ->with('tenant:id,name,phone,account_number')
            ->where(function ($query): void {
                $query->where('status', 'unmatched')->orWhereNull('pm_tenant_id');
            })
            ->whereNotIn('status', [PmPayment::STATUS_FAILED])
            ->latest('created_at')->limit(30)->get();

        $pendingPayments = PmPayment::query()
            ->with('tenant:id,name,phone,account_number')
            ->where('status', PmPayment::STATUS_PENDING)
            ->latest('created_at')->limit(30)->get();

        $unassigned = UnassignedPayment::query()->latest('created_at')->limit(30)->get();

        $statementLines = PmBankStatementLine::query()
            ->with(['statement:id,bank_name,account_name', 'payment:id,pm_tenant_id', 'payment.tenant:id,name'])
            ->awaitingTenant()
            ->whereNull('unassigned_payment_id')
            ->latest('txn_date')->limit(30)->get();

        return property_view('property.agent.revenue.reconciliation_workspace', [
            'unmatchedPayments' => $unmatchedPayments,
            'pendingPayments' => $pendingPayments,
            'unassigned' => $unassigned,
            'statementLines' => $statementLines,
            'counts' => [
                'unmatched' => PmPayment::query()->where(fn ($query) => $query->where('status', 'unmatched')->orWhereNull('pm_tenant_id'))->whereNotIn('status', [PmPayment::STATUS_FAILED])->count() + UnassignedPayment::query()->count(),
                'pending' => PmPayment::query()->where('status', PmPayment::STATUS_PENDING)->count(),
                'statement_lines' => PmBankStatementLine::query()->awaitingTenant()->whereNull('unassigned_payment_id')->count(),
            ],
            'period' => [
                'label' => $periodStart->format('F Y'),
                'received' => $periodReceived,
                'allocated' => $periodAllocated,
                'awaiting_allocation' => max(0, round($periodReceived - $periodAllocated, 2)),
            ],
        ]);
    }
}
