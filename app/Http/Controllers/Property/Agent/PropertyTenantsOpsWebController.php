<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Models\PmLease;
use App\Models\LeaseDepositLine;
use App\Models\PmLeaseDepositDeduction;
use App\Models\PmInvoice;
use App\Models\PmTenant;
use App\Models\PmTenantNotice;
use App\Models\PmTenantNoticeEvent;
use App\Models\PmUnitMovement;
use App\Models\Property;
use App\Models\PropertyPortalSetting;
use App\Models\PropertyUnit;
use App\Services\Property\PropertyCommunicationService;
use App\Support\CsvExport;
use App\Support\Property\PhoneLink;
use App\Support\Property\TenantNoticeTypes;
use App\Support\TabularExport;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\View\View;

class PropertyTenantsOpsWebController extends Controller
{
    public function downloadNoticePdf(PmTenantNotice $notice, \App\Services\Property\PropertyLegalDocumentPdfService $documents)
    {
        return response($documents->tenantNotice($notice), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="tenant-notice-'.$notice->id.'.pdf"',
        ]);
    }

    public function previewNotice(PmTenantNotice $notice, \App\Services\Property\PropertyLegalDocumentPdfService $documents)
    {
        return response($documents->tenantNoticeHtml($notice), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function updateNoticeDocument(Request $request, PmTenantNotice $notice): RedirectResponse
    {
        if (! in_array((string) $notice->status, ['draft', 'pending_approval'], true)) {
            return back()->withErrors(['notice' => 'Only draft or pending-approval notices can be edited. Reopen the notice through the approval workflow first.']);
        }

        $data = $request->validate([
            'notes' => ['nullable', 'string', 'max:5000'],
            'due_on' => ['nullable', 'date'],
            'effective_date' => ['nullable', 'date'],
            'expiry_date' => ['nullable', 'date', 'after_or_equal:effective_date'],
            'notice_period_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
        ]);
        $before = $notice->only(array_keys($data));
        $notice->fill($data)->save();

        $this->logNoticeEvent(
            $notice,
            'document_updated',
            (string) $notice->status,
            (string) $notice->status,
            (int) $request->user()->id,
            'Draft notice document details updated.',
            ['before' => $before, 'after' => $notice->only(array_keys($data))]
        );

        return back()->with('success', 'Notice details updated. Preview it before submitting for approval.');
    }

    private function isLegalNoticeType(string $noticeType): bool
    {
        $normalized = strtolower(trim($noticeType));
        return str_contains($normalized, 'legal')
            || str_contains($normalized, 'arrears')
            || str_contains($normalized, 'evict')
            || str_contains($normalized, 'vacate')
            || str_contains($normalized, 'termination');
    }

    /**
     * @return list<string>
     */
    private function legalNoticeStatuses(): array
    {
        return [
            'draft',
            'pending_approval',
            'approved',
            'sent',
            'delivered',
            'acknowledged',
            'disputed',
            'expired',
            'cancelled',
            'escalated',
            'closed',
        ];
    }

    /**
     * @return array<string, list<string>>
     */
    private function legalNoticeTransitions(): array
    {
        return [
            'draft' => ['pending_approval', 'approved', 'cancelled'],
            'pending_approval' => ['approved', 'cancelled'],
            'approved' => ['sent', 'cancelled'],
            'sent' => ['delivered', 'acknowledged', 'disputed', 'expired', 'escalated'],
            'delivered' => ['acknowledged', 'disputed', 'expired', 'escalated'],
            'acknowledged' => ['closed', 'escalated'],
            'disputed' => ['sent', 'escalated', 'closed'],
            'expired' => ['escalated', 'closed'],
            'escalated' => ['sent', 'closed'],
            'cancelled' => [],
            'closed' => [],
        ];
    }

    private function backfillMovementsFromLeases(): void
    {
        // Populate movement rows for existing leases so the page isn't empty.
        // This is idempotent-ish via notes "Lease #ID" checks.
        $leases = PmLease::query()
            ->with(['pmTenant:id,name', 'units:id'])
            ->whereIn('status', [PmLease::STATUS_ACTIVE, PmLease::STATUS_EXPIRED, PmLease::STATUS_TERMINATED])
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        foreach ($leases as $lease) {
            $unitIds = $lease->units->pluck('id')->map(fn ($v) => (int) $v)->all();
            if ($unitIds === []) {
                continue;
            }

            $needle = 'Lease #'.$lease->id;
            $tenantName = $lease->pmTenant?->name ?? '—';
            $notes = 'Auto: '.$needle.' (Tenant: '.$tenantName.')';

            if ($lease->status === PmLease::STATUS_ACTIVE) {
                $date = $lease->start_date?->format('Y-m-d');
                foreach ($unitIds as $unitId) {
                    $exists = PmUnitMovement::query()
                        ->where('property_unit_id', $unitId)
                        ->where('movement_type', 'move_in')
                        ->where('notes', 'like', '%'.$needle.'%')
                        ->exists();
                    if ($exists) {
                        continue;
                    }
                    PmUnitMovement::query()->create([
                        'property_unit_id' => $unitId,
                        'movement_type' => 'move_in',
                        'status' => 'done',
                        'scheduled_on' => $date,
                        'completed_on' => $date,
                        'notes' => $notes,
                        'user_id' => null,
                    ]);
                }
            }

            if (in_array($lease->status, [PmLease::STATUS_EXPIRED, PmLease::STATUS_TERMINATED], true)) {
                $date = $lease->end_date?->format('Y-m-d') ?? now()->toDateString();
                foreach ($unitIds as $unitId) {
                    $exists = PmUnitMovement::query()
                        ->where('property_unit_id', $unitId)
                        ->where('movement_type', 'move_out')
                        ->where('notes', 'like', '%'.$needle.'%')
                        ->exists();
                    if ($exists) {
                        continue;
                    }
                    PmUnitMovement::query()->create([
                        'property_unit_id' => $unitId,
                        'movement_type' => 'move_out',
                        'status' => 'done',
                        'scheduled_on' => $date,
                        'completed_on' => $date,
                        'notes' => $notes,
                        'user_id' => null,
                    ]);
                }
            }
        }
    }

    public function movements(Request $request)
    {
        $this->backfillMovementsFromLeases();

        $tenantMoveInEnabled = PropertyPortalSetting::getWorkspaceValue('form_tenant_move_in_enabled', '1') === '1';
        $filters = $request->only(['q', 'movement_type', 'status', 'unit_id', 'property_id', 'from', 'to', 'sort', 'dir', 'preset']);
        $preset = trim((string) ($filters['preset'] ?? ''));
        if ($preset === 'planned') {
            $filters['status'] = 'planned';
        } elseif ($preset === 'in_progress') {
            $filters['status'] = 'in_progress';
        } elseif ($preset === 'done') {
            $filters['status'] = 'done';
        } elseif ($preset === 'move_out') {
            $filters['movement_type'] = 'move_out';
        }

        $export = strtolower(trim((string) $request->query('export', '')));
        $baseQuery = $this->movementsQuery($filters);
        $movements = (clone $baseQuery)->get();
        $this->hydrateMovementTenants($movements);
        $movementsPage = (clone $baseQuery)->paginate(\App\Support\ListPageSize::resolve(request()->input('per_page'), 100))->withQueryString();
        $this->hydrateMovementTenants($movementsPage->getCollection());

        if (in_array($export, ['csv', 'pdf', 'word'], true)) {
            return TabularExport::stream(
                'tenant-movements',
                ['ID', 'Tenant', 'Ac/No', 'Phone', 'Property', 'Unit', 'Type', 'Status', 'Scheduled On', 'Completed On', 'Notes'],
                function () use ($movements) {
                    return $movements->map(function (PmUnitMovement $m) {
                        $party = $this->movementParty($m);

                        return [
                            (string) $m->id,
                            $party['name'],
                            $party['account'],
                            $party['phone'],
                            (string) ($m->unit?->property?->name ?? ''),
                            (string) ($m->unit?->label ?? ''),
                            (string) str_replace('_', ' ', $m->movement_type),
                            (string) $m->status,
                            (string) ($m->scheduled_on?->format('Y-m-d') ?? ''),
                            (string) ($m->completed_on?->format('Y-m-d') ?? ''),
                            (string) ($m->notes ?? ''),
                        ];
                    });
                },
                $export
            );
        }

        $stats = [
            ['label' => 'Events', 'value' => (string) $movements->count(), 'hint' => ''],
            ['label' => 'Planned', 'value' => (string) $movements->where('status', 'planned')->count(), 'hint' => ''],
            ['label' => 'Done', 'value' => (string) $movements->where('status', 'done')->count(), 'hint' => ''],
            ['label' => 'Move-ins / move-outs', 'value' => $movements->where('movement_type', 'move_in')->count().' / '.$movements->where('movement_type', 'move_out')->count(), 'hint' => 'Filtered'],
        ];

        $rows = $movementsPage->getCollection()->map(function (PmUnitMovement $m) {
            $propertyId = $m->unit?->property_id;
            $propertyName = (string) ($m->unit?->property?->name ?? 'Unknown property');
            $unitLabel = (string) ($m->unit?->label ?? 'Unknown unit');
            $items = [];
            if (! in_array($m->status, ['done', 'cancelled'], true)) {
                $items[] = '<form method="POST" action="'.route('property.tenants.movements.status', $m).'">'.csrf_field().
                    '<input type="hidden" name="status" value="in_progress" />'.
                    '<button type="submit" class="block w-full px-3 py-2 text-left text-xs text-slate-700 hover:bg-slate-50">Start</button>'.
                    '</form>';
                $items[] = '<form method="POST" action="'.route('property.tenants.movements.status', $m).'">'.csrf_field().
                    '<input type="hidden" name="status" value="done" />'.
                    '<button type="submit" class="block w-full px-3 py-2 text-left text-xs text-emerald-700 hover:bg-emerald-50">Mark done</button>'.
                    '</form>';
            }
            $extra = [];
            if ($propertyId) {
                $extra[] = '<a href="'.route('property.properties.show', ['property' => $propertyId], absolute: false).'" class="block px-3 py-2 text-xs text-indigo-700 hover:bg-indigo-50">View property</a>';
                $extra[] = '<a href="'.route('property.properties.units', ['property_id' => $propertyId], absolute: false).'" class="block px-3 py-2 text-xs text-slate-700 hover:bg-slate-50">Open units</a>';
            } else {
                $extra[] = '<span class="block px-3 py-2 text-xs text-rose-700">Missing unit/property link</span>';
            }
            $party = $this->movementParty($m);
            if ($party['tenant'] instanceof PmTenant) {
                $extra[] = '<a href="'.route('property.tenants.show', $party['tenant']).'" class="block px-3 py-2 text-xs text-indigo-700 hover:bg-indigo-50">View tenant</a>';
            }
            if ($m->movement_type === 'move_in') {
                $extra[] = '<a href="'.route('property.tenants.leases', ['unit_id' => $m->property_unit_id], absolute: false).'" class="block px-3 py-2 text-xs text-emerald-700 hover:bg-emerald-50">Lease flow</a>';
            } else {
                $extra[] = '<a href="'.route('property.tenants.notices', ['unit_id' => $m->property_unit_id], absolute: false).'" class="block px-3 py-2 text-xs text-amber-700 hover:bg-amber-50">Notice flow</a>';
            }
            $items = array_merge($items, $extra);
            $actions = new HtmlString(
                '<div class="relative inline-block text-left">'.
                '<details>'.
                '<summary class="list-none cursor-pointer rounded border border-slate-300 px-2 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">Actions <span class="text-slate-400">▼</span></summary>'.
                '<div class="absolute right-0 z-30 mt-1 w-44 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-lg">'.
                implode('', $items).
                '</div>'.
                '</details>'.
                '</div>'
            );

            $tenantCell = '—';
            if ($party['tenant'] instanceof PmTenant) {
                $tenantCell = new HtmlString(
                    '<a href="'.route('property.tenants.show', $party['tenant']).'" class="font-medium text-slate-800 hover:text-indigo-700 hover:underline">'.e($party['tenant']->name).'</a>'
                );
            } elseif ($party['name'] !== '') {
                $tenantCell = $party['name'];
            }
            $notes = trim((string) ($m->notes ?? ''));
            $notesCell = '—';
            $noteHtml = '';
            if ($notes !== '') {
                $short = mb_strlen($notes) > 80 ? mb_substr($notes, 0, 77).'…' : $notes;
                $noteHtml = '<span title="'.e($notes).'">'.e($short).'</span>';
            }
            $checklist = (array) ($m->inspection_checklist ?? []);
            if ($checklist !== []) {
                $noteHtml .= '<div class="mt-1 text-[11px] text-slate-500">Inspection: '.e(implode(' · ', array_map(fn ($key, $value) => str_replace('_', ' ', $key).': '.$value, array_keys($checklist), array_values($checklist)))).'</div>';
                if ($m->movement_type === 'move_out') {
                    foreach ($checklist as $itemKey => $itemValue) {
                        if (! is_string($itemValue) || ! preg_match('/^\s*failed\s*:/i', $itemValue)) continue;
                        $label = trim((string) preg_replace('/^\s*failed\s*:/i', '', $itemValue));
                        $noteHtml .= '<form method="post" action="'.e(route('property.tenants.movements.failed_item_charge', $m, false)).'" class="mt-2 flex flex-wrap items-center gap-2">'.csrf_field().
                            '<input type="hidden" name="inspection_item" value="'.e((string) $itemKey).'">'.
                            '<span class="text-xs font-semibold text-rose-700">Failed: '.e($label).'</span>'.
                            '<select name="charge_method" class="rounded border border-slate-300 px-2 py-1 text-xs"><option value="deposit">Deposit draft</option><option value="invoice">Tenant invoice</option></select>'.
                            '<input type="number" name="amount" min="0.01" step="0.01" required placeholder="KES" class="w-24 rounded border border-slate-300 px-2 py-1 text-xs">'.
                            '<button class="rounded bg-rose-700 px-2 py-1 text-xs font-semibold text-white">Create charge</button></form>';
                    }
                }
            }
            foreach ((array) ($m->inspection_photos ?? []) as $photoIndex => $_photoPath) {
                $photoUrl = route('property.tenants.movements.photos.show', ['movement' => $m->id, 'photo' => $photoIndex], false);
                $noteHtml .= '<a class="mr-2 mt-1 inline-block text-xs font-semibold text-indigo-700 underline" href="'.e($photoUrl).'" target="_blank" rel="noopener">Inspection photo '.($photoIndex + 1).'</a>';
            }
            if ($noteHtml !== '') {
                $notesCell = new HtmlString($noteHtml);
            }

            return [
                $tenantCell,
                $party['account'] !== '' ? $party['account'] : '—',
                $party['tenant'] instanceof PmTenant ? PhoneLink::html($party['tenant']->phone) : ($party['phone'] !== '' ? $party['phone'] : '—'),
                $propertyName,
                $unitLabel,
                ucfirst(str_replace('_', ' ', (string) $m->movement_type)),
                ucfirst(str_replace('_', ' ', (string) $m->status)),
                $m->scheduled_on?->format('Y-m-d') ?? '—',
                $m->completed_on?->format('Y-m-d') ?? '—',
                $notesCell,
                $actions,
            ];
        })->all();

        $trend = $this->movementTrend($movements);
        $typeSummary = [
            'move_in' => (int) $movements->where('movement_type', 'move_in')->count(),
            'move_out' => (int) $movements->where('movement_type', 'move_out')->count(),
            'done' => (int) $movements->where('status', 'done')->count(),
            'pending' => (int) $movements->whereIn('status', ['planned', 'in_progress'])->count(),
        ];
        $upcoming7 = (int) $movements
            ->filter(fn (PmUnitMovement $m) => $m->scheduled_on && $m->scheduled_on->betweenIncluded(now()->startOfDay(), now()->addDays(7)->endOfDay()))
            ->count();

        return property_view('property.agent.tenants.movements', [
            'stats' => $stats,
            'columns' => ['Tenant', 'Ac/No', 'Phone', 'Property', 'Unit', 'Type', 'Status', 'Scheduled', 'Completed', 'Notes', 'Actions'],
            'tableRows' => $rows,
            'units' => PropertyUnit::query()->with('property')->orderBy('property_id')->get(),
            'tenantMoveInEnabled' => $tenantMoveInEnabled,
            'filters' => $filters,
            'movementsPage' => $movementsPage,
            'typeSummary' => $typeSummary,
            'upcoming7' => $upcoming7,
            'trend' => $trend,
            'propertyOptions' => Property::query()
                ->whereIn('id', PropertyUnit::query()->select('property_id')->distinct())
                ->orderBy('name')
                ->get(['id', 'name']),
        ]);
    }

    public function movementsExport(Request $request)
    {
        $filters = $request->only(['q', 'movement_type', 'status', 'unit_id', 'property_id', 'from', 'to', 'sort', 'dir']);
        $rows = $this->movementsQuery($filters)->get();
        $this->hydrateMovementTenants($rows);
        $format = TabularExport::requestedFormat($request->query('export'), $request->query('format'));

        return TabularExport::stream(
            'tenant_movements_'.now()->format('Ymd_His'),
            ['ID', 'Tenant', 'Ac/No', 'Phone', 'Property', 'Unit', 'Type', 'Status', 'Scheduled On', 'Completed On', 'Notes'],
            function () use ($rows) {
                foreach ($rows as $m) {
                    $party = $this->movementParty($m);
                    yield [
                        $m->id,
                        $party['name'],
                        $party['account'],
                        $party['phone'],
                        (string) ($m->unit?->property?->name ?? ''),
                        (string) ($m->unit?->label ?? ''),
                        $m->movement_type,
                        $m->status,
                        optional($m->scheduled_on)->format('Y-m-d'),
                        optional($m->completed_on)->format('Y-m-d'),
                        $m->notes,
                    ];
                }
            },
            $format,
        );
    }

    public function storeMovement(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'property_unit_id' => ['required', 'exists:property_units,id'],
            'movement_type' => ['required', 'in:move_in,move_out'],
            'status' => ['required', 'in:planned,in_progress,done,cancelled'],
            'scheduled_on' => ['nullable', 'date'],
            'completed_on' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'inspection_checklist' => ['nullable', 'array'],
            'inspection_checklist.*' => ['nullable', 'string', 'max:1000'],
            'inspection_photos' => ['nullable', 'array', 'max:8'],
            'inspection_photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);

        if (
            $data['movement_type'] === 'move_in'
            && PropertyPortalSetting::getWorkspaceValue('form_tenant_move_in_enabled', '1') !== '1'
        ) {
            return back()->with('error', __('Move-in form is disabled in System setup.'));
        }

        $photos = [];
        foreach ($request->file('inspection_photos', []) as $photo) {
            $photos[] = $photo->store('unit-inspections', 'local');
        }

        PmUnitMovement::query()->create([
            ...$data,
            'inspection_checklist' => array_filter((array) ($data['inspection_checklist'] ?? []), fn ($value) => filled($value)),
            'inspection_photos' => $photos,
            'user_id' => $request->user()->id,
        ]);

        return back()->with('success', __('Movement event saved.'));
    }

    public function inspectionPhoto(PmUnitMovement $movement, int $photo)
    {
        $path = $movement->inspection_photos[$photo] ?? null;
        abort_unless(is_string($path) && str_starts_with($path, 'unit-inspections/'), 404);
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path);
    }

    public function storeFailedInspectionCharge(Request $request, PmUnitMovement $movement): RedirectResponse
    {
        abort_unless($movement->movement_type === 'move_out', 422, 'Only move-out inspection failures can be charged from here.');
        abort_unless($movement->status === 'done', 422, 'Complete the move-out inspection before drafting a deduction.');
        $data = $request->validate([
            'inspection_item' => ['required', 'string', 'max:191'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'charge_method' => ['required', 'in:deposit,invoice'],
            'pm_lease_id' => ['nullable', 'integer', 'exists:pm_leases,id'],
        ]);
        $checklist = (array) ($movement->inspection_checklist ?? []);
        $description = $checklist[$data['inspection_item']] ?? null;
        abort_unless(is_string($description) && preg_match('/^\s*failed\s*:/i', $description), 422, 'Mark the checklist item as Failed: before drafting a deduction.');

        $leaseQuery = PmLease::query()->whereHas('units', fn ($query) => $query->where('property_units.id', $movement->property_unit_id));
        if (! empty($data['pm_lease_id'])) $leaseQuery->whereKey((int) $data['pm_lease_id']);
        $lease = $leaseQuery->orderByDesc('id')->with('depositLines')->firstOrFail();
        abort_if($lease->status === PmLease::STATUS_TERMINATED, 422, 'A move-out inspection deduction cannot be added after the lease is finalized.');
        if ($data['charge_method'] === 'invoice') {
            DB::transaction(function () use ($movement, $lease, $data, $description, $request): void {
                if (\App\Models\PmInvoice::query()->where('source_movement_id', $movement->id)->where('inspection_item', $data['inspection_item'])->exists()) {
                    abort(422, 'A tenant charge already exists for this inspection item.');
                }
                $unit = $movement->unit()->with('property')->firstOrFail();
                $tenant = $lease->pmTenant;
                $photos = (array) ($movement->inspection_photos ?? []);
                abort_unless($tenant, 422, 'The lease has no tenant linked for billing.');
                $amount = round((float) $data['amount'], 2);
                $chargeDescription = trim(preg_replace('/^\s*failed\s*:/i', '', $description) ?? $description);
                $invoice = \App\Models\PmInvoice::query()->create([
                    'pm_lease_id' => $lease->id, 'property_unit_id' => $unit->id, 'pm_tenant_id' => $tenant->id,
                    'agent_user_id' => (int) ($unit->property?->agent_user_id ?? $request->user()->id),
                    'created_by_user_id' => $request->user()->id, 'invoice_no' => \App\Models\PmInvoice::nextInvoiceNumber(),
                    'issue_date' => now()->toDateString(), 'due_date' => now()->addDays(14)->toDateString(),
                    'amount' => $amount, 'subtotal_amount' => $amount, 'total_amount' => $amount, 'amount_paid' => 0,
                    'status' => \App\Models\PmInvoice::STATUS_SENT, 'sent_at' => now(), 'sent_by_user_id' => $request->user()->id,
                    'invoice_type' => \App\Models\PmInvoice::TYPE_SERVICE, 'description' => 'Move-out inspection damage: '.$chargeDescription,
                    'notes' => 'Source inspection '.$movement->id.' · item '.(string) $data['inspection_item'],
                    'source_movement_id' => $movement->id, 'inspection_item' => (string) $data['inspection_item'],
                    'evidence_path' => $photos[0] ?? null,
                ]);
                $invoice->items()->create([
                    'line_no' => 1, 'description' => 'Move-out inspection damage: '.$chargeDescription,
                    'quantity' => 1, 'unit_price' => $amount, 'line_subtotal' => $amount, 'discount_pct' => 0,
                    'discount_amount' => 0, 'tax_pct' => 0, 'tax_amount' => 0, 'line_total' => $amount,
                    'amount' => $amount, 'type' => \App\Models\PmInvoice::TYPE_SERVICE,
                    'source_type' => 'pm_unit_movement', 'source_id' => (int) $movement->id,
                ]);
                \App\Services\Property\PropertyAccountingPostingService::postInvoiceIssued($invoice, $request->user());
                \App\Models\PmInvoiceEvent::record((int) $invoice->id, \App\Models\PmInvoiceEvent::EVENT_ISSUED, $request->user()->id, 'Move-out inspection damage charge issued', [
                    'source' => 'pm_unit_movement', 'source_id' => (int) $movement->id, 'inspection_item' => (string) $data['inspection_item'], 'amount' => $amount,
                ]);
            });

            return back()->with('success', 'A tenant damage invoice was created and linked to the failed inspection item.');
        }
        DB::transaction(function () use ($movement, $lease, $data, $description, $request): void {
            if (PmLeaseDepositDeduction::query()->where('source_movement_id', $movement->id)->where('inspection_item', $data['inspection_item'])->exists()) {
                abort(422, 'A deduction draft already exists for this inspection item.');
            }
            $line = LeaseDepositLine::query()->where('pm_lease_id', $lease->id)->where('is_refundable', true)
                ->where('paid_amount', '>', 0)->orderByDesc('id')->lockForUpdate()->get()
                ->first(function (LeaseDepositLine $candidate): bool {
                    $reserved = (float) PmLeaseDepositDeduction::query()->where('lease_deposit_line_id', $candidate->id)->whereIn('status', ['draft', 'approved'])->sum('amount');
                    return (float) $candidate->paid_amount - $reserved >= 0.01;
                });
            abort_unless($line, 422, 'No refundable paid deposit balance is available for this lease.');
            $reserved = (float) PmLeaseDepositDeduction::query()->where('lease_deposit_line_id', $line->id)->whereIn('status', ['draft', 'approved'])->sum('amount');
            abort_if((float) $data['amount'] > (float) $line->paid_amount - $reserved + 0.009, 422, 'The deduction exceeds the available deposit balance.');
            $photos = (array) ($movement->inspection_photos ?? []);
            PmLeaseDepositDeduction::query()->create([
                'lease_deposit_line_id' => $line->id, 'pm_lease_id' => $lease->id,
                'source_movement_id' => $movement->id, 'inspection_item' => (string) $data['inspection_item'],
                'evidence_path' => $photos[0] ?? null, 'amount' => round((float) $data['amount'], 2),
                'category' => 'damage', 'description' => trim(preg_replace('/^\s*failed\s*:/i', '', $description) ?? $description),
                'incurred_on' => $movement->completed_on ?? now()->toDateString(), 'status' => 'draft',
                'created_by' => $request->user()?->id,
            ]);
        });

        return back()->with('success', 'A deposit deduction draft was created and linked to the failed inspection item.');
    }

    public function notices(Request $request): View
    {
        $noticeTemplate = PropertyPortalSetting::getWorkspaceValue('template_notice_text', '');
        $workflowAutoReminders = PropertyPortalSetting::isRentReminderAutomationEnabled();
        $reminderLeadDays = max(0, (int) PropertyPortalSetting::getValue('workflow_reminder_lead_days', '3'));
        $filters = $request->only(['q', 'notice_type', 'status', 'tenant_id', 'unit_id', 'from', 'to', 'sort', 'dir', 'event_type', 'risk']);
        $notices = $this->noticesQuery($filters)->limit(400)->get();

        $stats = [
            ['label' => 'Notices', 'value' => (string) $notices->count(), 'hint' => ''],
            ['label' => 'Draft', 'value' => (string) $notices->where('status', 'draft')->count(), 'hint' => ''],
            ['label' => 'Sent', 'value' => (string) $notices->where('status', 'sent')->count(), 'hint' => ''],
        ];

        $user = $request->user();
        $rows = $notices->map(function (PmTenantNotice $n) use ($user) {
            $selectCell = in_array($n->status, ['closed'], true)
                ? ''
                : new HtmlString(
                    '<label class="inline-flex items-center" data-row-ignore-click>'.
                    '<input type="checkbox" name="notice_ids[]" value="'.(int) $n->id.'" form="property-notices-bulk-form" class="property-bulk-row-checkbox h-4 w-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">'.
                    '<span class="sr-only">Select notice</span></label>'
                );

            $actions = '—';
            if (! in_array($n->status, ['closed'], true)) {
                $actionForms = [];
                if ($n->status === 'draft') {
                    $actionForms[] = '<form method="POST" action="'.route('property.tenants.notices.status', $n).'">'.csrf_field().
                        '<input type="hidden" name="status" value="pending_approval" />'.
                        '<button type="submit" class="block w-full px-3 py-2 text-left text-xs text-slate-700 hover:bg-slate-50">Submit for approval</button>'.
                        '</form>';
                }
                if (in_array($n->status, ['draft', 'pending_approval'], true) && $user->hasPmPermission('communications.approve_notice')) {
                    $actionForms[] = '<form method="POST" action="'.route('property.tenants.notices.status', $n).'">'.csrf_field().
                        '<input type="hidden" name="status" value="approved" />'.
                        '<button type="submit" class="block w-full px-3 py-2 text-left text-xs text-indigo-700 hover:bg-indigo-50">Approve</button>'.
                        '</form>';
                }
                if (in_array($n->status, ['approved', 'escalated', 'disputed'], true) && $user->hasPmPermission('communications.send_legal_notice')) {
                    $actionForms[] = '<form method="POST" action="'.route('property.tenants.notices.status', $n).'">'.csrf_field().
                        '<input type="hidden" name="status" value="sent" />'.
                        '<button type="submit" class="block w-full px-3 py-2 text-left text-xs text-amber-700 hover:bg-amber-50">Mark sent</button>'.
                        '</form>';
                }
                if (in_array($n->status, ['sent', 'approved'], true) && $user->hasPmPermission('communications.send_legal_notice')) {
                    $actionForms[] = '<form method="POST" action="'.route('property.tenants.notices.status', $n).'">'.csrf_field().
                        '<input type="hidden" name="status" value="delivered" />'.
                        '<button type="submit" class="block w-full px-3 py-2 text-left text-xs text-emerald-700 hover:bg-emerald-50">Mark delivered</button>'.
                        '</form>';
                }
                if (in_array($n->status, ['sent', 'delivered'], true)) {
                    $actionForms[] = '<form method="POST" action="'.route('property.tenants.notices.status', $n).'">'.csrf_field().
                        '<input type="hidden" name="status" value="acknowledged" />'.
                        '<button type="submit" class="block w-full px-3 py-2 text-left text-xs text-emerald-700 hover:bg-emerald-50">Acknowledge</button>'.
                        '</form>';
                }
                if (in_array($n->status, ['sent', 'delivered', 'disputed', 'expired', 'acknowledged'], true)) {
                    $actionForms[] = '<form method="POST" action="'.route('property.tenants.notices.status', $n).'">'.csrf_field().
                        '<input type="hidden" name="status" value="escalated" />'.
                        '<button type="submit" class="block w-full px-3 py-2 text-left text-xs text-rose-700 hover:bg-rose-50">Escalate</button>'.
                        '</form>';
                }
                $actionForms[] = '<form method="POST" action="'.route('property.tenants.notices.status', $n).'">'.csrf_field().
                    '<input type="hidden" name="status" value="closed" />'.
                    '<button type="submit" class="block w-full px-3 py-2 text-left text-xs text-indigo-700 hover:bg-indigo-50">Close</button>'.
                    '</form>';

                $actions = new HtmlString(
                    '<div class="relative inline-block text-left">'.
                    '<details>'.
                    '<summary class="list-none cursor-pointer rounded border border-slate-300 px-2 py-1 text-xs font-medium text-slate-700 hover:bg-slate-50">Actions <span class="text-slate-400">▼</span></summary>'.
                    '<div class="absolute right-0 z-30 mt-1 w-44 overflow-hidden rounded-lg border border-slate-200 bg-white shadow-lg">'.
                    implode('', $actionForms).
                    '</div>'.
                    '</details>'.
                    '</div>'
                );
            }

            return [
                $selectCell,
                $n->tenant?->name ?? '—',
                $n->unit ? $n->unit->property->name.'/'.$n->unit->label : '—',
                str_replace('_', ' ', $n->notice_type),
                ucfirst($n->status),
                $n->due_on?->format('Y-m-d') ?? '—',
                $n->createdBy?->name ?? '—',
                $actions,
            ];
        })->all();

        $tenants = PmTenant::query()->orderBy('name')->get();
        $units = PropertyUnit::query()->with('property')->orderBy('property_id')->get();

        // Auto-pick the most recent invoiced unit per tenant when creating a notice.
        $tenantUnitMapQuery = DB::table('pm_invoices as i')
            ->join('pm_tenants as t', 't.id', '=', 'i.pm_tenant_id')
            ->whereNotNull('i.property_unit_id')
            ->tap(fn ($q) => PmInvoice::applyLiveBalanceConstraints($q, 'i'))
            ->selectRaw('i.pm_tenant_id as tenant_id, i.property_unit_id as unit_id, MAX(COALESCE(i.issue_date, i.due_date, DATE(i.created_at))) as latest_date')
            ->groupBy('i.pm_tenant_id', 'i.property_unit_id')
            ->orderByDesc('latest_date');
        if (\App\Models\Concerns\AgentWorkspaceScope::shouldApply()) {
            $tenantUnitMapQuery->whereIn('t.agent_user_id', \App\Models\Concerns\AgentWorkspaceScope::workspaceOwnerIds());
        }
        $tenantUnitMap = $tenantUnitMapQuery
            ->get()
            ->groupBy('tenant_id')
            ->map(static function (Collection $rows): ?int {
                $first = $rows->first();
                if (! $first) {
                    return null;
                }

                $unitId = (int) ($first->unit_id ?? 0);

                return $unitId > 0 ? $unitId : null;
            })
            ->filter(static fn (?int $unitId): bool => $unitId !== null)
            ->toArray();

        return property_view('property.agent.tenants.notices', [
            'stats' => $stats,
            'columns' => ['', 'Tenant', 'Unit', 'Type', 'Status', 'Due', 'By', 'Actions'],
            'tableRows' => $rows,
            'tenants' => $tenants,
            'units' => $units,
            'tenantUnitMap' => $tenantUnitMap,
            'noticeTemplate' => $noticeTemplate,
            'workflowAutoReminders' => $workflowAutoReminders,
            'reminderLeadDays' => $reminderLeadDays,
            'filters' => $filters,
            'notices' => $notices,
            'legalStatuses' => $this->legalNoticeStatuses(),
        ]);
    }

    public function noticesExport(Request $request)
    {
        $filters = $request->only(['q', 'notice_type', 'status', 'tenant_id', 'unit_id', 'from', 'to', 'sort', 'dir', 'event_type', 'risk']);
        $rows = $this->noticesQuery($filters)->get();
        $format = TabularExport::requestedFormat($request->query('export'), $request->query('format'));

        return TabularExport::stream(
            'tenant_notices_'.now()->format('Ymd_His'),
            ['ID', 'Tenant', 'Unit', 'Notice Type', 'Status', 'Due On', 'Created By', 'Last Event', 'Last Event By', 'Last Event At', 'Notes'],
            function () use ($rows) {
                foreach ($rows as $n) {
                    $lastEvent = $n->events->first();
                    yield [
                        $n->id,
                        $n->tenant?->name,
                        $n->unit ? ($n->unit->property->name.'/'.$n->unit->label) : null,
                        $n->notice_type,
                        $n->status,
                        optional($n->due_on)->format('Y-m-d'),
                        $n->createdBy?->name,
                        $lastEvent
                            ? trim(
                                ucfirst(str_replace('_', ' ', (string) $lastEvent->event_type))
                                .' '
                                .($lastEvent->from_status ? '['.$lastEvent->from_status.' -> '.($lastEvent->to_status ?? '—').']' : '')
                            )
                            : null,
                        $lastEvent?->actor?->name,
                        optional($lastEvent?->created_at)->format('Y-m-d H:i:s'),
                        $n->notes,
                    ];
                }
            },
            $format,
        );
    }

    public function storeNotice(Request $request): RedirectResponse
    {
        $workflowAutoReminders = PropertyPortalSetting::isRentReminderAutomationEnabled();
        $reminderLeadDays = max(0, (int) PropertyPortalSetting::getValue('workflow_reminder_lead_days', '3'));
        $allowedStatuses = $this->legalNoticeStatuses();
        $data = $request->validate([
            'pm_tenant_id' => ['required', 'exists:pm_tenants,id'],
            'property_unit_id' => ['nullable', 'exists:property_units,id'],
            'notice_type' => ['required', 'string', 'max:64'],
            'status' => ['required', 'in:'.implode(',', $allowedStatuses)],
            'due_on' => ['nullable', 'date'],
            'notice_period_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'effective_date' => ['nullable', 'date'],
            'expiry_date' => ['nullable', 'date', 'after_or_equal:effective_date'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $data['notice_type'] = TenantNoticeTypes::normalize((string) ($data['notice_type'] ?? ''));
        if ($data['notice_type'] === '') {
            return back()->withErrors(['notice_type' => 'Enter a notice type.'])->withInput();
        }

        if ($this->isLegalNoticeType((string) ($data['notice_type'] ?? ''))) {
            if (
                in_array((string) ($data['status'] ?? ''), ['approved', 'sent', 'delivered', 'acknowledged', 'escalated'], true)
                && ! $request->user()->hasPmPermission('communications.send_legal_notice')
            ) {
                return back()->withErrors(['status' => 'You do not have permission to send legal notices.']);
            }
            if ((string) ($data['status'] ?? '') === 'approved' && ! $request->user()->hasPmPermission('communications.approve_notice')) {
                return back()->withErrors(['status' => 'You do not have permission to approve legal notices.']);
            }
        }

        $notice = PmTenantNotice::query()->create([
            ...$data,
            'due_on' => ($data['due_on'] ?? null) ?: ($workflowAutoReminders ? now()->addDays($reminderLeadDays)->toDateString() : null),
            'effective_date' => $data['effective_date'] ?? now()->toDateString(),
            'expiry_date' => $data['expiry_date'] ?? null,
            'notes' => ($data['notes'] ?? '') !== ''
                ? $data['notes']
                : PropertyPortalSetting::getWorkspaceValue('template_notice_text', ''),
            'created_by_user_id' => $request->user()->id,
        ]);
        $this->logNoticeEvent(
            $notice,
            'created',
            null,
            (string) $notice->status,
            (int) $request->user()->id,
            'Notice created.',
            [
                'notice_type' => $notice->notice_type,
                'due_on' => optional($notice->due_on)->format('Y-m-d'),
                'effective_date' => optional($notice->effective_date)->format('Y-m-d'),
                'expiry_date' => optional($notice->expiry_date)->format('Y-m-d'),
            ]
        );
        $this->dispatchNoticeIfRequired($notice, $request);

        $hubRedirect = \App\Support\Property\TenantHubRedirect::toShow(
            $request,
            (int) $notice->pm_tenant_id,
            'notices',
            __('Notice saved.')
        );
        if ($hubRedirect) {
            return $hubRedirect;
        }

        return back()->with('success', __('Notice saved.'));
    }

    public function updateMovementStatus(Request $request, PmUnitMovement $movement): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:planned,in_progress,done,cancelled'],
        ]);

        $status = $data['status'];
        $movement->update([
            'status' => $status,
            'completed_on' => $status === 'done' ? now()->toDateString() : null,
        ]);

        return back()->with('success', __('Movement status updated.'));
    }

    public function noticesBulk(Request $request): RedirectResponse
    {
        $allowedStatuses = $this->legalNoticeStatuses();
        $data = $request->validate([
            'action' => ['required', 'in:'.implode(',', $allowedStatuses)],
            'notice_ids' => ['required', 'array', 'min:1'],
            'notice_ids.*' => ['integer', 'exists:pm_tenant_notices,id'],
        ]);

        $to = (string) $data['action'];
        $notices = PmTenantNotice::query()->whereIn('id', $data['notice_ids'])->get();
        $applied = 0;
        $skipped = 0;
        $errors = [];

        foreach ($notices as $notice) {
            $error = $this->transitionNoticeTo($request, $notice, $to);
            if ($error !== null) {
                $skipped++;
                $errors[] = 'Notice #'.$notice->id.': '.$error;

                continue;
            }
            $applied++;
        }

        $summary = "Updated {$applied} notice(s)";
        if ($skipped > 0) {
            $summary .= ", skipped {$skipped}";
        }
        $summary .= '.';

        if ($errors !== []) {
            return back()
                ->with($applied > 0 ? 'success' : 'warning', $summary)
                ->with('bulk_notice_errors', array_slice($errors, 0, 8));
        }

        return back()->with('success', $summary);
    }

    public function updateNoticeStatus(Request $request, PmTenantNotice $notice): RedirectResponse
    {
        $allowedStatuses = $this->legalNoticeStatuses();
        $data = $request->validate([
            'status' => ['required', 'in:'.implode(',', $allowedStatuses)],
            'proof_attachment' => ['nullable', 'file', 'max:10240'],
        ]);
        $from = (string) ($notice->status ?? 'draft');
        $to = (string) $data['status'];

        if ($from !== $to) {
            $error = $this->transitionNoticeTo($request, $notice, $to);
            if ($error !== null) {
                return back()->withErrors(['status' => $error]);
            }
            $notice->refresh();
        }

        $uploaded = $request->file('proof_attachment');
        if ($uploaded) {
            $proofPath = $uploaded->store('property/notices/proof', 'public');
            $notice->update(['proof_attachment' => $proofPath]);
            $this->logNoticeEvent(
                $notice,
                'status_changed',
                $from,
                $to,
                (int) $request->user()->id,
                'Proof attachment updated.',
                [
                    'proof_attachment' => $proofPath,
                    'message_id' => $notice->message_id,
                    'delivery_proof_id' => $notice->delivery_proof_id,
                ]
            );
        }

        return back()->with('success', __('Notice status updated.'));
    }

    private function transitionNoticeTo(Request $request, PmTenantNotice $notice, string $to): ?string
    {
        $from = (string) ($notice->status ?? 'draft');
        if ($from === $to) {
            return null;
        }

        $transitions = $this->legalNoticeTransitions();
        if (! in_array($to, $transitions[$from] ?? [], true)) {
            $this->logNoticeEvent(
                $notice,
                'transition_denied',
                $from,
                $to,
                (int) $request->user()->id,
                'Denied invalid status transition.',
                ['reason' => 'invalid_transition']
            );

            return 'Invalid transition from '.$from.' to '.$to.'.';
        }

        if ($this->isLegalNoticeType((string) $notice->notice_type)) {
            if ($to === 'approved' && ! $request->user()->hasPmPermission('communications.approve_notice')) {
                $this->logNoticeEvent(
                    $notice,
                    'permission_denied',
                    $from,
                    $to,
                    (int) $request->user()->id,
                    'Denied status change due to missing communications.approve_notice permission.',
                    ['required_permission' => 'communications.approve_notice']
                );

                return 'Missing permission to approve legal notices.';
            }
            if (in_array($to, ['sent', 'delivered', 'acknowledged', 'escalated'], true) && ! $request->user()->hasPmPermission('communications.send_legal_notice')) {
                $this->logNoticeEvent(
                    $notice,
                    'permission_denied',
                    $from,
                    $to,
                    (int) $request->user()->id,
                    'Denied status change due to missing communications.send_legal_notice permission.',
                    ['required_permission' => 'communications.send_legal_notice']
                );

                return 'Missing permission to send legal notices.';
            }
        }

        $notice->update([
            'status' => $to,
            'served_by_user_id' => in_array($to, ['sent', 'delivered', 'acknowledged'], true) ? $request->user()->id : $notice->served_by_user_id,
            'served_at' => in_array($to, ['sent', 'delivered', 'acknowledged'], true) ? now() : $notice->served_at,
        ]);
        $this->logNoticeEvent(
            $notice,
            'status_changed',
            $from,
            $to,
            (int) $request->user()->id,
            'Notice status changed from '.$from.' to '.$to.'.',
            [
                'proof_attachment' => $notice->proof_attachment,
                'message_id' => $notice->message_id,
                'delivery_proof_id' => $notice->delivery_proof_id,
            ]
        );
        $this->dispatchNoticeIfRequired($notice, $request);

        return null;
    }

    private function dispatchNoticeIfRequired(PmTenantNotice $notice, Request $request): void
    {
        if ($notice->status !== 'sent' || $notice->message_id) {
            return;
        }

        $tenant = $notice->tenant;
        if (! $tenant) {
            return;
        }

        $subject = '[NOTICE] '.strtoupper((string) $notice->notice_type).' #'.$notice->id;
        $body = trim((string) ($notice->notes ?? ''));
        if ($body === '') {
            $body = 'A tenant notice has been issued. Please check your portal or contact management.';
        }

        $channel = null;
        $recipients = [];
        if (! empty($tenant->email)) {
            $channel = 'email';
            $recipients = [(string) $tenant->email];
        } elseif (! empty($tenant->phone)) {
            $normalized = app(\App\Services\BulkSmsService::class)->normalizeRecipientList((string) $tenant->phone);
            if ($normalized !== []) {
                $channel = 'sms';
                $recipients = $normalized;
            }
        }
        if ($channel === null || $recipients === []) {
            return;
        }

        $message = app(PropertyCommunicationService::class)->sendNow([
            'created_by_user_id' => (int) $request->user()->id,
            'channel' => $channel,
            'category' => 'legal_notice',
            'purpose' => 'tenant_notice',
            'subject' => $subject,
            'body' => $body,
            'priority' => 'high',
            'severity' => 'warning',
            'recipient_type' => 'tenant',
            'recipient_id' => (int) $tenant->id,
            'idempotency_key' => 'tenant_notice:'.$notice->id,
        ], $recipients);

        $notice->update([
            'message_id' => $message->id,
            'served_by_user_id' => $request->user()->id,
            'served_at' => now(),
        ]);
        $this->logNoticeEvent(
            $notice->fresh(),
            'dispatched',
            null,
            (string) $notice->status,
            (int) $request->user()->id,
            'Notice dispatched via '.$channel.'.',
            [
                'channel' => $channel,
                'recipient' => $recipients[0] ?? null,
                'message_id' => $message->id,
            ]
        );
    }

    private function logNoticeEvent(
        PmTenantNotice $notice,
        string $eventType,
        ?string $fromStatus,
        ?string $toStatus,
        ?int $actorUserId,
        ?string $notes = null,
        array $meta = []
    ): void {
        PmTenantNoticeEvent::query()->create([
            'notice_id' => (int) $notice->id,
            'event_type' => $eventType,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'actor_user_id' => $actorUserId,
            'notes' => $notes,
            'meta' => $meta === [] ? null : $meta,
        ]);
    }

    /**
     * @param  Collection<int, PmUnitMovement>  $movements
     */
    private function hydrateMovementTenants(Collection $movements): void
    {
        if ($movements->isEmpty()) {
            return;
        }

        $leaseIds = [];
        foreach ($movements as $movement) {
            if (preg_match('/Lease #(\d+)/', (string) $movement->notes, $match) === 1) {
                $leaseIds[(int) $match[1]] = true;
            }
        }

        $leasesById = $leaseIds === []
            ? collect()
            : PmLease::query()->with('pmTenant')->whereIn('id', array_keys($leaseIds))->get()->keyBy('id');

        $unresolvedUnitIds = $movements
            ->filter(function (PmUnitMovement $movement) use ($leasesById): bool {
                if (preg_match('/Lease #(\d+)/', (string) $movement->notes, $match) !== 1) {
                    return true;
                }

                return $leasesById->get((int) $match[1])?->pmTenant === null;
            })
            ->pluck('property_unit_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $leasesByUnit = collect();
        if ($unresolvedUnitIds->isNotEmpty()) {
            $leasesByUnit = PmLease::query()
                ->with(['pmTenant', 'units:id'])
                ->whereHas('units', fn (Builder $query) => $query->whereIn('property_units.id', $unresolvedUnitIds->all()))
                ->get()
                ->flatMap(function (PmLease $lease) {
                    return $lease->units->map(fn ($unit) => [
                        'unit_id' => (int) $unit->id,
                        'lease' => $lease,
                    ]);
                })
                ->groupBy('unit_id');
        }

        foreach ($movements as $movement) {
            $tenant = null;
            if (preg_match('/Lease #(\d+)/', (string) $movement->notes, $match) === 1) {
                $tenant = $leasesById->get((int) $match[1])?->pmTenant;
            }
            if (! $tenant) {
                $tenant = $this->tenantFromUnitLeases(
                    $movement,
                    $leasesByUnit->get((int) $movement->property_unit_id, collect())
                );
            }
            $movement->setAttribute('resolved_tenant', $tenant);
        }
    }

    /**
     * @param  Collection<int, array{unit_id:int, lease:PmLease}|PmLease>  $rows
     */
    private function tenantFromUnitLeases(PmUnitMovement $movement, Collection $rows): ?PmTenant
    {
        $leases = $rows->map(function ($row) {
            if ($row instanceof PmLease) {
                return $row;
            }

            return $row['lease'] ?? null;
        })->filter();

        $date = ($movement->completed_on ?? $movement->scheduled_on)?->toDateString();
        if ($date !== null) {
            $matched = $leases->first(function (PmLease $lease) use ($movement, $date): bool {
                if ($movement->movement_type === 'move_out') {
                    return $lease->end_date?->toDateString() === $date;
                }

                return $lease->start_date?->toDateString() === $date;
            });
            if ($matched?->pmTenant) {
                return $matched->pmTenant;
            }
        }

        return null;
    }

    /**
     * @return array{tenant:?PmTenant, name:string, account:string, phone:string}
     */
    private function movementParty(PmUnitMovement $movement): array
    {
        $tenant = $movement->getAttribute('resolved_tenant');
        if (! $tenant instanceof PmTenant) {
            $tenant = null;
        }

        $name = trim((string) ($tenant?->name ?? ''));
        if ($name === '' && preg_match('/\(Tenant:\s*(.+?)\)\s*$/', (string) $movement->notes, $match) === 1) {
            $name = trim($match[1]);
            if ($name === '—') {
                $name = '';
            }
        }

        return [
            'tenant' => $tenant,
            'name' => $name,
            'account' => trim((string) ($tenant?->account_number ?? '')),
            'phone' => trim((string) ($tenant?->phone ?? '')),
        ];
    }

    private function movementsQuery(array $filters): Builder
    {
        $q = PmUnitMovement::query()->with(['unit.property', 'agent']);

        $search = trim((string) ($filters['q'] ?? ''));
        if ($search !== '') {
            $q->where(function (Builder $b) use ($search) {
                $b->where('notes', 'like', '%'.$search.'%')
                    ->orWhereHas('unit', function (Builder $u) use ($search) {
                        $u->where('label', 'like', '%'.$search.'%')
                            ->orWhereHas('property', fn (Builder $p) => $p->where('name', 'like', '%'.$search.'%'));
                    })
                    ->orWhereIn('property_unit_id', function ($sub) use ($search) {
                        $sub->select('lu.property_unit_id')
                            ->from('pm_lease_unit as lu')
                            ->join('pm_leases as l', 'l.id', '=', 'lu.pm_lease_id')
                            ->join('pm_tenants as t', 't.id', '=', 'l.pm_tenant_id')
                            ->where(function ($tenant) use ($search) {
                                $tenant->where('t.name', 'like', '%'.$search.'%')
                                    ->orWhere('t.account_number', 'like', '%'.$search.'%')
                                    ->orWhere('t.phone', 'like', '%'.$search.'%');
                            });
                    });
            });
        }

        foreach (['movement_type', 'status'] as $f) {
            $v = trim((string) ($filters[$f] ?? ''));
            if ($v !== '') {
                $q->where($f, $v);
            }
        }

        $unitId = (int) ($filters['unit_id'] ?? 0);
        if ($unitId > 0) {
            $q->where('property_unit_id', $unitId);
        }
        $propertyId = (int) ($filters['property_id'] ?? 0);
        if ($propertyId > 0) {
            $q->whereHas('unit', fn (Builder $u) => $u->where('property_id', $propertyId));
        }

        $from = trim((string) ($filters['from'] ?? ''));
        if ($from !== '') {
            $q->whereDate('scheduled_on', '>=', $from);
        }
        $to = trim((string) ($filters['to'] ?? ''));
        if ($to !== '') {
            $q->whereDate('scheduled_on', '<=', $to);
        }

        $sort = (string) ($filters['sort'] ?? 'created_at');
        $dir = strtolower((string) ($filters['dir'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';
        $allowedSort = ['id', 'created_at', 'scheduled_on', 'completed_on', 'status'];
        if (! in_array($sort, $allowedSort, true)) {
            $sort = 'created_at';
        }

        return $q->orderBy($sort, $dir)->orderByDesc('id');
    }

    private function movementTrend(Collection $movements): Collection
    {
        $start = Carbon::now()->startOfMonth()->subMonths(5);

        return collect(range(0, 5))->map(function ($i) use ($start, $movements) {
            $month = $start->copy()->addMonths($i);
            $monthRows = $movements->filter(function (PmUnitMovement $m) use ($month) {
                $d = $m->completed_on ?? $m->scheduled_on;

                return $d && $d->format('Y-m') === $month->format('Y-m');
            });

            $in = (int) $monthRows->where('movement_type', 'move_in')->count();
            $out = (int) $monthRows->where('movement_type', 'move_out')->count();

            return [
                'label' => $month->format('M Y'),
                'move_in' => $in,
                'move_out' => $out,
                'net' => $in - $out,
            ];
        });
    }

    private function noticesQuery(array $filters): Builder
    {
        $q = PmTenantNotice::query()->with([
            'tenant',
            'unit.property',
            'createdBy',
            'servedBy',
            'message',
            'deliveryProof',
            'events' => fn ($events) => $events->with('actor:id,name')->orderByDesc('id'),
        ]);

        $search = trim((string) ($filters['q'] ?? ''));
        if ($search !== '') {
            $q->where(function (Builder $b) use ($search) {
                $b->where('notice_type', 'like', '%'.$search.'%')
                    ->orWhere('notes', 'like', '%'.$search.'%')
                    ->orWhereHas('tenant', fn (Builder $t) => $t->where('name', 'like', '%'.$search.'%'))
                    ->orWhereHas('unit', fn (Builder $u) => $u->where('label', 'like', '%'.$search.'%'));
            });
        }

        foreach (['notice_type', 'status'] as $f) {
            $v = trim((string) ($filters[$f] ?? ''));
            if ($v !== '') {
                $q->where($f, $v);
            }
        }

        $eventType = trim((string) ($filters['event_type'] ?? ''));
        if ($eventType !== '') {
            $q->whereHas('events', fn (Builder $events) => $events->where('event_type', $eventType));
        }

        $risk = trim((string) ($filters['risk'] ?? ''));
        if ($risk === 'denied') {
            $q->whereHas('events', fn (Builder $events) => $events->whereIn('event_type', ['permission_denied', 'transition_denied']));
        } elseif ($risk === 'escalated') {
            $q->where(function (Builder $b) {
                $b->where('status', 'escalated')
                    ->orWhereHas('events', fn (Builder $events) => $events->where(function (Builder $ev) {
                        $ev->where('event_type', 'status_changed')->where('to_status', 'escalated');
                    }));
            });
        }

        $tenantId = (int) ($filters['tenant_id'] ?? 0);
        if ($tenantId > 0) {
            $q->where('pm_tenant_id', $tenantId);
        }
        $unitId = (int) ($filters['unit_id'] ?? 0);
        if ($unitId > 0) {
            $q->where('property_unit_id', $unitId);
        }

        $from = trim((string) ($filters['from'] ?? ''));
        if ($from !== '') {
            $q->whereDate('created_at', '>=', $from);
        }
        $to = trim((string) ($filters['to'] ?? ''));
        if ($to !== '') {
            $q->whereDate('created_at', '<=', $to);
        }

        $sort = (string) ($filters['sort'] ?? 'created_at');
        $dir = strtolower((string) ($filters['dir'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';
        $allowedSort = ['id', 'created_at', 'due_on', 'status', 'notice_type'];
        if (! in_array($sort, $allowedSort, true)) {
            $sort = 'created_at';
        }

        return $q->orderBy($sort, $dir)->orderByDesc('id');
    }
}
