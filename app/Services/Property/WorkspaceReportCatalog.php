<?php

namespace App\Services\Property;

use App\Models\Concerns\AgentWorkspaceScope;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Approved data sources and fields for the property report builder. */
class WorkspaceReportCatalog
{
    /** @return array<string, array{label:string,from:string,joins:list<string>,scope:string,fields:array<string,array{label:string,type:string,expression:string}>}> */
    public function datasets(): array
    {
        $datasets = [
            'properties' => ['label' => 'Properties', 'from' => 'properties as p', 'joins' => [], 'scope' => 'p.agent_user_id', 'fields' => [
                'property_id' => $this->field('Property ID', 'number', 'p.id'), 'name' => $this->field('Property', 'text', 'p.name'), 'code' => $this->field('Property code', 'text', 'p.code'), 'county' => $this->field('County', 'text', 'p.county'), 'city' => $this->field('Town / city', 'text', 'p.city'), 'property_type' => $this->field('Property type', 'text', 'p.property_type'), 'created_at' => $this->field('Created date', 'date', 'p.created_at'),
            ]],
            'units' => ['label' => 'Units', 'from' => 'property_units as u', 'joins' => [['properties as p', 'p.id', '=', 'u.property_id']], 'scope' => 'p.agent_user_id', 'fields' => [
                'unit_id' => $this->field('Unit ID', 'number', 'u.id'), 'property_id' => $this->field('Property ID', 'number', 'p.id'), 'unit' => $this->field('Unit', 'text', 'u.label'), 'property' => $this->field('Property', 'text', 'p.name'), 'county' => $this->field('County', 'text', 'p.county'), 'unit_type' => $this->field('Unit type', 'text', 'u.unit_type'), 'status' => $this->field('Status / occupancy', 'text', 'u.status'), 'tenant' => $this->field('Current tenant', 'text', "(SELECT t.name FROM pm_lease_unit lu JOIN pm_leases l ON l.id = lu.pm_lease_id JOIN pm_tenants t ON t.id = l.pm_tenant_id WHERE lu.property_unit_id = u.id AND l.status = 'active' ORDER BY l.start_date DESC LIMIT 1)"), 'lease_end' => $this->field('Current lease ends', 'date', "(SELECT l.end_date FROM pm_lease_unit lu JOIN pm_leases l ON l.id = lu.pm_lease_id WHERE lu.property_unit_id = u.id AND l.status = 'active' ORDER BY l.start_date DESC LIMIT 1)"), 'rent' => $this->field('Rent (KES)', 'number', 'u.rent_amount'), 'available_from' => $this->field('Available from', 'date', 'u.available_from'),
            ]],
            'tenants' => ['label' => 'Tenants', 'from' => 'pm_tenants as t', 'joins' => [], 'scope' => 't.agent_user_id', 'fields' => [
                'tenant_id' => $this->field('Tenant ID', 'number', 't.id'), 'name' => $this->field('Tenant', 'text', 't.name'), 'account_number' => $this->field('Tenant account', 'text', 't.account_number'), 'phone' => $this->field('Phone', 'text', 't.phone'), 'email' => $this->field('Email', 'text', 't.email'), 'tenant_type' => $this->field('Tenant type', 'text', 't.tenant_type'), 'created_at' => $this->field('Added date', 'date', 't.created_at'),
            ]],
            'leases' => ['label' => 'Leases', 'from' => 'pm_leases as l', 'joins' => [['pm_tenants as t', 't.id', '=', 'l.pm_tenant_id']], 'scope' => null, 'fields' => [
                'lease_id' => $this->field('Lease ID', 'number', 'l.id'), 'tenant' => $this->field('Tenant', 'text', 't.name'), 'phone' => $this->field('Phone', 'text', 't.phone'), 'start_date' => $this->field('Start date', 'date', 'l.start_date'), 'end_date' => $this->field('End date', 'date', 'l.end_date'), 'monthly_rent' => $this->field('Monthly rent (KES)', 'number', 'l.monthly_rent'), 'deposit' => $this->field('Security deposit (KES)', 'number', 'l.deposit_amount'), 'status' => $this->field('Lease status', 'text', 'l.status'),
            ]],
            'invoices' => ['label' => 'Rent & charge invoices', 'from' => 'pm_invoices as i', 'joins' => [['property_units as u', 'u.id', '=', 'i.property_unit_id'], ['properties as p', 'p.id', '=', 'u.property_id'], ['pm_tenants as t', 't.id', '=', 'i.pm_tenant_id']], 'scope' => 'p.agent_user_id', 'fields' => [
                'invoice_no' => $this->field('Invoice number', 'text', 'i.invoice_no'), 'property_id' => $this->field('Property ID', 'number', 'p.id'), 'tenant' => $this->field('Tenant', 'text', 't.name'), 'property' => $this->field('Property', 'text', 'p.name'), 'unit' => $this->field('Unit', 'text', 'u.label'), 'type' => $this->field('Charge type', 'text', 'i.invoice_type'), 'issue_date' => $this->field('Issue date', 'date', 'i.issue_date'), 'due_date' => $this->field('Due date', 'date', 'i.due_date'), 'amount' => $this->field('Invoice amount (KES)', 'number', 'i.amount'), 'paid' => $this->field('Paid (KES)', 'number', 'i.amount_paid'), 'balance' => $this->field('Balance due (KES)', 'number', 'COALESCE(i.balance_due, i.amount - i.amount_paid - COALESCE(i.written_off_amount, 0) - COALESCE(i.credited_amount, 0))'), 'status' => $this->field('Status', 'text', 'i.status'),
            ]],
            'payments' => ['label' => 'Tenant payments', 'from' => 'pm_payments as pay', 'joins' => [['pm_tenants as t', 't.id', '=', 'pay.pm_tenant_id']], 'scope' => 'COALESCE(pay.agent_user_id, t.agent_user_id)', 'fields' => [
                'paid_at' => $this->field('Paid at', 'date', 'pay.paid_at'), 'tenant' => $this->field('Tenant', 'text', 't.name'), 'phone' => $this->field('Tenant phone', 'text', 't.phone'), 'channel' => $this->field('Channel', 'text', 'pay.channel'), 'reference' => $this->field('External reference', 'text', 'pay.external_ref'), 'amount' => $this->field('Amount (KES)', 'number', 'pay.amount'), 'status' => $this->field('Payment status', 'text', 'pay.status'),
            ]],
            'water' => ['label' => 'Water meter readings', 'from' => 'pm_water_readings as wr', 'joins' => [['property_units as u', 'u.id', '=', 'wr.property_unit_id'], ['properties as p', 'p.id', '=', 'u.property_id']], 'scope' => 'p.agent_user_id', 'fields' => [
                'billing_month' => $this->field('Billing month', 'text', 'wr.billing_month'), 'property_id' => $this->field('Property ID', 'number', 'p.id'), 'property' => $this->field('Property', 'text', 'p.name'), 'unit' => $this->field('Unit', 'text', 'u.label'), 'previous' => $this->field('Previous reading', 'number', 'wr.previous_reading'), 'current' => $this->field('Current reading', 'number', 'wr.current_reading'), 'usage' => $this->field('Usage (units)', 'number', 'wr.units_used'), 'rate' => $this->field('Rate per unit (KES)', 'number', 'wr.rate_per_unit'), 'amount' => $this->field('Billed amount (KES)', 'number', 'wr.amount'), 'status' => $this->field('Status', 'text', 'wr.status'),
            ]],
            'general_ledger' => ['label' => 'Posted general ledger', 'from' => 'accounting_journal_lines as jl', 'joins' => [], 'scope' => null, 'fields' => [
                'journal_date' => $this->field('Date', 'date', 'b.date'), 'account_code' => $this->field('Account code', 'text', 'ca.code'), 'account' => $this->field('Account', 'text', 'ca.name'), 'property' => $this->field('Property', 'text', 'p.name'), 'description' => $this->field('Description', 'text', 'jl.memo'), 'reference' => $this->field('Reference', 'text', 'jl.reference'), 'debit' => $this->field('Debit (KES)', 'number', 'jl.debit'), 'credit' => $this->field('Credit (KES)', 'number', 'jl.credit'),
            ]],
            'maintenance' => ['label' => 'Maintenance jobs', 'from' => 'pm_maintenance_jobs as j', 'joins' => [['pm_maintenance_requests as r', 'r.id', '=', 'j.pm_maintenance_request_id'], ['property_units as u', 'u.id', '=', 'r.property_unit_id'], ['properties as p', 'p.id', '=', 'u.property_id'], ['pm_vendors as v', 'v.id', '=', 'j.pm_vendor_id']], 'scope' => 'p.agent_user_id', 'fields' => [
                'job_id' => $this->field('Job ID', 'number', 'j.id'), 'property_id' => $this->field('Property ID', 'number', 'p.id'), 'property' => $this->field('Property', 'text', 'p.name'), 'unit' => $this->field('Unit', 'text', 'u.label'), 'category' => $this->field('Category', 'text', 'r.category'), 'vendor' => $this->field('Vendor', 'text', 'v.name'), 'quote' => $this->field('Quoted cost (KES)', 'number', 'j.quote_amount'), 'actual' => $this->field('Actual cost (KES)', 'number', 'j.actual_amount'), 'cost_bearer' => $this->field('Cost bearer', 'text', 'j.expense_borne_by'), 'status' => $this->field('Status', 'text', 'j.status'), 'completed_at' => $this->field('Completed date', 'date', 'j.completed_at'),
            ]],
            'arrears_aging' => ['label' => 'Arrears aging', 'from' => 'pm_invoices as i', 'joins' => [['property_units as u', 'u.id', '=', 'i.property_unit_id'], ['properties as p', 'p.id', '=', 'u.property_id'], ['pm_tenants as t', 't.id', '=', 'i.pm_tenant_id']], 'scope' => 'p.agent_user_id', 'fields' => [
                'invoice_no' => $this->field('Invoice', 'text', 'i.invoice_no'), 'property_id' => $this->field('Property ID', 'number', 'p.id'), 'tenant' => $this->field('Tenant', 'text', 't.name'), 'property' => $this->field('Property', 'text', 'p.name'), 'unit' => $this->field('Unit', 'text', 'u.label'), 'due_date' => $this->field('Due date', 'date', 'i.due_date'), 'balance' => $this->field('Outstanding (KES)', 'number', 'GREATEST(COALESCE(i.balance_due, i.amount - i.amount_paid - COALESCE(i.written_off_amount, 0) - COALESCE(i.credited_amount, 0)), 0)'), 'days_overdue' => $this->field('Days overdue', 'number', 'GREATEST(DATEDIFF(CURDATE(), i.due_date), 0)'), 'age_0_30' => $this->field('0–30 days (KES)', 'number', 'CASE WHEN i.due_date <= CURDATE() AND i.due_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) THEN GREATEST(COALESCE(i.balance_due, i.amount - i.amount_paid - COALESCE(i.written_off_amount, 0) - COALESCE(i.credited_amount, 0)), 0) ELSE 0 END'), 'age_31_60' => $this->field('31–60 days (KES)', 'number', 'CASE WHEN i.due_date < DATE_SUB(CURDATE(), INTERVAL 30 DAY) AND i.due_date >= DATE_SUB(CURDATE(), INTERVAL 60 DAY) THEN GREATEST(COALESCE(i.balance_due, i.amount - i.amount_paid - COALESCE(i.written_off_amount, 0) - COALESCE(i.credited_amount, 0)), 0) ELSE 0 END'), 'age_61_90' => $this->field('61–90 days (KES)', 'number', 'CASE WHEN i.due_date < DATE_SUB(CURDATE(), INTERVAL 60 DAY) AND i.due_date >= DATE_SUB(CURDATE(), INTERVAL 90 DAY) THEN GREATEST(COALESCE(i.balance_due, i.amount - i.amount_paid - COALESCE(i.written_off_amount, 0) - COALESCE(i.credited_amount, 0)), 0) ELSE 0 END'), 'age_90_plus' => $this->field('90+ days (KES)', 'number', 'CASE WHEN i.due_date < DATE_SUB(CURDATE(), INTERVAL 90 DAY) THEN GREATEST(COALESCE(i.balance_due, i.amount - i.amount_paid - COALESCE(i.written_off_amount, 0) - COALESCE(i.credited_amount, 0)), 0) ELSE 0 END'), 'status' => $this->field('Invoice status', 'text', 'i.status'),
            ]],
            'landlord_remittance' => ['label' => 'Landlord ledger activity', 'from' => 'pm_landlord_ledger_entries as le', 'joins' => [['properties as p', 'p.id', '=', 'le.property_id'], ['users as owner', 'owner.id', '=', 'le.user_id']], 'scope' => 'COALESCE(le.agent_user_id, p.agent_user_id)', 'fields' => [
                'entry_date' => $this->field('Date', 'date', 'le.occurred_at'), 'landlord' => $this->field('Landlord', 'text', 'owner.name'), 'property' => $this->field('Property', 'text', 'p.name'), 'description' => $this->field('Ledger description', 'text', 'le.description'), 'reference_type' => $this->field('Ledger source', 'text', 'le.reference_type'), 'direction' => $this->field('Direction', 'text', 'le.direction'), 'amount' => $this->field('Amount (KES)', 'number', 'le.amount'), 'rent_collected' => $this->field('Owner share credited from tenant payments (KES)', 'number', "CASE WHEN le.direction = 'credit' AND le.reference_type = 'pm_payment' THEN le.amount ELSE 0 END"), 'net_movement' => $this->field('Signed ledger movement (KES)', 'number', "CASE WHEN le.direction = 'credit' THEN le.amount ELSE -le.amount END"), 'security_deposit_movement' => $this->field('Security deposit movement (KES)', 'number', "CASE WHEN le.reference_type LIKE '%deposit%' OR le.description LIKE '%security deposit%' THEN CASE WHEN le.direction = 'credit' THEN le.amount ELSE -le.amount END ELSE 0 END"),
            ]],
            'landlord_settlements' => ['label' => 'Computed landlord settlements', 'from' => null, 'joins' => [], 'scope' => null, 'computed' => true, 'fields' => [
                'period_month' => $this->field('Settlement month', 'text', ''), 'property_id' => $this->field('Property ID', 'number', ''), 'landlord_id' => $this->field('Landlord ID', 'number', ''), 'property' => $this->field('Property', 'text', ''), 'landlord' => $this->field('Landlord', 'text', ''), 'gross_collected' => $this->field('Owner share collected (KES)', 'number', ''), 'security_deposit_received' => $this->field('Security deposits recorded (KES; liability, excluded from payout income)', 'number', ''), 'commission_deducted' => $this->field('Management fee and VAT (KES)', 'number', ''), 'deductions' => $this->field('Settlement deductions (KES)', 'number', ''), 'closing_balance' => $this->field('Closing landlord balance (KES)', 'number', ''), 'net_payout_due' => $this->field('Net payout due from settlement (KES)', 'number', ''),
            ]],
        ];
        if (Schema::hasTable('pm_payment_allocations') && Schema::hasTable('pm_etims_submissions')) {
            $datasets['kra_compliance'] = ['label' => 'KRA rental & eTIMS register', 'from' => 'pm_payments as pay', 'joins' => [['pm_payment_allocations as alloc', 'alloc.pm_payment_id', '=', 'pay.id'], ['pm_invoices as i', 'i.id', '=', 'alloc.pm_invoice_id'], ['pm_tenants as t', 't.id', '=', 'i.pm_tenant_id'], ['property_units as u', 'u.id', '=', 'i.property_unit_id'], ['properties as p', 'p.id', '=', 'u.property_id'], ['property_landlord as pl', 'pl.property_id', '=', 'p.id'], ['users as owner', 'owner.id', '=', 'pl.user_id']], 'scope' => 'COALESCE(pay.agent_user_id, p.agent_user_id)', 'fields' => [
                'paid_at' => $this->field('Received date', 'date', 'pay.paid_at'),
                'landlord' => $this->field('Landlord', 'text', 'owner.name'),
                'property_id' => $this->field('Property ID', 'number', 'p.id'),
                'ownership_percent' => $this->field('Ownership share (%)', 'number', 'pl.ownership_percent'),
                'property' => $this->field('Property', 'text', 'p.name'),
                'property_type' => $this->field('Property type', 'text', 'p.property_type'),
                'tenant' => $this->field('Tenant', 'text', 't.name'),
                'tenant_kra_pin' => $this->field('Tenant KRA PIN', 'text', 't.kra_pin'),
                'invoice_no' => $this->field('Invoice number', 'text', 'i.invoice_no'),
                'rent_received' => $this->field('Owner share received (KES)', 'number', 'alloc.amount * COALESCE(pl.ownership_percent, 100) / 100'),
                'annual_residential_rent' => $this->field('Owner annual residential rent received (KES)', 'number', "(SELECT COALESCE(SUM(a2.amount * COALESCE(pl2.ownership_percent, 100) / 100), 0) FROM pm_payments pay2 JOIN pm_payment_allocations a2 ON a2.pm_payment_id = pay2.id JOIN pm_invoices i2 ON i2.id = a2.pm_invoice_id JOIN property_units u2 ON u2.id = i2.property_unit_id JOIN properties p2 ON p2.id = u2.property_id JOIN property_landlord pl2 ON pl2.property_id = p2.id WHERE pl2.user_id = owner.id AND YEAR(pay2.paid_at) = YEAR(pay.paid_at) AND pay2.status = 'completed' AND LOWER(COALESCE(p2.property_type, '')) LIKE '%residential%' AND LOWER(COALESCE(i2.invoice_type, 'rent')) = 'rent'".(Schema::hasColumn('pm_payment_allocations', 'lease_deposit_line_id') ? ' AND a2.lease_deposit_line_id IS NULL' : '').(Schema::hasColumn('pm_payment_allocations', 'is_reversed') ? ' AND (a2.is_reversed = 0 OR a2.is_reversed IS NULL)' : '').")"),
                'mri_eligibility_status' => $this->field('MRI threshold check (residency / election still unverified)', 'text', "CASE WHEN LOWER(COALESCE(p.property_type, '')) NOT LIKE '%residential%' OR LOWER(COALESCE(i.invoice_type, 'rent')) <> 'rent' THEN 'Not residential rent' WHEN (SELECT COALESCE(SUM(a2.amount * COALESCE(pl2.ownership_percent, 100) / 100), 0) FROM pm_payments pay2 JOIN pm_payment_allocations a2 ON a2.pm_payment_id = pay2.id JOIN pm_invoices i2 ON i2.id = a2.pm_invoice_id JOIN property_units u2 ON u2.id = i2.property_unit_id JOIN properties p2 ON p2.id = u2.property_id JOIN property_landlord pl2 ON pl2.property_id = p2.id WHERE pl2.user_id = owner.id AND YEAR(pay2.paid_at) = YEAR(pay.paid_at) AND pay2.status = 'completed' AND LOWER(COALESCE(p2.property_type, '')) LIKE '%residential%' AND LOWER(COALESCE(i2.invoice_type, 'rent')) = 'rent'".(Schema::hasColumn('pm_payment_allocations', 'lease_deposit_line_id') ? ' AND a2.lease_deposit_line_id IS NULL' : '').(Schema::hasColumn('pm_payment_allocations', 'is_reversed') ? ' AND (a2.is_reversed = 0 OR a2.is_reversed IS NULL)' : '').") > 288000 AND (SELECT COALESCE(SUM(a2.amount * COALESCE(pl2.ownership_percent, 100) / 100), 0) FROM pm_payments pay2 JOIN pm_payment_allocations a2 ON a2.pm_payment_id = pay2.id JOIN pm_invoices i2 ON i2.id = a2.pm_invoice_id JOIN property_units u2 ON u2.id = i2.property_unit_id JOIN properties p2 ON p2.id = u2.property_id JOIN property_landlord pl2 ON pl2.property_id = p2.id WHERE pl2.user_id = owner.id AND YEAR(pay2.paid_at) = YEAR(pay.paid_at) AND pay2.status = 'completed' AND LOWER(COALESCE(p2.property_type, '')) LIKE '%residential%' AND LOWER(COALESCE(i2.invoice_type, 'rent')) = 'rent') <= 15000000 THEN 'Within annual threshold; confirm landlord residency and tax election' ELSE 'Outside annual threshold; confirm applicable income-tax treatment' END"),
                'mri_indicative' => $this->field('Indicative MRI at 7.5% (KES; threshold only, not tax advice)', 'number', "CASE WHEN LOWER(COALESCE(p.property_type, '')) LIKE '%residential%' AND LOWER(COALESCE(i.invoice_type, 'rent')) = 'rent' AND (SELECT COALESCE(SUM(a2.amount * COALESCE(pl2.ownership_percent, 100) / 100), 0) FROM pm_payments pay2 JOIN pm_payment_allocations a2 ON a2.pm_payment_id = pay2.id JOIN pm_invoices i2 ON i2.id = a2.pm_invoice_id JOIN property_units u2 ON u2.id = i2.property_unit_id JOIN properties p2 ON p2.id = u2.property_id JOIN property_landlord pl2 ON pl2.property_id = p2.id WHERE pl2.user_id = owner.id AND YEAR(pay2.paid_at) = YEAR(pay.paid_at) AND pay2.status = 'completed' AND LOWER(COALESCE(p2.property_type, '')) LIKE '%residential%' AND LOWER(COALESCE(i2.invoice_type, 'rent')) = 'rent'".(Schema::hasColumn('pm_payment_allocations', 'lease_deposit_line_id') ? ' AND a2.lease_deposit_line_id IS NULL' : '').(Schema::hasColumn('pm_payment_allocations', 'is_reversed') ? ' AND (a2.is_reversed = 0 OR a2.is_reversed IS NULL)' : '').") > 288000 AND (SELECT COALESCE(SUM(a2.amount * COALESCE(pl2.ownership_percent, 100) / 100), 0) FROM pm_payments pay2 JOIN pm_payment_allocations a2 ON a2.pm_payment_id = pay2.id JOIN pm_invoices i2 ON i2.id = a2.pm_invoice_id JOIN property_units u2 ON u2.id = i2.property_unit_id JOIN properties p2 ON p2.id = u2.property_id JOIN property_landlord pl2 ON pl2.property_id = p2.id WHERE pl2.user_id = owner.id AND YEAR(pay2.paid_at) = YEAR(pay.paid_at) AND pay2.status = 'completed' AND LOWER(COALESCE(p2.property_type, '')) LIKE '%residential%' AND LOWER(COALESCE(i2.invoice_type, 'rent')) = 'rent') <= 15000000 THEN alloc.amount * COALESCE(pl.ownership_percent, 100) / 100 * 0.075 ELSE 0 END"),
                'vat_tax_amount' => $this->field('Invoice VAT / tax recorded (KES)', 'number', 'COALESCE(i.tax_amount, 0)'),
                'is_etims_invoice' => $this->field('eTIMS submission status', 'text', '(SELECT es.status FROM pm_etims_submissions es WHERE es.pm_invoice_id = i.id ORDER BY es.id DESC LIMIT 1)'),
            ]];
        }
        return $datasets;
    }

