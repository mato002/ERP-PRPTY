<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pm_invoices') && ! Schema::hasColumn('pm_invoices', 'evidence_path')) {
            Schema::table('pm_invoices', fn (\Illuminate\Database\Schema\Blueprint $table) => $table->string('evidence_path', 512)->nullable());
        }
        if (! Schema::hasTable('pm_maintenance_jobs') || ! Schema::hasColumn('pm_maintenance_jobs', 'expense_borne_by')) return;

        if (Schema::hasColumn('pm_maintenance_jobs', 'deduct_from_landlord')) {
            DB::table('pm_maintenance_jobs')->where('expense_borne_by', 'landlord')->update(['deduct_from_landlord' => true]);
        }
        if (! Schema::hasTable('pm_landlord_ledger_entries')) return;

        $totals = [];
        $direct = DB::table('pm_landlord_ledger_entries')
            ->where('reference_type', 'maintenance_vendor_payment')->where('direction', 'debit')->whereNull('reversal_of_id')
            ->groupBy('reference_id')->selectRaw('reference_id, SUM(amount) as total')->get();
        foreach ($direct as $row) $totals[(int) $row->reference_id] = (float) $row->total;

        if (Schema::hasTable('pm_ezen_bills') && Schema::hasColumn('pm_ezen_bills', 'pm_maintenance_job_id')
            && Schema::hasTable('pm_ezen_payment_vouchers') && Schema::hasColumn('pm_ezen_payment_vouchers', 'pm_ezen_bill_id')) {
            $voucherRows = DB::table('pm_ezen_bills as b')
                ->join('pm_ezen_payment_vouchers as v', 'v.pm_ezen_bill_id', '=', 'b.id')
                ->whereNotNull('b.pm_maintenance_job_id')
                ->get(['b.pm_maintenance_job_id as job_id', 'v.id as voucher_id']);
            foreach ($voucherRows as $voucher) {
                $amount = (float) DB::table('pm_landlord_ledger_entries')
                    ->where('reference_type', 'ezen_payment_voucher_expense')->where('reference_id', $voucher->voucher_id)
                    ->where('direction', 'debit')->whereNull('reversal_of_id')->sum('amount');
                if ($amount > 0) $totals[(int) $voucher->job_id] = ($totals[(int) $voucher->job_id] ?? 0) + $amount;
            }
        }

        foreach ($totals as $jobId => $amount) {
            $job = DB::table('pm_maintenance_jobs')->where('id', $jobId)->first();
            if (! $job || $job->expense_borne_by !== 'landlord') continue;
            $updates = ['landlord_deducted_amount' => round($amount, 2)];
            if (Schema::hasColumn('pm_maintenance_jobs', 'actual_amount') && $job->actual_amount !== null
                && $amount + 0.009 >= (float) $job->actual_amount) {
                $updates['landlord_deducted_at'] = now();
            }
            DB::table('pm_maintenance_jobs')->where('id', $jobId)->update($updates);
        }
    }

    public function down(): void
    {
        // Reconciliation is a one-way backfill; rolling it back could erase real settlement history.
        if (Schema::hasTable('pm_invoices') && Schema::hasColumn('pm_invoices', 'evidence_path')) {
            Schema::table('pm_invoices', fn (\Illuminate\Database\Schema\Blueprint $table) => $table->dropColumn('evidence_path'));
        }
    }
};
