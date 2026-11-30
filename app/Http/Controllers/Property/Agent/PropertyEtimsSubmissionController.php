<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Models\Concerns\AgentWorkspaceScope;
use App\Models\PmEtimsConnection;
use App\Models\PmEtimsSubmission;
use App\Models\PmInvoice;
use App\Models\PmLandlordCommissionInvoice;
use App\Services\Property\Integrations\EtimsSubmissionService;
use App\Services\Property\Integrations\EtimsProviderRegistry;
use App\Services\Property\Integrations\DisabledEtimsProvider;
use App\Services\Property\Integrations\LocalEtimsSandboxProvider;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

final class PropertyEtimsSubmissionController extends Controller
{
    public function index(): View
    {
        $agentId = AgentWorkspaceScope::currentAgentUserId() ?? (int) Auth::id();
        $connection = PmEtimsConnection::query()->where('agent_user_id', $agentId)->first();
        $recent = PmEtimsSubmission::query()->with(['invoice', 'commissionInvoice'])->latest('id')->paginate(25)->withQueryString();
        $commissionInvoices = PmLandlordCommissionInvoice::query()->with(['landlord', 'property'])->latest('issue_date')->limit(100)->get();
        $invoices = PmInvoice::query()
            ->whereNotIn('status', [PmInvoice::STATUS_DRAFT, PmInvoice::STATUS_CANCELLED])
            ->with('tenant')
            ->latest('issue_date')
            ->limit(200)
            ->get();

        $adapterName = (string) ($connection?->provider ?? config('etims.provider', 'disabled'));
        $adapter = null;
        $adapterError = null;
        try {
            $adapter = app(EtimsProviderRegistry::class)->resolve($adapterName);
        } catch (\Throwable $exception) {
            $adapterError = $exception->getMessage();
        }
        $readiness = [
            ['label' => 'Workspace taxpayer connection', 'ready' => $connection !== null, 'detail' => $connection ? 'Taxpayer PIN and workspace connection are saved' : 'Save the taxpayer and device details first'],
            ['label' => 'Taxpayer PIN format', 'ready' => $connection && preg_match('/^[A-Z][0-9]{9}[A-Z]$/i', (string) $connection->kra_pin) === 1, 'detail' => $connection ? 'Confirm the PIN against the taxpayer’s KRA certificate' : 'No taxpayer PIN configured'],
            ['label' => 'Provider adapter', 'ready' => $adapter !== null && ! $adapter instanceof DisabledEtimsProvider, 'detail' => $adapter ? ($adapter instanceof LocalEtimsSandboxProvider ? 'Local simulator only; it cannot issue fiscal receipts' : 'Adapter registered: '.$adapter->key()) : ($adapterError ?: 'No adapter registered')],
            ['label' => 'Production taxpayer approval', 'ready' => $connection && $connection->environment === 'production' && $connection->status === 'approved' && $connection->approved_at !== null, 'detail' => $connection?->environment === 'production' ? ($connection->status === 'approved' && $connection->approved_at ? 'Approval recorded' : 'Production submission stays blocked until KRA approval is recorded') : 'Sandbox mode; no fiscal receipt will be issued'],
            ['label' => 'Device serial', 'ready' => filled($connection?->device_serial), 'detail' => filled($connection?->device_serial) ? 'Device serial saved' : 'Add the approved device serial'],
            ['label' => 'Tax and item mappings', 'ready' => ! empty($connection?->tax_code_map) && ! empty($connection?->item_code_map), 'detail' => ! empty($connection?->tax_code_map) && ! empty($connection?->item_code_map) ? 'Mappings saved; each invoice is still validated separately' : 'Configure the taxpayer’s KRA tax and item code mappings'],
        ];
        $productionReady = $connection
            && $connection->environment === 'production'
            && $connection->status === 'approved'
            && $connection->approved_at !== null
            && $adapter !== null
            && ! $adapter instanceof DisabledEtimsProvider
            && ! $adapter instanceof LocalEtimsSandboxProvider;

        return property_view('property.agent.revenue.etims_submissions', compact('connection', 'recent', 'invoices', 'commissionInvoices', 'readiness', 'productionReady'));
    }

    public function prepare(Request $request, PmInvoice $invoice, EtimsSubmissionService $service): RedirectResponse
    {
        $agentId = AgentWorkspaceScope::currentAgentUserId() ?? (int) $request->user()->id;
        $connection = PmEtimsConnection::query()->where('agent_user_id', $agentId)->first();
        if (! $connection) {
            return back()->withErrors(['etims' => 'Save the workspace eTIMS taxpayer and device setup first.']);
        }
        if (in_array($invoice->status, [PmInvoice::STATUS_DRAFT, PmInvoice::STATUS_CANCELLED], true)) {
            return back()->withErrors(['etims' => 'Only issued invoices or credit notes can be prepared for eTIMS.']);
        }

        try {
            $submission = $service->prepareInvoice($invoice, $connection);
        } catch (\Throwable $exception) {
            return back()->withErrors(['etims' => $exception->getMessage()]);
        }

        return back()->with('status', 'Invoice snapshot queued as '.$submission->document_key.'. No request was sent to KRA.');
    }

    public function submit(PmEtimsSubmission $submission, EtimsSubmissionService $service): RedirectResponse
    {
        $result = $service->submit($submission);
        $message = match ($result->status) {
            PmEtimsSubmission::STATUS_SIMULATED => 'Local sandbox contract test passed. No KRA fiscal receipt was issued.',
            PmEtimsSubmission::STATUS_SUBMITTED => 'Provider accepted the invoice. Control number: '.($result->control_number ?: 'recorded'),
            PmEtimsSubmission::STATUS_FAILED => 'Submission failed: '.($result->last_error ?: 'check the provider response.'),
            default => 'Submission is already in progress or awaiting provider setup.',
        };

        return back()->with($result->status === PmEtimsSubmission::STATUS_FAILED ? 'error' : 'status', $message);
    }

    public function prepareCommission(PmLandlordCommissionInvoice $invoice, EtimsSubmissionService $service): RedirectResponse
    {
        $agentId = AgentWorkspaceScope::currentAgentUserId() ?? (int) Auth::id();
        $connection = PmEtimsConnection::query()->where('agent_user_id', $agentId)->first();
        if (! $connection) return back()->withErrors(['etims' => 'Save the workspace eTIMS taxpayer and device setup first.']);
        try {
            $submission = $service->prepareCommissionInvoice($invoice, $connection);
        } catch (\Throwable $exception) {
            $invoice->update(['status' => 'etims_blocked', 'etims_error' => mb_substr($exception->getMessage(), 0, 1000)]);
            return back()->withErrors(['etims' => $exception->getMessage()]);
        }
        return back()->with('status', 'Commission invoice snapshot queued as '.$submission->document_key.'. No request was sent to KRA.');
    }
}
