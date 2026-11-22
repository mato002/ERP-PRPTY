<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pm_maintenance_jobs')) {
            Schema::table('pm_maintenance_jobs', function (Blueprint $table): void {
                if (! Schema::hasColumn('pm_maintenance_jobs', 'landlord_deducted_amount')) {
                    $table->decimal('landlord_deducted_amount', 14, 2)->default(0);
                }
                if (! Schema::hasColumn('pm_maintenance_jobs', 'landlord_deducted_at')) {
                    $table->timestamp('landlord_deducted_at')->nullable();
                }
                if (! Schema::hasColumn('pm_maintenance_jobs', 'vendor_wht_rate')) $table->decimal('vendor_wht_rate', 5, 2)->default(0);
                if (! Schema::hasColumn('pm_maintenance_jobs', 'vendor_wht_amount')) $table->decimal('vendor_wht_amount', 14, 2)->default(0);
            });
        }

        if (Schema::hasTable('pm_ezen_payment_vouchers')) {
            Schema::table('pm_ezen_payment_vouchers', function (Blueprint $table): void {
                if (! Schema::hasColumn('pm_ezen_payment_vouchers', 'wht_rate')) {
                    $table->decimal('wht_rate', 5, 2)->default(0);
                }
                if (! Schema::hasColumn('pm_ezen_payment_vouchers', 'wht_amount')) {
                    $table->decimal('wht_amount', 14, 2)->default(0);
                }
            });
        }
        if (Schema::hasTable('pm_lease_deposit_deductions')) {
            Schema::table('pm_lease_deposit_deductions', function (Blueprint $table): void {
                if (! Schema::hasColumn('pm_lease_deposit_deductions', 'source_movement_id')) $table->foreignId('source_movement_id')->nullable()->constrained('pm_unit_movements')->nullOnDelete();
                if (! Schema::hasColumn('pm_lease_deposit_deductions', 'inspection_item')) $table->string('inspection_item', 191)->nullable();
                if (! Schema::hasColumn('pm_lease_deposit_deductions', 'evidence_path')) $table->string('evidence_path', 512)->nullable();
                if (! Schema::hasIndex('pm_lease_deposit_deductions', 'pm_deposit_deduction_inspection_unique')) $table->unique(['source_movement_id', 'inspection_item'], 'pm_deposit_deduction_inspection_unique');
            });
        }
        if (Schema::hasTable('pm_invoices')) {
            Schema::table('pm_invoices', function (Blueprint $table): void {
                if (! Schema::hasColumn('pm_invoices', 'source_movement_id')) $table->foreignId('source_movement_id')->nullable()->constrained('pm_unit_movements')->nullOnDelete();
                if (! Schema::hasColumn('pm_invoices', 'inspection_item')) $table->string('inspection_item', 191)->nullable();
                if (! Schema::hasIndex('pm_invoices', 'pm_invoice_inspection_charge_unique')) $table->unique(['source_movement_id', 'inspection_item'], 'pm_invoice_inspection_charge_unique');
            });
        }

        if (Schema::hasTable('accounting_chart_accounts')) {
            foreach ([
                ['code' => '1210', 'name' => 'Tenant Recoverable Receivable', 'type' => 'asset', 'balance' => 'debit'],
                ['code' => '1310', 'name' => 'Landlord Trust Receivable', 'type' => 'asset', 'balance' => 'debit'],
                ['code' => '2410', 'name' => 'Withholding Tax Payable', 'type' => 'liability', 'balance' => 'credit'],
                ['code' => '5102', 'name' => 'Agency Operating Repairs Expense', 'type' => 'expense', 'balance' => 'debit'],
                ['code' => '5302', 'name' => 'Vendor Services Expense', 'type' => 'expense', 'balance' => 'debit'],
            ] as $account) {
                if (DB::table('accounting_chart_accounts')->where('code', $account['code'])->exists()) {
                    continue;
                }
                DB::table('accounting_chart_accounts')->insert([
                    'code' => $account['code'], 'name' => $account['name'],
                    'account_type' => $account['type'], 'type' => $account['type'],
                    'normal_balance' => $account['balance'], 'is_cash_account' => false,
                    'is_control_account' => in_array($account['code'], ['1210', '1310', '2410'], true),
                    'module' => 'property', 'is_active' => true,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }

        if (Schema::hasTable('property_portal_settings')) {
            DB::table('property_portal_settings')->where('key', 'workflow_maintenance_approval_threshold')->whereIn('value', ['100', '100.00'])->update(['value' => '5000', 'updated_at' => now()]);
        }

        // Reconcile legacy direct/AP-paid landlord jobs against the ledger so the new guard starts from the real posted balance.
        if (Schema::hasTable('pm_maintenance_jobs') && Schema::hasTable('pm_landlord_ledger_entries')) {
            $hasActual = Schema::hasColumn('pm_maintenance_jobs', 'actual_amount');
            $actualSelect = $hasActual ? 'MAX(j.actual_amount) as actual_amount' : 'NULL as actual_amount';
            $groupBy = $hasActual ? ['j.id', 'j.actual_amount'] : ['j.id'];
            $jobs = DB::table('pm_maintenance_jobs as j')
                ->join('pm_maintenance_requests as r', 'r.id', '=', 'j.pm_maintenance_request_id')
                ->join('property_units as u', 'u.id', '=', 'r.property_unit_id')
                ->join('properties as p', 'p.id', '=', 'u.property_id')
                ->join('pm_landlord_ledger_entries as l', function ($join) {
                    $join->on('l.property_id', '=', 'p.id')->on('l.reference_id', '=', 'j.id')
                        ->where('l.reference_type', '=', 'maintenance_vendor_payment')->where('l.direction', '=', 'debit')
                        ->whereNull('l.reversal_of_id');
                })
                ->where('j.expense_borne_by', 'landlord')->where('j.deduct_from_landlord', true)
                ->groupBy($groupBy)
                ->selectRaw('j.id, SUM(l.amount) as deducted, '.$actualSelect)
                ->get();
            foreach ($jobs as $job) {
                $deducted = round((float) $job->deducted, 2);
                DB::table('pm_maintenance_jobs')->where('id', $job->id)->update([
                    'landlord_deducted_amount' => $deducted,
                    'landlord_deducted_at' => $job->actual_amount !== null && $deducted + 0.009 >= (float) $job->actual_amount ? now() : null,
                ]);
            }

            if (Schema::hasTable('pm_ezen_bills') && Schema::hasTable('pm_ezen_payment_vouchers')
                && Schema::hasColumn('pm_ezen_bills', 'pm_maintenance_job_id')
                && Schema::hasColumn('pm_ezen_payment_vouchers', 'pm_ezen_bill_id')) {
                $voucherJobs = DB::table('pm_ezen_bills as b')
                    ->join('pm_ezen_payment_vouchers as v', 'v.pm_ezen_bill_id', '=', 'b.id')
                    ->join('pm_landlord_ledger_entries as l', function ($join) {
                        $join->on('l.reference_id', '=', 'v.id')->where('l.reference_type', '=', 'ezen_payment_voucher_expense')
                            ->where('l.direction', '=', 'debit')->whereNull('l.reversal_of_id');
                    })
                    ->whereNotNull('b.pm_maintenance_job_id')
                    ->groupBy('b.pm_maintenance_job_id')
                    ->selectRaw('b.pm_maintenance_job_id as id, SUM(l.amount) as deducted')
                    ->get();
                foreach ($voucherJobs as $job) {
                    $already = (float) DB::table('pm_maintenance_jobs')->where('id', $job->id)->value('landlord_deducted_amount');
                    $deducted = round(max($already, (float) $job->deducted), 2);
                    $actual = DB::table('pm_maintenance_jobs')->where('id', $job->id)->value('actual_amount');
                    DB::table('pm_maintenance_jobs')->where('id', $job->id)->update([
                        'landlord_deducted_amount' => $deducted,
                        'landlord_deducted_at' => $actual !== null && $deducted + 0.009 >= (float) $actual ? now() : null,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('pm_maintenance_jobs')) {
            Schema::table('pm_maintenance_jobs', function (Blueprint $table): void {
                foreach (['landlord_deducted_at', 'landlord_deducted_amount'] as $column) {
                    if (Schema::hasColumn('pm_maintenance_jobs', $column)) $table->dropColumn($column);
                }
                foreach (['vendor_wht_rate', 'vendor_wht_amount'] as $column) if (Schema::hasColumn('pm_maintenance_jobs', $column)) $table->dropColumn($column);
            });
        }
        if (Schema::hasTable('pm_ezen_payment_vouchers')) {
            Schema::table('pm_ezen_payment_vouchers', function (Blueprint $table): void {
                foreach (['wht_amount', 'wht_rate'] as $column) {
                    if (Schema::hasColumn('pm_ezen_payment_vouchers', $column)) $table->dropColumn($column);
                }
            });
        }
        if (Schema::hasTable('pm_lease_deposit_deductions')) {
            Schema::table('pm_lease_deposit_deductions', function (Blueprint $table): void {
                $table->dropUnique('pm_deposit_deduction_inspection_unique');
                if (Schema::hasColumn('pm_lease_deposit_deductions', 'source_movement_id')) $table->dropConstrainedForeignId('source_movement_id');
                foreach (['inspection_item', 'evidence_path'] as $column) if (Schema::hasColumn('pm_lease_deposit_deductions', $column)) $table->dropColumn($column);
            });
        }
        if (Schema::hasTable('pm_invoices')) {
            Schema::table('pm_invoices', function (Blueprint $table): void {
                $table->dropUnique('pm_invoice_inspection_charge_unique');
                if (Schema::hasColumn('pm_invoices', 'source_movement_id')) $table->dropConstrainedForeignId('source_movement_id');
                if (Schema::hasColumn('pm_invoices', 'inspection_item')) $table->dropColumn('inspection_item');
            });
        }
        if (Schema::hasTable('accounting_chart_accounts')) {
            // Keep added account definitions on rollback if journals already reference them.
        }
    }
};
