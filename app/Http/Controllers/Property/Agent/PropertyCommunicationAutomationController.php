<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Models\PmCommunicationAutomationRule;
use App\Models\PmMessageTemplate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PropertyCommunicationAutomationController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->hasPmPermission('communications.manage'), 403);

        return property_view('property.agent.communications.automations', [
            'rules' => PmCommunicationAutomationRule::query()->with('template')->latest('id')->paginate(25),
            'editingRule' => $request->integer('edit') > 0
                ? PmCommunicationAutomationRule::query()->with('template')->findOrFail($request->integer('edit'))
                : null,
            'runs' => \App\Models\PmCommunicationAutomationRun::query()->with('rule:id,name')->latest('id')->limit(30)->get(),
            'templates' => PmMessageTemplate::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'channel', 'body']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()->hasPmPermission('communications.manage'), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'trigger_key' => ['required', Rule::in(['lease_expiring', 'rent_overdue', 'maintenance_status'])],
            'audience' => ['required', Rule::in(['tenant', 'landlord'])],
            'channel' => ['required', Rule::in(['sms', 'email'])],
            'days_offset' => ['required', 'integer', 'min:0', 'max:90'],
            'template_id' => ['nullable', 'integer', 'exists:pm_message_templates,id'],
            'body' => ['required_without:template_id', 'nullable', 'string', 'max:5000'],
            'maintenance_status' => ['nullable', Rule::in(['open', 'assigned', 'in_progress', 'on_hold', 'resolved', 'closed'])],
        ]);

        $template = ! empty($data['template_id']) ? PmMessageTemplate::query()->findOrFail($data['template_id']) : null;
        if ($template && (string) $template->channel !== $data['channel']) {
            return back()->withInput()->withErrors(['template_id' => 'Choose a template for the selected channel.']);
        }

        PmCommunicationAutomationRule::query()->create([
            'created_by_user_id' => $request->user()->id,
            'name' => $data['name'],
            'trigger_key' => $data['trigger_key'],
            'audience' => $data['audience'],
            'channel' => $data['channel'],
            'days_offset' => $data['days_offset'],
            'template_id' => $template?->id,
            'settings' => [
                'body' => $data['body'] ?? $template?->body,
                'maintenance_status' => $data['maintenance_status'] ?? null,
            ],
            'is_active' => true,
        ]);

        return back()->with('success', 'Communication automation created and activated.');
    }

    public function toggle(Request $request, PmCommunicationAutomationRule $rule): RedirectResponse
    {
        abort_unless($request->user()->hasPmPermission('communications.manage'), 403);
        $rule->update(['is_active' => ! $rule->is_active]);

        return back()->with('success', $rule->is_active ? 'Automation enabled.' : 'Automation paused.');
    }

    public function update(Request $request, PmCommunicationAutomationRule $rule): RedirectResponse
    {
        abort_unless($request->user()->hasPmPermission('communications.manage'), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'trigger_key' => ['required', Rule::in(['lease_expiring', 'rent_overdue', 'maintenance_status'])],
            'audience' => ['required', Rule::in(['tenant', 'landlord'])],
            'channel' => ['required', Rule::in(['sms', 'email'])],
            'days_offset' => ['required', 'integer', 'min:0', 'max:90'],
            'template_id' => ['nullable', 'integer', 'exists:pm_message_templates,id'],
            'body' => ['required_without:template_id', 'nullable', 'string', 'max:5000'],
            'maintenance_status' => ['nullable', Rule::in(['open', 'assigned', 'in_progress', 'on_hold', 'resolved', 'closed'])],
        ]);

        $template = ! empty($data['template_id']) ? PmMessageTemplate::query()->findOrFail($data['template_id']) : null;
        if ($template && (string) $template->channel !== $data['channel']) {
            return back()->withInput()->withErrors(['template_id' => 'Choose a template for the selected channel.']);
        }

        $rule->update([
            'name' => $data['name'],
            'trigger_key' => $data['trigger_key'],
            'audience' => $data['audience'],
            'channel' => $data['channel'],
            'days_offset' => $data['days_offset'],
            'template_id' => $template?->id,
            'settings' => [
                'body' => $data['body'] ?? $template?->body,
                'maintenance_status' => $data['maintenance_status'] ?? null,
            ],
        ]);

        return redirect()->route('property.communications.automations')->with('success', 'Automation updated.');
    }

    public function destroy(Request $request, PmCommunicationAutomationRule $rule): RedirectResponse
    {
        abort_unless($request->user()->hasPmPermission('communications.manage'), 403);
        $rule->delete();

        return back()->with('success', 'Automation deleted.');
    }
}
