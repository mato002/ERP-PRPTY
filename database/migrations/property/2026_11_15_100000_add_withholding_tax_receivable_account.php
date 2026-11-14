<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('accounting_chart_accounts')
            || DB::table('accounting_chart_accounts')->where('code', '1400')->exists()) {
            return;
        }

        $row = [
            'code' => '1400',
            'name' => 'Withholding Tax Receivable',
            'account_type' => 'asset',
            'type' => 'asset',
            'normal_balance' => 'debit',
            'is_cash_account' => false,
            'is_control_account' => false,
            'module' => 'property',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        $columns = Schema::getColumnListing('accounting_chart_accounts');
        DB::table('accounting_chart_accounts')->insert(array_intersect_key($row, array_flip($columns)));
    }

    public function down(): void
    {
        // Keep the account once created; posted ledger rows may reference it.
    }
};
