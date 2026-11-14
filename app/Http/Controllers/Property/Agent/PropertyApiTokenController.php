<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Models\PmApiToken;
use App\Models\Concerns\AgentWorkspaceScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PropertyApiTokenController extends Controller
{
    public function index(Request $request): View
    {
        $agentId = $this->agentId($request);
        $tokens = PmApiToken::query()->where('agent_user_id', $agentId)->latest()->get();

        return property_view('property.agent.settings.api_tokens', compact('tokens'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'expires_in_days' => ['nullable', 'integer', 'min:1', 'max:365'],
        ]);
        $secret = 'pe_live_'.bin2hex(random_bytes(32));
        $token = PmApiToken::query()->create([
            'agent_user_id' => $this->agentId($request),
            'name' => trim($data['name']),
            'token_hash' => hash('sha256', $secret),
            'token_prefix' => substr($secret, 0, 16),
            'abilities' => ['properties:read', 'units:read'],
            'expires_at' => ! empty($data['expires_in_days']) ? now()->addDays((int) $data['expires_in_days']) : null,
        ]);

        return redirect()->route('property.settings.api_tokens')
            ->with('new_api_token', $secret)
            ->with('status', 'API token created. Copy it now; it will not be shown again.');
    }

    public function revoke(Request $request, PmApiToken $pmApiToken): RedirectResponse
    {
        abort_unless((int) $pmApiToken->agent_user_id === $this->agentId($request), 404);
        if ($pmApiToken->revoked_at === null) {
            $pmApiToken->forceFill(['revoked_at' => now()])->save();
        }

        return redirect()->route('property.settings.api_tokens')->with('status', 'API token revoked.');
    }

    private function agentId(Request $request): int
    {
        return AgentWorkspaceScope::currentAgentUserId() ?? (int) $request->user()->id;
    }
}
