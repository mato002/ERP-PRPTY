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
            ->where('status', 'unmatched')
            ->latest('created_at')->paginate(30, ['*'], 'payment_page')->withQueryString();

        $pendingPayments = PmPayment::query()
            ->with('tenant:id,name,phone,account_number')
            ->where('status', PmPayment::STATUS_PENDING)
            ->latest('created_at')->paginate(30, ['*'], 'pending_page')->withQueryString();

        $unassigned = UnassignedPayment::query()->latest('created_at')->paginate(30, ['*'], 'unassigned_page')->withQueryString();

        $statementLines = PmBankStatementLine::query()
            ->with(['statement:id,bank_name,account_name', 'payment:id,pm_tenant_id', 'payment.tenant:id,name'])
            ->awaitingTenant()
            ->whereNull('unassigned_payment_id')
            ->latest('txn_date')->paginate(30, ['*'], 'statement_page')->withQueryString();

        return property_view('property.agent.revenue.reconciliation_workspace', [
            'unmatchedPayments' => $unmatchedPayments,
            'pendingPayments' => $pendingPayments,
            'unassigned' => $unassigned,
            'statementLines' => $statementLines,
            'tenantSearchUrl' => route('property.revenue.payments.reconciliation_tenant_options', absolute: false),
            'counts' => [
                'unmatched' => PmPayment::query()->where('status', 'unmatched')->count() + UnassignedPayment::query()->count(),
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
