<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\UtilityMeter;
use App\Models\UtilityMeterAssignment;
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
            'units' => PropertyUnit::query()->with('property:id,name')->orderBy('label')->get(['id', 'property_id', 'label']),
            'meters' => UtilityMeter::query()->with(['property:id,name', 'parent:id,serial_number', 'readings' => fn ($query) => $query->latest('reading_date')->limit(2), 'children.readings' => fn ($query) => $query->latest('reading_date')->limit(2)])->with(['assignments' => fn ($query) => $query->with('unit:id,label,property_id')->orderByDesc('assigned_at')])->orderBy('property_id')->orderBy('utility_type')->orderBy('serial_number')->get(),
        ]);
    }

    public function storeReading(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'utility_meter_id' => ['required', 'integer'],
            'reading_date' => ['required', 'date'],
            'reading' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $meter = UtilityMeter::query()->findOrFail((int) $data['utility_meter_id']);
        $previous = $meter->readings()->whereDate('reading_date', '<', $data['reading_date'])->orderByDesc('reading_date')->first();
        if ($previous && (float) $data['reading'] < (float) $previous->reading) {
            return back()->withErrors(['reading' => 'Reading is below the previous reading. Record the meter replacement as a new meter assignment.'])->withInput();
        }
        $meter->readings()->updateOrCreate(
            ['reading_date' => $data['reading_date']],
            ['billing_month' => substr($data['reading_date'], 0, 7), 'reading' => $data['reading'], 'source' => 'manual', 'recorded_by' => $request->user()?->id, 'notes' => $data['notes'] ?? null]
        );

        return back()->with('success', 'Meter reading saved.');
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
