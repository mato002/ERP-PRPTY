<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Services\Property\FieldMeterCaptureService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Models\PmUnitUtilityCharge;
use App\Models\PmWaterReading;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class PropertyFieldReadingsController extends Controller
{
    public function __construct(
        private readonly FieldMeterCaptureService $capture,
    ) {}

    public function index(Request $request): View
    {
        $this->authorizeCapture($request);

        return property_view('property.agent.field.readings', [
            'packUrl' => route('property.field.readings.pack', absolute: false),
            'syncUrl' => route('property.field.readings.sync', absolute: false),
        ]);
    }

    public function pack(Request $request): JsonResponse
    {
        $this->authorizeCapture($request);
        $month = $request->query('billing_month');

        $pack = $this->capture->pack($request->user(), is_string($month) ? $month : null);
        $pack['csrf'] = csrf_token();

        return response()->json($pack);
    }

    public function sync(Request $request): JsonResponse
    {
        $this->authorizeCapture($request);
        $data = $request->validate([
            'readings' => ['required', 'array', 'max:200'],
            'readings.*.client_id' => ['required', 'string', 'max:64'],
            'readings.*.property_unit_id' => ['required', 'integer'],
            'readings.*.meter' => ['required', 'in:water,electricity,other'],
            'readings.*.billing_month' => ['required', 'date_format:Y-m'],
            'readings.*.previous_reading' => ['nullable', 'numeric', 'min:0'],
            'readings.*.current_reading' => ['required', 'numeric', 'min:0'],
            'readings.*.rate_per_unit' => ['nullable', 'numeric', 'min:0'],
            'readings.*.fixed_charge' => ['nullable', 'numeric', 'min:0'],
            'readings.*.is_meter_reset' => ['nullable', 'boolean'],
            'readings.*.label' => ['nullable', 'string', 'max:80'],
            'readings.*.photo' => ['nullable', 'image', 'max:8192'],
            'readings.*.tax_type' => ['nullable', 'in:vat_16,exempt,zero_rated,pass_through'],
        ]);

        return response()->json([
            'results' => $this->capture->sync($request->user(), $data['readings']),
        ]);
    }

    public function photo(Request $request, string $type, int $reading_id)
    {
        $this->authorizeCapture($request);
        $reading = $type === 'water'
            ? PmWaterReading::query()->findOrFail($reading_id)
            : PmUnitUtilityCharge::query()->where('charge_type', $type)->findOrFail($reading_id);
        abort_unless(in_array((int) $reading->property_unit_id, $this->capture->allowedUnitIdsFor($request->user()), true), 404);
        abort_unless(filled($reading->photo_path) && Storage::disk('private')->exists($reading->photo_path), 404);
        return Storage::disk('private')->response($reading->photo_path);
    }

    private function authorizeCapture(Request $request): void
    {
        if (! $this->capture->canCapture($request->user())) {
            abort(403, 'Field meter capture is for field officers and staff who record utility readings.');
        }
    }
}
