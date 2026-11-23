<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Models\PmLease;
use App\Models\Property;
use App\Models\PropertyPortalSetting;
use App\Models\PropertyUnit;
use App\Models\SmsWallet;
use App\Models\Concerns\AgentWorkspaceScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AgencyOnboardingController extends Controller
{
    public function index(): View
    {
        $profile = $this->profile();
        $reconciliation = app(\App\Services\Property\AgencyCutoverReconciliationService::class)->totals($profile['cutover_date'] ?? null);
        $reconciled = true;
        foreach ($reconciliation as $key => $amount) {
            if ($amount === null || abs((float) ($profile[$key] ?? -999999999) - $amount) > 0.01) $reconciled = false;
        }
        $importLog = json_decode((string) PropertyPortalSetting::getWorkspaceValue('agency_cutover_import_log_json', '[]'), true);
        $ownerId = (int) (AgentWorkspaceScope::currentAgentUserId() ?? auth()->id() ?? 0);
        $smsCredentials = PropertyPortalSetting::getWorkspaceValue('sms_provider_credentials', '');
        $checks = [
            ['label' => 'Agency profile and KRA PIN', 'done' => filled(PropertyPortalSetting::getWorkspaceValue('company_name', '')) && filled(PropertyPortalSetting::getWorkspaceValue('contact_kra_pin', '')), 'url' => route('property.settings.branding')],
            ['label' => 'Properties and units loaded', 'done' => Property::query()->exists() && PropertyUnit::query()->exists(), 'url' => route('property.properties.index')],
            ['label' => 'At least one active lease loaded', 'done' => PmLease::query()->where('status', PmLease::STATUS_ACTIVE)->exists(), 'url' => route('property.tenants.leases')],
            ['label' => 'Cutover balances reconcile and are signed off', 'done' => $reconciled && ! empty($profile['cutover_confirmed_at']), 'url' => '#cutover'],
            ['label' => 'Client money / remittance details entered', 'done' => filled(PropertyPortalSetting::getWorkspaceValue('trust_account_number', '')), 'url' => route('property.settings.payments')],
            ['label' => 'SMS delivery tested and wallet funded', 'done' => ! empty($profile['sms_tested_at']) && Schema::hasTable('sms_wallets') && Schema::hasColumn('sms_wallets', 'agent_user_id') && (float) SmsWallet::forWorkspace($ownerId)->balance > 0, 'url' => route('property.settings.sms')],
            ['label' => 'Email gateway tested', 'done' => ! empty($profile['email_tested_at']), 'url' => route('property.settings.email')],
            ['label' => 'Daraja credentials verified', 'done' => ! empty($profile['mpesa_tested_at']), 'url' => route('property.settings.payments')],
            ['label' => 'Privacy/compliance profile completed', 'done' => filled($profile['odpc_status'] ?? null) && filled($profile['privacy_contact'] ?? null), 'url' => '#compliance'],
        ];

        return property_view('property.agent.settings.onboarding', [
            'profile' => $profile,
            'reconciliation' => $reconciliation,
            'reconciled' => $reconciled,
            'importLog' => is_array($importLog) ? $importLog : [],
            'checks' => $checks,
            'completed' => collect($checks)->where('done', true)->count(),
            'total' => count($checks),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'odpc_status' => ['required', 'in:registered,in_progress,not_required,not_started'],
            'odpc_registration_number' => ['nullable', 'string', 'max:100'],
            'odpc_role' => ['nullable', 'in:controller,processor,both,undetermined'],
            'privacy_contact' => ['required', 'email', 'max:255'],
            'retention_months' => ['required', 'integer', 'between:1,120'],
            'data_location_reviewed' => ['nullable', 'boolean'],
            'cutover_date' => ['nullable', 'date'],
            'cutover_reference' => ['required_if:confirm_cutover,1', 'nullable', 'string', 'max:120'],
            'cutover_arrears_total' => ['required_if:confirm_cutover,1', 'nullable', 'numeric', 'min:0'],
            'cutover_deposits_total' => ['required_if:confirm_cutover,1', 'nullable', 'numeric', 'min:0'],
            'cutover_landlord_payables_total' => ['required_if:confirm_cutover,1', 'nullable', 'numeric'],
            'cutover_payments_in_transit_total' => ['required_if:confirm_cutover,1', 'nullable', 'numeric', 'min:0'],
            'cutover_approved_by' => ['required_if:confirm_cutover,1', 'nullable', 'string', 'max:160'],
            'cutover_document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'confirm_cutover' => ['nullable', 'accepted'],
        ]);
        $profile = $this->profile();
        foreach (['odpc_status', 'odpc_registration_number', 'odpc_role', 'privacy_contact', 'retention_months', 'cutover_date', 'cutover_reference', 'cutover_arrears_total', 'cutover_deposits_total', 'cutover_landlord_payables_total', 'cutover_payments_in_transit_total', 'cutover_approved_by'] as $key) {
            $profile[$key] = $data[$key] ?? null;
        }
        $profile['data_location_reviewed'] = $request->boolean('data_location_reviewed');
        $profile['cutover_confirmed_at'] = $request->boolean('confirm_cutover') ? now()->toIso8601String() : null;
        if ($request->boolean('confirm_cutover') && blank($profile['cutover_date'])) {
            return back()->withErrors(['cutover_date' => 'Enter the portfolio cutover date before signing off.'])->withInput();
        }
        if ($request->hasFile('cutover_document')) {
            $ownerId = (int) (AgentWorkspaceScope::currentAgentUserId() ?? auth()->id() ?? 0);
            $file = $request->file('cutover_document');
            $path = $file->storeAs('agency-cutovers/'.$ownerId, (string) \Illuminate\Support\Str::uuid().'.'.$file->getClientOriginalExtension(), 'local');
            $profile['cutover_document_path'] = $path;
            $profile['cutover_document_name'] = $file->getClientOriginalName();
        }
        if ($request->boolean('confirm_cutover') && empty($profile['cutover_document_path'])) {
            return back()->withErrors(['cutover_document' => 'Attach the signed handover statement before confirming cutover.'])->withInput();
        }
        if ($request->boolean('confirm_cutover')) {
            $actual = app(\App\Services\Property\AgencyCutoverReconciliationService::class)->totals($data['cutover_date'] ?? null);
            $mismatches = [];
            foreach ($actual as $key => $amount) {
                if ($amount === null || abs((float) ($data[$key] ?? -999999999) - $amount) > 0.01) $mismatches[$key] = 'This control total must match the opening balance currently loaded into the agency workspace (KES '.number_format((float) $amount, 2).').';
            }
            if ($mismatches !== []) return back()->withErrors($mismatches)->withInput();
        }
        PropertyPortalSetting::setWorkspaceValue('agency_onboarding_profile_json', json_encode($profile, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        return back()->with('success', 'Agency onboarding profile saved.');
    }

    public function downloadEvidence(): StreamedResponse
    {
        $profile = $this->profile();
        $path = (string) ($profile['cutover_document_path'] ?? '');
        abort_unless($path !== '' && Storage::disk('local')->exists($path), 404);
        return Storage::disk('local')->download($path, (string) ($profile['cutover_document_name'] ?? basename($path)));
    }

    private function profile(): array
    {
        $raw = PropertyPortalSetting::getWorkspaceValue('agency_onboarding_profile_json', '{}');
        $profile = json_decode((string) $raw, true);
        return is_array($profile) ? $profile : [];
    }
}