    /** Curated report definitions for one-click use, also used by the hub. */
    public function starterTemplates(): array
    {
        return [
            ['key' => 'owner-remittance', 'name' => 'Monthly owner settlement', 'dataset' => 'landlord_settlements', 'fields' => ['period_month','landlord','property','gross_collected','security_deposit_received','commission_deducted','deductions','closing_balance','net_payout_due'], 'filters' => [['field' => 'period_month','operator' => '=','value' => now()->format('Y-m')]],],
            ['key' => 'rent-roll', 'name' => 'Rent roll & occupancy', 'dataset' => 'units', 'fields' => ['property','unit','unit_type','tenant','status','rent','lease_end','available_from']],
            ['key' => 'water-billing', 'name' => 'Water billing summary', 'dataset' => 'water', 'fields' => ['billing_month','property','unit','previous','current','usage','rate','amount','status']],
            ['key' => 'expense-repair-log', 'name' => 'Expense & repair log', 'dataset' => 'maintenance', 'fields' => ['job_id','property','unit','category','vendor','quote','actual','cost_bearer','status','completed_at']],
            ['key' => 'arrears-aging', 'name' => 'Arrears aging', 'dataset' => 'arrears_aging', 'fields' => ['invoice_no','tenant','property','unit','due_date','balance','days_overdue','age_0_30','age_31_60','age_61_90','age_90_plus']],
            ['key' => 'kra-compliance', 'name' => 'Residential MRI estimate', 'dataset' => 'kra_compliance', 'fields' => ['paid_at','landlord','property','property_type','tenant','invoice_no','rent_received','annual_residential_rent','mri_eligibility_status','mri_indicative'], 'filters' => [['field' => 'property_type','operator' => 'contains','value' => 'residential']]],
            ['key' => 'commercial-etims', 'name' => 'Commercial VAT & eTIMS register', 'dataset' => 'kra_compliance', 'fields' => ['paid_at','landlord','property','tenant','tenant_kra_pin','invoice_no','rent_received','vat_tax_amount','is_etims_invoice'], 'filters' => [['field' => 'property_type','operator' => 'contains','value' => 'commercial']]],
        ];
    }

