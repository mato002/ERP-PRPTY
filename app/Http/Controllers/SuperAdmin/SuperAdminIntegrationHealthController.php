<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\PmBankApiConnection;
use App\Models\SmsLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class SuperAdminIntegrationHealthController extends Controller
{
    public function index(Request $request): View
    {
        $agentId = (int) $request->query('agent', 0);
        $channel = trim((string) $request->query('channel', ''));
        $status = trim((string) $request->query('status', ''));

        $agents = User::query()
            ->where('property_portal_role', 'agent')
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'property_workspace_type']);

        $agentMap = $agents->keyBy('id');

        // Map any user (agent or staff) to the workspace owner.
        $employeeOwnerMap = [];
        if (Schema::hasTable('employees')) {
            foreach (DB::table('employees')->whereNotNull('user_id')->get(['user_id', 'agent_user_id']) as $row) {
                $uid = (int) $row->user_id;
                $owner = (int) ($row->agent_user_id ?: $uid);
                $employeeOwnerMap[$uid] = $owner > 0 ? $owner : $uid;
            }
        }
        $resolveOwner = static function (int $userId) use ($employeeOwnerMap): int {
            return $employeeOwnerMap[$userId] ?? $userId;
        };

        // Daraja / M-Pesa platform transactions (callbacks).
        $daraja = collect();
        if (Schema::hasTable('mpesa_platform_transactions')) {
            $daraja = DB::table('mpesa_platform_transactions')
                ->orderByDesc('id')
                ->limit(200)
                ->get()
                ->map(function ($row) use ($agentMap, $resolveOwner) {
                    $meta = json_decode((string) ($row->meta ?? ''), true) ?: [];
                    $ownerId = (int) ($meta['requested_by_user_id'] ?? $meta['agent_user_id'] ?? 0);
                    if ($ownerId === 0 && isset($meta['daraja']['agent_user_id'])) {
                        $ownerId = (int) $meta['daraja']['agent_user_id'];
                    }
                    $ownerId = $ownerId > 0 ? $resolveOwner($ownerId) : 0;
                    $agent = $ownerId > 0 ? $agentMap->get($ownerId) : null;
                    $row->workspace_name = $agent?->name ?? ($ownerId > 0 ? 'User #'.$ownerId : 'Platform');
                    $row->workspace_id = $ownerId > 0 ? $ownerId : null;
                    return $row;
                });

            if ($agentId > 0) {
                $daraja = $daraja->filter(fn ($r) => (int) ($r->workspace_id ?? 0) === $agentId);
            }
            if ($status !== '') {
                $daraja = $daraja->filter(fn ($r) => strtolower((string) $r->status) === strtolower($status));
            }
            $daraja = $daraja->take(60)->values();
        }

        // Failed SMS deliveries.
        $smsFailures = collect();
        if (Schema::hasTable('sms_logs')) {
            $query = SmsLog::query()->orderByDesc('id')->limit(200);
            if ($status !== '') {
                $query->where(function ($q) use ($status) {
                    $q->where('status', $status)->orWhere('delivery_status', $status);
                });
            }
            $smsFailures = $query->get()->map(function (SmsLog $log) use ($agentMap, $resolveOwner) {
                $ownerId = $resolveOwner((int) ($log->user_id ?? 0));
                $agent = $ownerId > 0 ? $agentMap->get($ownerId) : null;
                $log->workspace_name = $agent?->name ?? ($ownerId > 0 ? 'User #'.$ownerId : 'Platform');
                $log->workspace_id = $ownerId > 0 ? $ownerId : null;
                return $log;
            });
            if ($agentId > 0) {
                $smsFailures = $smsFailures->filter(fn ($r) => (int) ($r->workspace_id ?? 0) === $agentId);
            }
            $smsFailures = $smsFailures->filter(fn ($r) => in_array(strtolower((string) ($r->status ?? $r->delivery_status ?? '')), ['failed', 'undelivered', 'rejected', 'expired'], true) || (string) ($r->error ?? '') !== '')->take(60)->values();
        }

        // Bank API connections health.
        $bankConnections = collect();
        if (Schema::hasTable('pm_bank_api_connections')) {
            $bankConnections = PmBankApiConnection::withoutGlobalScopes()
                ->orderByDesc('id')
                ->limit(100)
                ->get()
                ->map(function (PmBankApiConnection $c) use ($agentMap) {
                    $agent = $agentMap->get((int) $c->agent_user_id);
                    $c->workspace_name = $agent?->name ?? 'User #'.$c->agent_user_id;
                    return $c;
                });
            if ($agentId > 0) {
                $bankConnections = $bankConnections->filter(fn ($c) => (int) $c->agent_user_id === $agentId);
            }
            $bankConnections = $bankConnections->values();
        }

        // Failed message deliveries (PM).
        $pmFailures = collect();
        if (Schema::hasTable('pm_message_deliveries')) {
            $pmFailures = DB::table('pm_message_deliveries')
                ->where('status', 'failed')
                ->orderByDesc('id')
                ->limit(60)
                ->get();
        }

        return view('superadmin.console.integration_health', [
            'title' => 'Integration Health & Webhook Logs',
            'agents' => $agents,
            'agentId' => $agentId,
            'channel' => $channel,
            'status' => $status,
            'daraja' => $daraja,
            'smsFailures' => $smsFailures,
            'bankConnections' => $bankConnections,
            'pmFailures' => $pmFailures,
        ]);
    }
}
