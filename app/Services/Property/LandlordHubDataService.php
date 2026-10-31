<?php

namespace App\Services\Property;

use App\Models\PmLandlordLedgerEntry;
use App\Models\PmFinanceAuditLog;
use App\Models\PmLandlordDocument;
use App\Models\PmMessageLog;
use App\Models\PmLandlordPayout;
use App\Models\PmLandlordRemittanceRequest;
use App\Models\PmLease;
use App\Models\PropertyUnit;
use App\Models\User;
use App\Support\Property\WorkspaceRowAlert;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class LandlordHubDataService
{
    public function __construct(
        private readonly AgentCommissionService $commission,
        private readonly LandlordPaymentFeesService $paymentFees,
    ) {}

    /**
     * @param  list<int>  $propertyIds
     * @return array<string, mixed>
     */
    public function forTab(string $tab, User $landlord, array $propertyIds, Carbon $periodStart, Carbon $periodEnd, string $periodMonth): array
    {
        return match ($tab) {
            'units' => ['unitRows' => $this->unitRows($propertyIds)],
            'commission' => $this->commissionTab($landlord->id, $periodStart, $periodEnd),
            'settlements' => $this->settlementsTab($landlord->id, $periodMonth),
            'ledger' => ['ledgerRows' => $this->ledgerRows($landlord->id, $propertyIds)],
            'activity' => ['activityRows' => $this->activityRows($landlord)],
            default => [],
        };
    }

    /** @return list<array<string, mixed>> */
    private function activityRows(User $landlord): array
    {
        $events = collect();
        if (\Illuminate\Support\Facades\Schema::hasTable('pm_message_logs')) {
            $addresses = collect([$landlord->email, $landlord->phone])->map(fn ($value) => trim((string) $value))->filter()->values();
            foreach (PmMessageLog::query()
                ->whereIn('to_address', $addresses->all())
                ->latest('created_at')->limit(100)->get() as $log) {
                $events->push([
                    'at' => $log->sent_at ?? $log->created_at,
                    'type' => 'Message · '.strtoupper((string) $log->channel),
                    'detail' => trim(($log->subject ? $log->subject.' — ' : '').(string) ($log->delivery_error ?: 'Sent to '.$log->to_address)),
                    'status' => ucfirst((string) ($log->delivery_status ?: ($log->sent_at ? 'sent' : 'logged'))),
                    'actor' => 'System / agent',
                ]);
            }
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('pm_landlord_documents')) {
            foreach (PmLandlordDocument::query()->with('uploadedByUser')->where('user_id', $landlord->id)->latest()->limit(100)->get() as $document) {
                $events->push([
                    'at' => $document->created_at,
                    'type' => 'Document uploaded',
                    'detail' => $document->name.($document->description ? ' — '.$document->description : ''),
                    'status' => 'On file',
                    'actor' => $document->uploadedByUser?->name ?? 'Unknown',
                ]);
            }
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('pm_finance_audit_logs')) {
            foreach (PmFinanceAuditLog::query()->with('actor')->where('entity_type', 'landlord')->where('entity_id', $landlord->id)->latest('occurred_at')->limit(100)->get() as $log) {
                $events->push([
                    'at' => $log->occurred_at,
                    'type' => Str::headline($log->action),
                    'detail' => $log->summary ?: json_encode($log->payload ?? [], JSON_UNESCAPED_SLASHES),
                    'status' => 'Recorded',
                    'actor' => $log->actor?->name ?? 'System',
                ]);
            }
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('pm_landlord_payouts') && \Illuminate\Support\Facades\Schema::hasTable('pm_landlord_payout_items')) {
            foreach (PmLandlordPayout::query()->whereHas('items', fn ($query) => $query->where('landlord_id', $landlord->id))
                ->with(['items' => fn ($query) => $query->where('landlord_id', $landlord->id)])
                ->latest()->limit(100)->get() as $payout) {
                $events->push([
                    'at' => $payout->paid_at ?? $payout->updated_at ?? $payout->created_at,
                    'type' => 'Payout · '.ucfirst((string) ($payout->payout_status ?: $payout->status)),
                    'detail' => 'KES '.number_format((float) $payout->items->sum('amount'), 2).' across '.$payout->items->count().' payout line(s)'.($payout->payout_transaction_id ? ' · Ref '.$payout->payout_transaction_id : ''),
                    'status' => ucfirst((string) ($payout->payout_status ?: $payout->status)),
                    'actor' => 'Agent / payout system',
                ]);
            }
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('pm_landlord_remittance_requests')) {
            foreach (PmLandlordRemittanceRequest::query()->where('user_id', $landlord->id)->with('processedBy')->latest()->limit(100)->get() as $remittance) {
                $events->push([
                    'at' => $remittance->paid_at ?? $remittance->acknowledged_at ?? $remittance->updated_at ?? $remittance->created_at,
                    'type' => 'Remittance request',
                    'detail' => 'KES '.number_format((float) $remittance->amount, 2).' · '.ucfirst((string) $remittance->destination).($remittance->paid_reference ? ' · Ref '.$remittance->paid_reference : ''),
                    'status' => $remittance->statusLabel(),
                    'actor' => $remittance->processedBy?->name ?? 'Landlord / system',
                ]);
            }
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('pm_landlord_ledger_entries')) {
            foreach (PmLandlordLedgerEntry::query()->with('property')->where('user_id', $landlord->id)->latest('occurred_at')->limit(150)->get() as $entry) {
                $events->push([
                    'at' => $entry->occurred_at ?? $entry->created_at,
                    'type' => 'Landlord ledger · '.ucfirst((string) $entry->direction),
                    'detail' => 'KES '.number_format((float) $entry->amount, 2).' · '.($entry->property?->name ?? 'Portfolio').($entry->description ? ' · '.$entry->description : ''),
                    'status' => $entry->reversed_at ? 'Reversed' : 'Posted',
                    'actor' => 'Accounting',
                ]);
            }
        }

        return $events->sortByDesc(fn (array $event) => $event['at']?->getTimestamp() ?? 0)->take(200)->values()->all();
    }

    /**
     * @param  list<int>  $propertyIds
     * @return list<array<string, mixed>>
     */
    public function unitRows(array $propertyIds): array
    {
        if ($propertyIds === []) {
            return [];
        }

        $units = PropertyUnit::query()
            ->with([
                'property',
                'leases' => fn ($q) => $q->where('pm_leases.status', PmLease::STATUS_ACTIVE)->with('pmTenant'),
            ])
            ->whereIn('property_id', $propertyIds)
            ->orderBy('property_id')
            ->orderBy('label')
            ->get();

        $activeLeases = DB::table('pm_lease_unit as lu')
            ->join('pm_leases as l', 'l.id', '=', 'lu.pm_lease_id')
            ->join('pm_tenants as t', 't.id', '=', 'l.pm_tenant_id')
            ->whereIn('lu.property_unit_id', $units->pluck('id'))
            ->where('l.status', PmLease::STATUS_ACTIVE)
            ->select([
                'lu.property_unit_id',
                't.name as tenant_name',
                'l.monthly_rent',
                'l.end_date',
            ])
            ->get()
            ->keyBy('property_unit_id');

        return $units->map(function (PropertyUnit $unit) use ($activeLeases) {
            $lease = $activeLeases->get($unit->id);

            return [
                'property_id' => (int) $unit->property_id,
                'property_name' => (string) ($unit->property?->name ?? '—'),
                'unit_id' => (int) $unit->id,
                'unit_label' => (string) $unit->label,
                'status' => (string) $unit->status,
                'status_label' => PropertyUnit::statusOptions()[$unit->status] ?? ucfirst((string) $unit->status),
                'tenant_name' => $lease ? (string) $lease->tenant_name : '—',
                'monthly_rent' => $lease ? (float) $lease->monthly_rent : null,
                'lease_end' => $lease && $lease->end_date ? (string) $lease->end_date : null,
                'row_tone' => WorkspaceRowAlert::forSnapshot(
                    (string) $unit->status,
                    $lease !== null,
                ),
                'unit' => $unit,
            ];
        })->values()->all();
    }

    /**
     * @return array{commissionRows: list<array<string, mixed>>, commissionTotals: array<string, float>}
     */
    public function commissionTab(int $landlordId, Carbon $periodStart, Carbon $periodEnd): array
    {
        $aggregate = $this->commission->aggregate($periodStart, $periodEnd, $landlordId);

        return [
            'commissionRows' => $aggregate['rows'],
            'commissionTotals' => $aggregate['totals'],
        ];
    }

    /**
     * @return array{settlementRows: list<array<string, mixed>>}
     */
    public function settlementsTab(int $landlordId, string $periodMonth): array
    {
        $grid = $this->paymentFees->buildGrid([
            'landlord_id' => $landlordId,
            'month' => $periodMonth,
            'show_zero' => true,
        ]);

        return ['settlementRows' => $grid['rows']];
    }

    /**
     * @param  list<int>  $propertyIds
     * @return Collection<int, PmLandlordLedgerEntry>
     */
    public function ledgerRows(int $landlordId, array $propertyIds): Collection
    {
        if ($propertyIds === []) {
            return collect();
        }

        return PmLandlordLedgerEntry::query()
            ->with('property')
            ->where('user_id', $landlordId)
            ->whereIn('property_id', $propertyIds)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(150)
            ->get();
    }
}
