<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Models\Concerns\AgentWorkspaceScope;
use App\Models\StaffHoliday;
use App\Services\Property\PropertyHrCalendarService;
use App\Support\Property\PropertyHrAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PropertyHrCalendarController extends Controller
{
    public function __construct(private readonly PropertyHrCalendarService $calendar) {}

    public function index(Request $request): View
    {
        abort_unless(PropertyHrAccess::canManageRequest($request), 403);
        $ownerIds = AgentWorkspaceScope::workspaceOwnerIds() ?: [(int) $request->user()->id];
        $year = (int) $request->query('year', now()->year);
        abort_if($year < 2000 || $year > 2100, 404);
        $holidays = StaffHoliday::query()->whereIn('agent_user_id', $ownerIds)
            ->whereYear('holiday_date', $year)->orderBy('holiday_date')->orderBy('name')->get();

        return property_view('property.agent.hr.calendar.index', [
            'year' => $year,
            'holidays' => $holidays,
            'holidayStats' => [
                ['label' => 'Calendar year', 'value' => (string) $year, 'hint' => 'Agency leave calendar'],
                ['label' => 'Public holidays', 'value' => (string) $holidays->where('holiday_type', 'public')->count(), 'hint' => 'Exclude from leave weekdays'],
                ['label' => 'Agency days', 'value' => (string) $holidays->where('holiday_type', 'company')->count(), 'hint' => 'Also excluded from leave weekdays'],
                ['label' => 'Enabled dates', 'value' => (string) $holidays->where('is_enabled', true)->count(), 'hint' => 'Used in leave balances'],
            ],
        ]);
    }

    public function dates(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
        ]);
        $from = Carbon::parse($data['from'])->startOfDay();
        $to = Carbon::parse($data['to'])->startOfDay();
        abort_if($from->diffInDays($to) > 366, 422, 'Choose a date range of one year or less.');
        $holidays = $this->calendar->holidays($request->user(), $from, $to);

        return response()->json($holidays->map(fn ($items) => $items->pluck('name')->values())->all());
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(PropertyHrAccess::canManageRequest($request), 403);
        $data = $request->validate([
            'holiday_date' => ['required', 'date', 'after_or_equal:2000-01-01', 'before_or_equal:2100-12-31'],
            'name' => ['required', 'string', 'max:160', Rule::unique('staff_holidays', 'name')->where(fn ($query) => $query->where('agent_user_id', AgentWorkspaceScope::ownerIdForNewRecord())->where('holiday_date', $request->input('holiday_date')))],
            'holiday_type' => ['required', Rule::in(['public', 'company'])],
            'county' => ['nullable', 'string', 'max:100'],
        ]);
        StaffHoliday::query()->create([
            ...$data,
            'agent_user_id' => AgentWorkspaceScope::ownerIdForNewRecord(),
            'created_by_user_id' => $request->user()->id,
            'is_enabled' => true,
        ]);

        return back()->with('status', 'Holiday added to the HR calendar.');
    }

    public function destroy(Request $request, StaffHoliday $holiday): RedirectResponse
    {
        abort_unless(PropertyHrAccess::canManageRequest($request), 403);
        $ownerIds = AgentWorkspaceScope::workspaceOwnerIds() ?: [(int) $request->user()->id];
        abort_unless(in_array((int) $holiday->agent_user_id, array_map('intval', $ownerIds), true), 404);
        $holiday->delete();

        return back()->with('status', 'Holiday removed from the HR calendar.');
    }
}
