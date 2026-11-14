<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Models\Concerns\AgentWorkspaceScope;
use App\Models\PmEtimsConnection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

final class PropertyEtimsSettingsController extends Controller
{
    public function index(): View
    {
        $agentId = AgentWorkspaceScope::currentAgentUserId() ?? (int) Auth::id();
        $connection = PmEtimsConnection::query()->where('agent_user_id', $agentId)->first();

        return property_view('property.agent.settings.etims', [
            'connection' => $connection,
            'providers' => array_keys((array) config('etims.providers', [])),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'kra_pin' => ['required', 'string', 'max:32'],
            'branch_id' => ['nullable', 'string', 'max:32'],
            'device_serial' => ['nullable', 'string', 'max:96'],
            'environment' => ['required', 'in:sandbox,production'],
            'provider' => ['required', 'in:disabled,local_sandbox'],
            'tax_code_map_json' => ['nullable', 'string', 'max:12000'],
            'item_code_map_json' => ['nullable', 'string', 'max:12000'],
            'credentials_json' => ['nullable', 'string', 'max:12000'],
        ]);

        $taxMap = $this->decodeMap($data['tax_code_map_json'] ?? '', 'tax_code_map_json');
        $itemMap = $this->decodeMap($data['item_code_map_json'] ?? '', 'item_code_map_json');
        $credentials = $this->decodeMap($data['credentials_json'] ?? '', 'credentials_json');
        $agentId = AgentWorkspaceScope::currentAgentUserId() ?? (int) $request->user()->id;
        $connection = PmEtimsConnection::query()->firstOrNew(['agent_user_id' => $agentId]);
        if ($credentials !== []) {
            $connection->credentials = array_merge((array) ($connection->credentials ?? []), $credentials);
        }
        $connection->fill([
            'kra_pin' => strtoupper(trim($data['kra_pin'])),
            'branch_id' => trim((string) ($data['branch_id'] ?? '')) ?: null,
            'device_serial' => trim((string) ($data['device_serial'] ?? '')) ?: null,
            'environment' => $data['environment'],
            'provider' => $data['provider'],
            'status' => $data['provider'] === 'local_sandbox' && $data['environment'] === 'sandbox'
                ? 'local_test_only'
                : 'pending_approval',
            'tax_code_map' => $taxMap,
            'item_code_map' => $itemMap,
        ])->save();

        return back()->with('status', 'eTIMS taxpayer setup saved. Sandbox simulation does not create a KRA fiscal receipt.');
    }

    /** @return array<string,string> */
    private function decodeMap(string $json, string $field): array
    {
        if (trim($json) === '') {
            return [];
        }
        $decoded = json_decode($json, true);
        if (! is_array($decoded)) {
            throw \Illuminate\Validation\ValidationException::withMessages([$field => 'Enter a JSON object of string keys and string values.']);
        }
        foreach ($decoded as $key => $value) {
            if (! is_string($key) || ! is_scalar($value) || trim((string) $value) === '') {
                throw \Illuminate\Validation\ValidationException::withMessages([$field => 'Map values must be non-empty strings.']);
            }
            $decoded[$key] = trim((string) $value);
        }

        return $decoded;
    }
}
