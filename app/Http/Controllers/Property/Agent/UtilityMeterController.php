<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\UtilityMeter;
use App\Models\UtilityMeterAssignment;
use App\Models\UtilityMeterReading;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UtilityMeterController extends Controller
{
    public function index(): View
    {
        return property_view('property.agent.revenue.meters', [
            'properties' => Property::query()->orderBy('name')->get(['id', 'name']),
            'units' => PropertyUnit::query()->with('property:id,name')->get(['id', 'property_id', 'label'])->sort(fn ($a, $b) => strnatcasecmp((string) $a->label, (string) $b->label))->values(),
            'meters' => UtilityMeter::query()->with(['property:id,name', 'parent:id,serial_number', 'readings' => fn ($query) => $query->latest('reading_date')->limit(2), 'children.readings' => fn ($query) => $query->latest('reading_date')->limit(2)])->with(['assignments' => fn ($query) => $query->with('unit:id,label,property_id')->orderByDesc('assigned_at')])->orderBy('property_id')->orderBy('utility_type')->orderBy('serial_number')->get(),
            'bulkMeterOptions' => UtilityMeter::query()->orderBy('serial_number')->get(['id', 'property_id', 'utility_type', 'meter_type', 'status', 'serial_number'])->map(fn ($meter) => ['id' => (int) $meter->id, 'property_id' => (int) $meter->property_id, 'utility_type' => $meter->utility_type, 'meter_type' => $meter->meter_type, 'status' => $meter->status, 'serial_number' => $meter->serial_number])->values(),
            'assignedUnitIdsByUtility' => UtilityMeterAssignment::query()->with('meter:id,utility_type')->whereNull('unassigned_at')->get()->groupBy(fn ($assignment) => $assignment->meter?->utility_type ?? 'other')->map(fn ($rows) => $rows->pluck('property_unit_id')->map(fn ($id) => (int) $id)->values())->all(),
            'assignedMeterIds' => UtilityMeterAssignment::query()->whereNull('unassigned_at')->pluck('utility_meter_id')->map(fn ($id) => (int) $id)->values(),
        ]);
    }

    public function storeMainReading(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'main_utility_meter_id' => ['required', 'integer'],
            'reading_date' => ['required', 'date'],
            'reading' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $meter = UtilityMeter::query()->findOrFail((int) $data['main_utility_meter_id']);
        if ($meter->meter_type !== 'main_bulk') {
            throw ValidationException::withMessages(['main_utility_meter_id' => 'Only a main / bulk meter can be recorded here. Record unit meter readings under Utilities.']);
        }
        $previous = $meter->readings()->whereDate('reading_date', '<', $data['reading_date'])->orderByDesc('reading_date')->first();
        if ($previous && (float) $data['reading'] < (float) $previous->reading) {
            return back()->withErrors(['reading' => 'Reading is below the previous reading. Check the reading date or register a replacement meter.'])->withInput();
        }
        UtilityMeterReading::query()->updateOrCreate(
            ['utility_meter_id' => $meter->id, 'reading_date' => $data['reading_date']],
            ['billing_month' => substr($data['reading_date'], 0, 7), 'reading' => $data['reading'], 'source' => 'main_meter_reconciliation', 'recorded_by' => $request->user()?->id, 'notes' => $data['notes'] ?? null]
        );

        return back()->with('success', 'Main meter reading saved for reconciliation.');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'property_id' => ['required', 'integer', 'exists:properties,id'],
            'serial_number' => ['required', 'string', 'max:100', Rule::unique('utility_meters', 'serial_number')->where(fn ($query) => $query->where('property_id', $request->input('property_id'))->where('utility_type', $request->input('utility_type')))],
            'utility_type' => ['required', Rule::in(['water', 'electricity', 'gas', 'other'])],
            'meter_type' => ['required', Rule::in(['sub_meter', 'main_bulk', 'prepaid', 'postpaid'])],
            'status' => ['required', Rule::in(['active', 'faulty', 'disconnected', 'retired'])],
            'parent_meter_id' => ['nullable', 'integer'],
            'rate_per_unit' => ['nullable', 'numeric', 'min:0'],
            'fixed_charge' => ['nullable', 'numeric', 'min:0'],
            'opening_reading' => ['nullable', 'numeric', 'min:0'],
            'unit_of_measure' => ['nullable', 'string', 'max:24'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'property_unit_id' => ['nullable', 'integer'],
            'assigned_at' => ['nullable', 'date'],
        ]);
        $property = Property::query()->findOrFail((int) $data['property_id']);
        $parent = null;
        if (! empty($data['parent_meter_id'])) {
            $parent = UtilityMeter::query()->findOrFail((int) $data['parent_meter_id']);
            if ((int) $parent->property_id !== (int) $property->id || $parent->utility_type !== $data['utility_type']) throw ValidationException::withMessages(['parent_meter_id' => 'Choose a main meter for the same property and utility.']);
            if ($parent->meter_type !== 'main_bulk' || $data['meter_type'] !== 'sub_meter') throw ValidationException::withMessages(['parent_meter_id' => 'Only a sub-meter can be linked to a main meter.']);
        }
        $unit = null;
        if (! empty($data['property_unit_id'])) {
            $unit = PropertyUnit::query()->findOrFail((int) $data['property_unit_id']);
            if ((int) $unit->property_id !== (int) $property->id) throw ValidationException::withMessages(['property_unit_id' => 'Choose a unit in the selected property.']);
            if (! in_array($data['meter_type'], ['sub_meter', 'prepaid', 'postpaid'], true)) throw ValidationException::withMessages(['property_unit_id' => 'Main / bulk meters cannot be assigned to a unit.']);
        }

        $meter = DB::transaction(function () use ($data, $property, $unit) {
            $meter = UtilityMeter::query()->create([
                'property_id' => $property->id,
                'parent_meter_id' => $data['parent_meter_id'] ?? null,
                'serial_number' => trim($data['serial_number']),
                'utility_type' => $data['utility_type'],
                'meter_type' => $data['meter_type'],
                'status' => $data['status'],
                'rate_per_unit' => $data['rate_per_unit'] ?? null,
                'fixed_charge' => $data['fixed_charge'] ?? 0,
                'opening_reading' => $data['opening_reading'] ?? 0,
                'unit_of_measure' => $data['unit_of_measure'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);
            if ($unit) $this->createAssignment($unit, $meter, $data['assigned_at'] ?? today()->toDateString(), (float) ($data['opening_reading'] ?? 0));

            return $meter;
        });

        return back()->with('success', 'Meter registered: '.$meter->serial_number.'.');
    }

    public function bulkSetup(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'bulk_property_id' => ['required', 'integer', 'exists:properties,id'],
            'bulk_utility_type' => ['required', Rule::in(['water', 'electricity', 'gas', 'other'])],
            'bulk_parent_meter_id' => ['nullable', 'integer'],
            'bulk_rate_per_unit' => ['nullable', 'numeric', 'min:0'],
            'bulk_fixed_charge' => ['nullable', 'numeric', 'min:0'],
            'bulk_unit_of_measure' => ['nullable', 'string', 'max:24'],
            'bulk_assigned_at' => ['required', 'date'],
            'rows' => ['nullable', 'array'],
            'rows.*.meter_id' => ['nullable', 'integer'],
            'rows.*.serial_number' => ['nullable', 'string', 'max:100'],
            'rows.*.opening_reading' => ['nullable', 'numeric', 'min:0'],
        ]);

        $property = Property::query()->findOrFail((int) $data['bulk_property_id']);
        $utility = (string) $data['bulk_utility_type'];
        $parent = null;
        if (! empty($data['bulk_parent_meter_id'])) {
            $parent = UtilityMeter::query()->findOrFail((int) $data['bulk_parent_meter_id']);
            if ((int) $parent->property_id !== (int) $property->id || $parent->utility_type !== $utility || $parent->meter_type !== 'main_bulk') {
                throw ValidationException::withMessages(['parent_meter_id' => 'Choose a main meter for this property and utility.']);
            }
        }

        $units = PropertyUnit::query()->where('property_id', $property->id)->get()->keyBy('id');
        $rows = (array) ($data['rows'] ?? []);
        $processed = 0;
        DB::transaction(function () use ($rows, $units, $property, $utility, $parent, $data, &$processed): void {
            foreach ($rows as $unitId => $row) {
                $meterId = (int) ($row['meter_id'] ?? 0);
                $serial = trim((string) ($row['serial_number'] ?? ''));
                if (! $meterId && $serial === '') continue;
                $unit = $units->get((int) $unitId);
                if (! $unit) throw ValidationException::withMessages(["rows.{$unitId}.serial_number" => 'This unit does not belong to the selected property.']);

                $hasAssignment = UtilityMeterAssignment::query()->where('property_unit_id', $unit->id)->whereNull('unassigned_at')
                    ->whereHas('meter', fn ($query) => $query->where('utility_type', $utility))->exists();
                if ($hasAssignment) throw ValidationException::withMessages(["rows.{$unitId}.meter_id" => $unit->label.' already has an assigned '.ucfirst($utility).' meter.']);

                if ($meterId) {
                    $meter = UtilityMeter::query()->findOrFail($meterId);
                } else {
                    $meter = UtilityMeter::query()->where('property_id', $property->id)->where('utility_type', $utility)->where('serial_number', $serial)->first();
                    if (! $meter) {
                        $meter = UtilityMeter::query()->create([
                            'property_id' => $property->id,
                            'parent_meter_id' => $parent?->id,
                            'serial_number' => $serial,
                            'utility_type' => $utility,
                            'meter_type' => 'sub_meter',
                            'status' => 'active',
                            'rate_per_unit' => $data['bulk_rate_per_unit'] ?? null,
                            'fixed_charge' => $data['bulk_fixed_charge'] ?? 0,
                            'opening_reading' => $row['opening_reading'] ?? 0,
                            'unit_of_measure' => $data['bulk_unit_of_measure'] ?? null,
                        ]);
                    }
                }

                if ((int) $meter->property_id !== (int) $property->id || $meter->utility_type !== $utility
                    || ! in_array($meter->meter_type, ['sub_meter', 'prepaid', 'postpaid'], true) || $meter->status !== 'active') {
                    throw ValidationException::withMessages(["rows.{$unitId}.meter_id" => 'Choose an active unit meter for the selected property and utility.']);
                }
                try {
                    $this->createAssignment($unit, $meter, $data['bulk_assigned_at'], (float) ($row['opening_reading'] ?? $meter->opening_reading ?? 0));
                } catch (ValidationException $exception) {
                    $message = collect($exception->errors())->flatten()->first() ?? 'This meter could not be assigned.';
                    throw ValidationException::withMessages(["rows.{$unitId}.meter_id" => $message]);
                }
                $processed++;
            }
        });

        if ($processed === 0) return back()->withErrors(['rows' => 'Enter a serial number or choose an existing meter for at least one unit.'])->withInput();

        return back()->with('success', $processed.' meter assignment(s) saved for '.$property->name.'.');
    }

    public function assign(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'utility_meter_id' => ['required', 'integer'],
            'property_unit_id' => ['required', 'integer'],
            'assigned_at' => ['required', 'date'],
            'opening_reading' => ['required', 'numeric', 'min:0'],
            'previous_closing_reading' => ['nullable', 'numeric', 'min:0'],
        ]);
        $meter = UtilityMeter::query()->findOrFail((int) $data['utility_meter_id']);
        $unit = PropertyUnit::query()->findOrFail((int) $data['property_unit_id']);
        if ((int) $unit->property_id !== (int) $meter->property_id) throw ValidationException::withMessages(['property_unit_id' => 'Choose a unit in the meter property.']);
        if (! in_array($meter->meter_type, ['sub_meter', 'prepaid', 'postpaid'], true) || $meter->status !== 'active') throw ValidationException::withMessages(['utility_meter_id' => 'Choose an active unit meter or account.']);
        $hasActive = UtilityMeterAssignment::query()->where('property_unit_id', $unit->id)->whereNull('unassigned_at')
            ->whereHas('meter', fn ($query) => $query->where('utility_type', $meter->utility_type))->exists();
        if ($hasActive && ! array_key_exists('previous_closing_reading', $data)) {
            return back()->withErrors(['previous_closing_reading' => 'Enter the old meter’s final reading before replacing it.'])->withInput();
        }
        $this->createAssignment($unit, $meter, $data['assigned_at'], (float) $data['opening_reading'], isset($data['previous_closing_reading']) ? (float) $data['previous_closing_reading'] : null);

        return back()->with('success', $meter->serial_number.' assigned to '.$unit->label.'.');
    }

    private function createAssignment(PropertyUnit $unit, UtilityMeter $meter, string $assignedAt, float $opening, ?float $closing = null): void
    {
        DB::transaction(function () use ($unit, $meter, $assignedAt, $opening, $closing): void {
            if (UtilityMeterAssignment::query()->where('utility_meter_id', $meter->id)->whereNull('unassigned_at')->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['utility_meter_id' => 'This meter is already assigned.']);
            }
            $active = UtilityMeterAssignment::query()
                ->where('property_unit_id', $unit->id)
                ->whereNull('unassigned_at')
                ->whereHas('meter', fn ($query) => $query->where('utility_type', $meter->utility_type))
                ->lockForUpdate()->get();
            foreach ($active as $assignment) {
                if ($assignment->assigned_at->gt(\Illuminate\Support\Carbon::parse($assignedAt))) {
                    throw ValidationException::withMessages(['assigned_at' => 'The new assignment date must be on or after the current assignment date.']);
                }
                if ($closing !== null) {
                    $lastReading = $assignment->meter->readings()->whereDate('reading_date', '<=', $assignedAt)->orderByDesc('reading_date')->value('reading');
                    if ($lastReading !== null && $closing < (float) $lastReading) {
                        throw ValidationException::withMessages(['previous_closing_reading' => 'Closing reading cannot be below the old meter’s latest recorded reading.']);
                    }
                }
                $assignment->update([
                    'unassigned_at' => $assignedAt,
                    'closing_reading' => $closing,
                    'status' => 'replaced',
                ]);
                if ($closing !== null) $assignment->meter?->update(['status' => 'faulty']);
            }
            UtilityMeterAssignment::query()->create([
                'property_unit_id' => $unit->id,
                'utility_meter_id' => $meter->id,
                'assigned_at' => $assignedAt,
                'opening_reading' => $opening,
                'status' => 'active',
            ]);
        });
    }
}
