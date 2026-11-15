<?php

namespace App\Http\Controllers\Property;

use App\Http\Controllers\Controller;
use App\Models\PmPortalAction;
use App\Models\PmMaintenanceJob;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class VendorQuoteResponseController extends Controller
{
    public function show(string $token): View
    {
        [$rfq, $invitation] = $this->resolve($token);
        abort_if(($rfq->context['deadline'] ?? null) && now()->toDateString() > $rfq->context['deadline'], 410, 'The quote deadline has passed.');
        $submitted = ($invitation['status'] ?? '') === 'submitted';

        return view('property.public.vendor_quote_response', compact('rfq', 'invitation', 'token', 'submitted'));
    }

    public function store(Request $request, string $token): RedirectResponse|View
    {
        [$rfq, $invitation, $index] = $this->resolve($token);
        abort_if(($rfq->context['deadline'] ?? null) && now()->toDateString() > $rfq->context['deadline'], 410, 'The quote deadline has passed.');
        abort_if(($invitation['status'] ?? '') === 'submitted', 409, 'A quote has already been submitted for this invitation.');
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'notes' => ['nullable', 'string', 'max:3000'],
            'lead_time_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'warranty' => ['nullable', 'string', 'max:500'],
        ]);

        $job = PmMaintenanceJob::query()->find((int) ($invitation['job_id'] ?? 0));
        abort_unless($job && (int) $job->pm_vendor_id === (int) ($invitation['vendor_id'] ?? 0), 409, 'The linked quote record is unavailable. Contact the property manager.');
        \Illuminate\Support\Facades\DB::transaction(function () use ($rfq, $invitation, $index, $data, $job): void {
            $lockedRfq = PmPortalAction::query()->lockForUpdate()->findOrFail($rfq->id);
            $context = $lockedRfq->context ?? [];
            $current = $context['invitations'][$index] ?? [];
            abort_if(($current['status'] ?? '') === 'submitted', 409, 'A quote has already been submitted for this invitation.');
            $context['invitations'][$index] = [
                ...$invitation,
                'status' => 'submitted',
                'quote_amount' => round((float) $data['amount'], 2),
                'response_notes' => trim((string) ($data['notes'] ?? '')),
                'lead_time_days' => $data['lead_time_days'] ?? null,
                'warranty' => trim((string) ($data['warranty'] ?? '')),
                'submitted_at' => now()->toIso8601String(),
            ];
            $lockedRfq->update(['context' => $context]);
            $lockedJob = PmMaintenanceJob::query()->lockForUpdate()->findOrFail($job->id);
            abort_unless((int) $lockedJob->pm_vendor_id === (int) ($invitation['vendor_id'] ?? 0), 409);
            $lockedJob->update([
                'quote_amount' => round((float) $data['amount'], 2),
                'status' => 'quoted',
                'notes' => trim((string) ($lockedJob->notes ?? ''))."\nVendor response: ".trim((string) ($data['notes'] ?? ''))."\nLead time: ".($data['lead_time_days'] ?? '—')." days\nWarranty: ".trim((string) ($data['warranty'] ?? '')),
            ]);
        });

        $context = $rfq->fresh()->context ?? [];

        return view('property.public.vendor_quote_response', [
            'rfq' => $rfq->fresh(), 'invitation' => $context['invitations'][$index], 'token' => $token, 'submitted' => true,
        ]);
    }

    /** @return array{PmPortalAction,array<string,mixed>,int} */
    private function resolve(string $token): array
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{40,80}$/', $token) === 1, 404);
        $hash = hash('sha256', $token);
        $rfq = PmPortalAction::query()->where('action_key', 'create_vendor_rfq')->get()
            ->first(fn (PmPortalAction $action) => collect($action->context['invitations'] ?? [])->contains(fn ($invitation) => hash_equals((string) ($invitation['token_hash'] ?? ''), $hash)));
        abort_unless($rfq, 404);
        foreach (($rfq->context['invitations'] ?? []) as $index => $invitation) {
            if (hash_equals((string) ($invitation['token_hash'] ?? ''), $hash)) {
                abort_if(($invitation['status'] ?? '') === 'delivery_failed', 410);
                return [$rfq, $invitation, (int) $index];
            }
        }
        abort(404);
    }
}