    /** @return array{dataset:string,fields:list<string>,filters:list<array{field:string,operator:string,value:string}>,group_by:string,measure:string,aggregate:string} */
    public function normalize(array $input): array
    {
        $datasets = $this->datasets();
        $dataset = is_string($input['dataset'] ?? null) ? $input['dataset'] : '';
        if (! isset($datasets[$dataset])) throw ValidationException::withMessages(['dataset' => 'Choose a supported report dataset.']);
        $available = $datasets[$dataset]['fields'];
        $fields = array_values(array_unique(array_filter((array) ($input['fields'] ?? []), fn ($key) => is_string($key) && isset($available[$key]))));
        if ($fields === []) $fields = array_slice(array_keys($available), 0, min(5, count($available)));
        if (count($fields) > 20) throw ValidationException::withMessages(['fields' => 'Choose no more than 20 report columns.']);
        $filters = [];
        foreach (array_slice((array) ($input['filters'] ?? []), 0, 8) as $filter) {
            if (! is_array($filter) || ! is_string($filter['field'] ?? null) || ! isset($available[$filter['field']])) continue;
            $operator = (string) ($filter['operator'] ?? '=');
            if (! in_array($operator, ['=', '!=', '>', '>=', '<', '<=', 'contains'], true)) continue;
            $value = trim((string) ($filter['value'] ?? ''));
            if ($value !== '' && $available[$filter['field']]['type'] === 'number' && $operator !== 'contains' && ! is_numeric($value)) throw ValidationException::withMessages(['filters' => 'Enter a valid number for '.$available[$filter['field']]['label'].'.']);
            if ($value !== '' && $available[$filter['field']]['type'] === 'date' && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) throw ValidationException::withMessages(['filters' => 'Enter dates using YYYY-MM-DD.']);
            if ($value !== '') $filters[] = ['field' => $filter['field'], 'operator' => $operator, 'value' => mb_substr($value, 0, 180)];
        }
        $groupKey = is_string($input['group_by'] ?? null) ? $input['group_by'] : '';
        $measureKey = is_string($input['measure'] ?? null) ? $input['measure'] : '';
        $aggregateKey = is_string($input['aggregate'] ?? null) ? $input['aggregate'] : '';
        $groupBy = isset($available[$groupKey]) ? $groupKey : '';
        $measure = isset($available[$measureKey]) && $available[$measureKey]['type'] === 'number' ? $measureKey : '';
        $aggregate = in_array($aggregateKey, ['sum', 'count', 'avg', 'min', 'max'], true) ? $aggregateKey : '';
        if ($groupBy !== '' && ($measure !== '' || $aggregate === 'count') && $aggregate !== '') $fields = $aggregate === 'count' ? [$groupBy] : [$groupBy, $measure];
        else { $groupBy = ''; $measure = ''; $aggregate = ''; }
        return compact('dataset', 'fields', 'filters', 'groupBy', 'measure', 'aggregate') + ['group_by' => $groupBy];
    }

