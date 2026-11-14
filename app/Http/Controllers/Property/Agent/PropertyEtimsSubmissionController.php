<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Models\Concerns\AgentWorkspaceScope;
use App\Models\PmEtimsConnection;
use App\Models\PmEtimsSubmission;
use App\Models\PmInvoice;
use App\Services\Property\Integrations\EtimsSubmissionService;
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
        $recent = PmEtimsSubmission::query()->with('invoice')->latest('id')->paginate(25)->withQueryString();
        $invoices = PmInvoice::query()
            ->whereNotIn('status', [PmInvoice::STATUS_DRAFT, PmInvoice::STATUS_CANCELLED])
            ->with('tenant')
            ->latest('issue_date')
            ->limit(200)
            ->get();

        return property_view('property.agent.revenue.etims_submissions', compact('connection', 'recent', 'invoices'));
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
}
