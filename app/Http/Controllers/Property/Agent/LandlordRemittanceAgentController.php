<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Models\PmLandlordRemittanceRequest;
use App\Support\TabularExport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LandlordRemittanceAgentController extends Controller
{
    public function index(Request $request): View|StreamedResponse
    {
        $status = trim((string) $request->query('status', ''));
        $q = trim((string) $request->query('q', ''));
        $landlordId = (int) $request->integer('landlord_id');
        $query = PmLandlordRemittanceRequest::query()
            ->with(['user'])
            ->when($landlordId > 0, fn ($query) => $query->where('user_id', $landlordId))
            ->orderByDesc('id');

        if (in_array($status, ['pending', 'acknowledged', 'paid', 'cancelled'], true)) {
            $query->where('status', $status);
        }
        if ($q !== '') {
            $query->where(function ($w) use ($q): void {
                $w->where('destination_detail', 'like', '%'.$q.'%')
                    ->orWhere('paid_reference', 'like', '%'.$q.'%')
                    ->orWhere('reference_note', 'like', '%'.$q.'%')
                    ->orWhereHas('user', fn ($user) => $user->where('name', 'like', '%'.$q.'%'));
            });
        }

        $export = strtolower(trim((string) $request->query('export', '')));
        if (in_array($export, TabularExport::TABLE_FORMATS, true)) {
            $rows = (clone $query)->limit(5000)->get();

            return TabularExport::stream(
                'landlord-remittances-'.now()->format('Ymd_His'),
                ['ID', 'Landlord', 'Amount', 'Destination', 'Detail', 'Status', 'Paid reference', 'Requested'],
                function () use ($rows) {
                    foreach ($rows as $row) {
                        yield [
                            (string) $row->id,
                            (string) ($row->user?->name ?? ''),
                            number_format((float) $row->amount, 2, '.', ''),
                            (string) $row->destination,
                            (string) ($row->destination_detail ?? ''),
                            $row->statusLabel(),
                            (string) ($row->paid_reference ?? ''),
                            $row->created_at?->format('Y-m-d') ?? '',
                        ];
                    }
                },
                $export,
                [
                    'title' => 'Landlord remittance instructions',
                    'subtitle' => $rows->count().' instruction'.($rows->count() === 1 ? '' : 's'),
                ],
            );
        }

        return property_view('property.agent.accounting.landlord_remittances', [
            'rows' => $query->paginate(\App\Support\ListPageSize::resolve(request()->input('per_page'), 100))->withQueryString(),
            'filters' => ['status' => $status, 'q' => $q, 'landlord_id' => $landlordId],
        ]);
    }

    public function acknowledge(Request $request, PmLandlordRemittanceRequest $remittance): RedirectResponse
    {
        $data = $request->validate(['notes' => ['nullable', 'string', 'max:500']]);
        app(LandlordPortalRemittanceService::class)->acknowledge($remittance, $request->user(), $data['notes'] ?? null);

        return back()->with('success', 'Remittance instruction acknowledged.');
    }

    public function markPaid(Request $request, PmLandlordRemittanceRequest $remittance): RedirectResponse
    {
        $data = $request->validate([
            'paid_reference' => ['required_without:payment_proof', 'nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
            'payment_proof' => ['required_without:paid_reference', 'nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
        ]);

        $proofPath = $request->file('payment_proof')?->store('landlord-remittances/'.$remittance->id, 'local');
        $proofName = $request->file('payment_proof')?->getClientOriginalName();
        $proofName = $proofName !== null ? basename(str_replace('\\', '/', $proofName)) : null;
        try {
            app(LandlordPortalRemittanceService::class)->markPaid(
                $remittance,
                $request->user(),
                $data['paid_reference'] ?? null,
                $data['notes'] ?? null,
                true,
                $proofPath,
                $proofName,
            );
        } catch (\Throwable $exception) {
            if ($proofPath) {
                Storage::disk('local')->delete($proofPath);
            }
            throw $exception;
        }

        return back()->with('success', 'Marked as paid (manual remittance recorded).');
    }

    public function cancel(Request $request, PmLandlordRemittanceRequest $remittance): RedirectResponse
    {
        $data = $request->validate(['notes' => ['nullable', 'string', 'max:500']]);
        app(LandlordPortalRemittanceService::class)->cancel($remittance, $request->user(), $data['notes'] ?? null);

        return back()->with('success', 'Remittance instruction cancelled.');
    }

    public function downloadProof(Request $request, PmLandlordRemittanceRequest $remittance): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        abort_unless($request->user()?->hasPmPermission('accounting.entries.manage'), 403);
        abort_unless($remittance->receipt_path && Storage::disk('local')->exists($remittance->receipt_path), 404);

        return Storage::disk('local')->download($remittance->receipt_path, $remittance->receipt_original_name ?: basename($remittance->receipt_path));
    }
}