    /** @param array<string,mixed> $definition */
    public function query(array $definition, ?array $workspaceOwnerIds = null, ?array $allowedPropertyIds = null): Builder
    {
        $catalog = $this->datasets();
        $dataset = $catalog[$definition['dataset']];
        if (! empty($dataset['computed'])) throw new \InvalidArgumentException('This report dataset is computed by the settlement service.');
        $query = DB::table($dataset['from']);
        foreach ($dataset['joins'] as [$table, $left, $operator, $right]) $query->leftJoin($table, $left, $operator, $right);
        if ($definition['dataset'] === 'general_ledger') {
            $query->join('accounting_journal_batches as b', 'b.id', '=', 'jl.batch_id')
                ->leftJoin('accounting_chart_accounts as ca', fn ($join) => $join->on('ca.id', '=', DB::raw('COALESCE(jl.account_id, jl.accounting_chart_account_id)')))
                ->leftJoin('properties as p', 'p.id', '=', 'jl.property_id');
        }
        if ($definition['dataset'] === 'kra_compliance') {
            $query->where('pay.status', 'completed');
            if (Schema::hasColumn('pm_payment_allocations', 'lease_deposit_line_id')) $query->whereNull('alloc.lease_deposit_line_id');
            if (Schema::hasColumn('pm_payment_allocations', 'is_reversed')) $query->where(function ($q): void { $q->where('alloc.is_reversed', false)->orWhereNull('alloc.is_reversed'); });
        }
        if ($definition['dataset'] === 'arrears_aging') {
            $query->whereNotIn('i.status', ['draft', 'void', 'cancelled'])->whereRaw('GREATEST(COALESCE(i.balance_due, i.amount - i.amount_paid - COALESCE(i.written_off_amount, 0) - COALESCE(i.credited_amount, 0)), 0) > 0');
        }
        $ownerIds = $workspaceOwnerIds ?? AgentWorkspaceScope::workspaceOwnerIds();
        if ($allowedPropertyIds !== null) {
            $propertyIds = array_values(array_unique(array_filter(array_map('intval', $allowedPropertyIds), fn (int $id) => $id > 0)));
            if ($propertyIds === []) $query->whereRaw('1 = 0');
            elseif (in_array($definition['dataset'], ['properties','units','invoices','water','maintenance','arrears_aging','landlord_remittance','kra_compliance'], true)) $query->whereIn('p.id', $propertyIds);
            elseif ($definition['dataset'] === 'general_ledger') $query->whereIn('jl.property_id', $propertyIds);
            elseif ($definition['dataset'] === 'tenants') $query->whereExists(function ($sub) use ($propertyIds): void {
                $sub->selectRaw('1')->from('pm_lease_unit as scope_lu')->join('pm_leases as scope_l', 'scope_l.id', '=', 'scope_lu.pm_lease_id')->join('property_units as scope_u', 'scope_u.id', '=', 'scope_lu.property_unit_id')->whereColumn('scope_l.pm_tenant_id', 't.id')->whereIn('scope_u.property_id', $propertyIds);
            });
            elseif ($definition['dataset'] === 'payments') $query->whereExists(function ($sub) use ($propertyIds): void {
                $sub->selectRaw('1')->from('pm_payment_allocations as scope_a')->join('pm_invoices as scope_i', 'scope_i.id', '=', 'scope_a.pm_invoice_id')->join('property_units as scope_u', 'scope_u.id', '=', 'scope_i.property_unit_id')->whereColumn('scope_a.pm_payment_id', 'pay.id')->whereIn('scope_u.property_id', $propertyIds);
            });
            elseif ($definition['dataset'] === 'leases') $query->whereExists(function ($sub) use ($propertyIds): void {
                $sub->selectRaw('1')->from('pm_lease_unit as scope_lu')->join('property_units as scope_u', 'scope_u.id', '=', 'scope_lu.property_unit_id')->whereColumn('scope_lu.pm_lease_id', 'l.id')->whereIn('scope_u.property_id', $propertyIds);
            });
        }
        elseif ($ownerIds === []) $query->whereRaw('1 = 0');
        elseif ($definition['dataset'] === 'general_ledger') {
            $query->where('b.status', 'posted')->where(function ($scope) use ($ownerIds): void {
                $scope->whereIn('b.agent_user_id', $ownerIds)->orWhere(fn ($legacy) => $legacy->whereNull('b.agent_user_id')->whereIn('jl.agent_user_id', $ownerIds));
            });
        }
        elseif (in_array($definition['dataset'], ['tenants', 'payments'], true)) {
            $query->where(function ($owned) use ($ownerIds, $definition): void {
                if ($definition['dataset'] === 'payments') $owned->whereIn('pay.agent_user_id', $ownerIds);
                $owned->orWhereIn('t.agent_user_id', $ownerIds)->orWhereExists(function ($sub) use ($ownerIds): void {
                    $sub->selectRaw('1')->from('pm_leases as ls')->join('pm_lease_unit as lu', 'lu.pm_lease_id', '=', 'ls.id')->join('property_units as pu', 'pu.id', '=', 'lu.property_unit_id')->join('properties as p', 'p.id', '=', 'pu.property_id')->whereColumn('ls.pm_tenant_id', 't.id')->whereIn('p.agent_user_id', $ownerIds);
                });
            });
        }
        elseif ($dataset['scope']) $query->whereRaw($dataset['scope'].' IN ('.implode(',', array_fill(0, count($ownerIds), '?')).')', $ownerIds);
        elseif ($definition['dataset'] === 'leases') {
            $query->whereExists(function ($sub) use ($ownerIds): void {
                $sub->selectRaw('1')->from('pm_lease_unit as lu')->join('property_units as pu', 'pu.id', '=', 'lu.property_unit_id')->join('properties as p', 'p.id', '=', 'pu.property_id')->whereColumn('lu.pm_lease_id', 'l.id')->whereIn('p.agent_user_id', $ownerIds);
            });
        }
        $fields = $dataset['fields'];
        if ($allowedPropertyIds !== null && $definition['dataset'] === 'payments') {
            $safePropertyIds = implode(',', array_map('intval', $allowedPropertyIds)) ?: '0';
            $fields['amount']['expression'] = "(SELECT COALESCE(SUM(scope_a.amount), 0) FROM pm_payment_allocations scope_a JOIN pm_invoices scope_i ON scope_i.id = scope_a.pm_invoice_id JOIN property_units scope_u ON scope_u.id = scope_i.property_unit_id WHERE scope_a.pm_payment_id = pay.id AND scope_u.property_id IN ({$safePropertyIds}))";
        }
        foreach ($definition['filters'] as $filter) {
            $expression = $fields[$filter['field']]['expression'];
            if ($filter['operator'] === 'contains') $query->whereRaw($expression.' LIKE ?', ['%'.$filter['value'].'%']);
            else $query->whereRaw($expression.' '.$filter['operator'].' ?', [$filter['value']]);
        }
        if ($definition['aggregate'] !== '') {
            $groupExpression = $fields[$definition['group_by']]['expression'];
            $measureExpression = $definition['aggregate'] === 'count' ? '*' : $fields[$definition['measure']]['expression'];
            $query->selectRaw($groupExpression.' as group_value')->selectRaw(strtoupper($definition['aggregate']).'('.$measureExpression.') as aggregate_value')->groupByRaw($groupExpression)->orderBy('group_value');
            return $query;
        }
        $selects = [];
        foreach ($definition['fields'] as $key) $selects[] = DB::raw($fields[$key]['expression'].' as `'.$key.'`');
        return $query->select($selects)->orderBy($fields['id']['expression'] ?? array_values($fields)[0]['expression'], 'desc');
    }

    private function field(string $label, string $type, string $expression): array { return compact('label', 'type', 'expression'); }
}
