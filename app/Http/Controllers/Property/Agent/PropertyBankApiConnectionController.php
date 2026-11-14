<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Models\Concerns\AgentWorkspaceScope;
use App\Models\PmBankApiConnection;
use App\Support\Property\BankIntegrationRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

final class PropertyBankApiConnectionController extends Controller
{
    public function index(Request $request): View
    {
        $agentId = AgentWorkspaceScope::currentAgentUserId() ?? (int) Auth::id();
        $provider = (string) $request->query('provider', 'equity');
        abort_unless(BankIntegrationRegistry::isValidProvider($provider), 404);

        return property_view('property.agent.settings.bank_api_connections', [
            'connections' => PmBankApiConnection::query()->orderBy('provider')->get(),
            'providers' => BankIntegrationRegistry::providers(),
            'selectedProvider' => $provider,
            'connection' => PmBankApiConnection::query()->where('agent_user_id', $agentId)->where('provider', $provider)->first(),
            'hasPullAdapter' => is_string(config('property_integrations.bank_transaction_providers.'.$provider)),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'provider' => ['required', 'string', 'in:'.implode(',', array_keys(BankIntegrationRegistry::providers()))],
            'environment' => ['required', 'in:sandbox,production'],
            'credentials_json' => ['nullable', 'string', 'max:16000'],
            'enabled' => ['nullable', 'boolean'],
        ]);
        $config = [];
        if (trim((string) ($data['credentials_json'] ?? '')) !== '') {
            $config = json_decode($data['credentials_json'], true);
            if (! is_array($config)) {
                return back()->withErrors(['credentials_json' => 'Enter a JSON object of bank-issued credentials and account settings.'])->withInput();
            }
            foreach ($config as $key => $value) {
                if (! is_string($key) || ! is_scalar($value)) {
                    return back()->withErrors(['credentials_json' => 'Credential values must be strings or numbers.'])->withInput();
                }
                $config[$key] = (string) $value;
            }
        }

        $agentId = AgentWorkspaceScope::currentAgentUserId() ?? (int) $request->user()->id;
        $connection = PmBankApiConnection::query()->firstOrNew([
            'agent_user_id' => $agentId,
            'provider' => $data['provider'],
        ]);
        if ($config !== []) {
            $connection->connection_config = array_merge((array) ($connection->connection_config ?? []), $config);
        }
        $connection->fill([
            'environment' => $data['environment'],
            'status' => $request->boolean('enabled') ? 'active' : 'prepared',
        ])->save();

        return back()->with('status', 'Encrypted workspace bank connection saved. A pull adapter must be registered before automatic sync can run.');
    }
}
