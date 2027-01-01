<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\SmsWallet;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class SuperAdminSmsWalletController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', ''));

        $agents = User::query()
            ->where('property_portal_role', 'agent')
            ->when($q !== '', fn ($b) => $b->where(function ($sub) use ($q) {
                $sub->where('name', 'like', '%'.$q.'%')
                    ->orWhere('email', 'like', '%'.$q.'%');
            }))
            ->when(Schema::hasColumn('users', 'property_workspace_type') && $status !== '', fn ($b) => $b->where('property_workspace_type', $status))
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'property_workspace_type']);

        $agentMap = $agents->keyBy('id');

        // Map any user (agent or staff) to the workspace owner that owns its SMS activity.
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

        $walletsByAgent = [];
        if (Schema::hasTable('sms_wallets')) {
            foreach (SmsWallet::query()->get() as $wallet) {
                $key = (int) ($wallet->agent_user_id ?? 0);
                $walletsByAgent[$key] = $wallet;
            }
        }

        // Aggregate sent/failed SMS counts per workspace owner (resolving staff -> agent).
        $sentByOwner = [];
        if (Schema::hasTable('sms_logs')) {
            $rows = DB::table('sms_logs')
                ->select('user_id', DB::raw('COUNT(*) as sent_count'), DB::raw('SUM(CASE WHEN status = "failed" THEN 1 ELSE 0 END) as failed_count'))
                ->groupBy('user_id')
                ->get();
            foreach ($rows as $r) {
                $owner = $resolveOwner((int) $r->user_id);
                if (! isset($sentByOwner[$owner])) {
                    $sentByOwner[$owner] = ['sent_count' => 0, 'failed_count' => 0];
                }
                $sentByOwner[$owner]['sent_count'] += (int) $r->sent_count;
                $sentByOwner[$owner]['failed_count'] += (int) $r->failed_count;
            }
        }

        // Aggregate topups per workspace owner.
        $topupsByOwner = [];
        if (Schema::hasTable('sms_wallet_topups')) {
            $rows = DB::table('sms_wallet_topups')
                ->select('user_id', DB::raw('COUNT(*) as topup_count'), DB::raw('MAX(created_at) as last_topup_at'), DB::raw('COALESCE(SUM(amount),0) as topup_total'))
                ->groupBy('user_id')
                ->get();
            foreach ($rows as $r) {
                $owner = $resolveOwner((int) $r->user_id);
                if (! isset($topupsByOwner[$owner])) {
                    $topupsByOwner[$owner] = ['topup_count' => 0, 'last_topup_at' => null, 'topup_total' => 0.0];
                }
                $topupsByOwner[$owner]['topup_count'] += (int) $r->topup_count;
                $topupsByOwner[$owner]['topup_total'] += (float) $r->topup_total;
                if ($r->last_topup_at !== null && ($topupsByOwner[$owner]['last_topup_at'] === null || $r->last_topup_at > $topupsByOwner[$owner]['last_topup_at'])) {
                    $topupsByOwner[$owner]['last_topup_at'] = $r->last_topup_at;
                }
            }
        }

        $rows = $agents->map(function (User $agent) use ($walletsByAgent, $sentByOwner, $topupsByOwner) {
            $wallet = $walletsByAgent[(int) $agent->id] ?? null;
            $sent = $sentByOwner[(int) $agent->id] ?? null;
            $topup = $topupsByOwner[(int) $agent->id] ?? null;

            return [
                'agent' => $agent,
                'balance' => $wallet ? (float) $wallet->balance : 0.0,
                'sent_count' => (int) ($sent['sent_count'] ?? 0),
                'failed_count' => (int) ($sent['failed_count'] ?? 0),
                'topup_count' => (int) ($topup['topup_count'] ?? 0),
                'topup_total' => (float) ($topup['topup_total'] ?? 0),
                'last_topup_at' => $topup['last_topup_at'] ?? null,
            ];
        })->values();

        // Recent topups from M-Pesa platform transactions tagged as sms_wallet_topup.
        $recentTopups = collect();
        if (Schema::hasTable('mpesa_platform_transactions')) {
            $recentTopups = DB::table('mpesa_platform_transactions')
                ->orderByDesc('id')
                ->limit(100)
                ->get()
                ->filter(function ($row) {
                    $meta = json_decode((string) ($row->meta ?? ''), true);
                    return is_array($meta) && (($meta['purpose'] ?? '') === 'sms_wallet_topup');
                })
                ->take(40)
                ->values();
        }

        // Resolve workspace name for each topup.
        $recentTopups = $recentTopups->map(function ($row) use ($agentMap, $resolveOwner) {
            $meta = json_decode((string) ($row->meta ?? ''), true) ?: [];
            $ownerId = (int) ($meta['requested_by_user_id'] ?? $meta['agent_user_id'] ?? 0);
            $ownerId = $ownerId > 0 ? $resolveOwner($ownerId) : 0;
            $agent = $ownerId > 0 ? $agentMap->get($ownerId) : null;
            $row->workspace_name = $agent?->name ?? ($ownerId > 0 ? 'User #'.$ownerId : 'Platform');
            $row->workspace_email = $agent?->email;
            return $row;
        });

        return view('superadmin.console.sms_wallets', [
            'title' => 'SMS Wallets',
            'rows' => $rows,
            'recentTopups' => $recentTopups,
            'q' => $q,
            'status' => $status,
            'totalBalance' => $rows->sum('balance'),
            'totalTopups' => $recentTopups->count(),
        ]);
    }
}
