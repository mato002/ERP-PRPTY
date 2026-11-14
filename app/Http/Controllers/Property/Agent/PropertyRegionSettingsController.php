<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Models\Concerns\AgentWorkspaceScope;
use App\Support\Property\OperatingRegion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class PropertyRegionSettingsController extends Controller
{
    public function index(): View
    {
        return property_view('property.agent.settings.region', [
            'countries' => OperatingRegion::countries(),
            'currentRegion' => OperatingRegion::current(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'country_code' => ['required', 'string', 'size:2', 'in:'.implode(',', array_keys(OperatingRegion::countries()))],
            'confirm_country_change' => ['accepted'],
        ]);
        $agentId = AgentWorkspaceScope::currentAgentUserId() ?? (int) $request->user()->id;
        $currentCode = OperatingRegion::currentCountryCode();
        $targetCode = strtoupper($data['country_code']);

        if ($targetCode !== $currentCode && $this->hasFinancialActivity($agentId)) {
            return back()->withErrors([
                'country_code' => 'This workspace already has financial activity. Country and currency cannot be changed safely after posting; contact support to plan a controlled migration.',
            ])->withInput();
        }

        OperatingRegion::saveForWorkspace($agentId, $targetCode);

        return redirect()->route('property.settings.region')->with('status', 'Workspace country, currency, and timezone defaults updated.');
    }

    private function hasFinancialActivity(int $agentId): bool
    {
        if (! Schema::hasTable('properties') || ! Schema::hasColumn('properties', 'agent_user_id')) {
            return true;
        }

        $propertyIds = DB::table('properties')->where('agent_user_id', $agentId)->select('id');
        $unitIds = DB::table('property_units')->whereIn('property_id', $propertyIds)->select('id');

        if (Schema::hasTable('pm_invoices') && DB::table('pm_invoices')->whereIn('property_unit_id', $unitIds)->exists()) {
            return true;
        }

        if (Schema::hasTable('pm_payments') && Schema::hasColumn('pm_payments', 'pm_tenant_id')) {
            if (! Schema::hasColumn('pm_payments', 'agent_user_id')) {
                if (DB::table('pm_payments')->exists()) {
                    return true;
                }
            } elseif (DB::table('pm_payments')->where('agent_user_id', $agentId)->exists()) {
                return true;
            }
        }

        if (Schema::hasTable('accounting_journal_entries') && Schema::hasColumn('accounting_journal_entries', 'agent_user_id')
            && DB::table('accounting_journal_entries')->where('agent_user_id', $agentId)->exists()) {
            return true;
        }

        return false;
    }
}
