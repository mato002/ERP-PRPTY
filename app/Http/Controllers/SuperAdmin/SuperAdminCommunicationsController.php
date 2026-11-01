<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\PmConversation;
use App\Models\PmConversationMessage;
use App\Models\PmPortalAction;
use App\Services\Property\PropertyCommunicationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class SuperAdminCommunicationsController extends Controller
{
    public function index(Request $request): View
    {
        $status = in_array($request->query('status'), ['open', 'closed'], true) ? $request->query('status') : 'open';
        $channel = in_array($request->query('channel'), ['sms', 'email', 'whatsapp'], true) ? $request->query('channel') : '';
        $search = trim((string) $request->query('q', ''));
        $conversations = PmConversation::withoutGlobalScopes()
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->when($search !== '', fn ($query) => $query->where(function ($sub) use ($search) {
                $sub->where('contact_name', 'like', '%'.$search.'%')->orWhere('contact_address', 'like', '%'.$search.'%')->orWhere('topic', 'like', '%'.$search.'%');
            }))
            ->when($channel !== '', fn ($query) => $query->whereExists(function ($sub) use ($channel) {
                $sub->selectRaw('1')->from('pm_conversation_messages as pcm')->whereColumn('pcm.conversation_id', 'pm_conversations.id')->where('pcm.channel', $channel);
            }))
            ->orderByRaw('CASE WHEN last_inbound_at IS NULL THEN 1 ELSE 0 END')
            ->orderByDesc('last_message_at')->paginate(20)->withQueryString();

        $selected = null;
        $messages = collect();
        $selectedId = (int) $request->query('conversation', 0);
        if ($selectedId > 0) {
            $selected = PmConversation::withoutGlobalScopes()->find($selectedId);
            if ($selected) {
                $messages = PmConversationMessage::withoutGlobalScopes()->where('conversation_id', $selected->id)->orderByDesc('id')->limit(60)->get()->reverse()->values();
            }
        }

        $hasMessages = Schema::hasTable('pm_conversation_messages');
        $metrics = ['open' => (int) PmConversation::withoutGlobalScopes()->where('status', 'open')->count(), 'unanswered' => (int) PmConversation::withoutGlobalScopes()->whereNotNull('last_inbound_at')->whereNull('first_response_at')->where('status', 'open')->count(), 'inbound_30d' => $hasMessages ? (int) PmConversationMessage::withoutGlobalScopes()->where('direction', 'inbound')->where('created_at', '>=', now()->subDays(30))->count() : 0, 'failed_30d' => Schema::hasTable('pm_message_deliveries') ? (int) DB::table('pm_message_deliveries')->where('status', 'failed')->where('created_at', '>=', now()->subDays(30))->count() : 0];

        return view('superadmin.console.communications', compact('conversations', 'selected', 'messages', 'metrics', 'status', 'channel', 'search'));
    }

    public function reply(Request $request, int $conversation, PropertyCommunicationService $service): RedirectResponse
    {
        $record = PmConversation::withoutGlobalScopes()->findOrFail($conversation);
        $data = $request->validate(['channel' => ['required', 'in:sms,email,whatsapp'], 'body' => ['required', 'string', 'max:10000'], 'subject' => ['nullable', 'string', 'max:255']]);
        if ($data['channel'] === 'whatsapp' && (! $record->last_inbound_at || $record->last_inbound_at->lt(now()->subHours(24)))) {
            return back()->withErrors(['body' => 'WhatsApp replies require a recent inbound message within the 24-hour reply window.'])->withInput();
        }
        $target = trim((string) $record->contact_address);
        if ($target === '') {
            $target = (string) PmConversationMessage::withoutGlobalScopes()->where('conversation_id', $record->id)->where('direction', 'inbound')->latest('id')->value('to_address');
        }
        if ($target === '') {
            return back()->withErrors(['body' => 'This conversation has no reply address.']);
        }

        $service->sendNow([
            'created_by_user_id' => (int) $request->user()->id,
            'channel' => $data['channel'], 'category' => $record->category ?: 'general_notice', 'purpose' => 'conversation_reply',
            'subject' => $data['subject'] ?? $record->topic, 'body' => $data['body'], 'priority' => $record->priority ?: 'normal',
            'severity' => 'info', 'recipient_type' => $record->contact_type ?: 'tenant', 'recipient_id' => (int) ($record->contact_id ?? $record->pm_tenant_id ?? 0),
        ], [$target]);
        $record->update(['last_message_at' => now(), 'first_response_at' => $record->first_response_at ?: now()]);
        if (Schema::hasTable('pm_portal_actions')) {
            PmPortalAction::query()->create(['user_id' => (int) $request->user()->id, 'portal_role' => 'super_admin', 'action_key' => 'superadmin.communication.reply', 'notes' => 'Replied to conversation #'.$record->id, 'context' => ['conversation_id' => $record->id, 'channel' => $data['channel']]]);
        }
        return redirect()->route('superadmin.communications', ['conversation' => $record->id])->with('success', 'Reply queued for delivery.');
    }
}
