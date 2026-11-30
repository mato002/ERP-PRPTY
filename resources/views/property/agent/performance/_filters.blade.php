<form method="get" action="{{ route($filterRoute) }}" class="mb-4 grid gap-3 rounded-xl border border-slate-200 bg-white p-4 sm:grid-cols-2 lg:grid-cols-4">
    <label class="text-sm font-semibold text-slate-700">Property
        <select name="property_id" class="mt-1 block w-full rounded-lg border-slate-300"><option value="">All properties</option>@foreach($property_options as $property)<option value="{{ $property->id }}" @selected((string)($property_id ?? '') === (string)$property->id)>{{ $property->name }}</option>@endforeach</select>
    </label>
    @if($showDateFilters ?? true)
        <label class="text-sm font-semibold text-slate-700">From date<input type="date" name="date_from" value="{{ $date_from ?? '' }}" class="mt-1 block w-full rounded-lg border-slate-300"></label>
        <label class="text-sm font-semibold text-slate-700">To date<input type="date" name="date_to" value="{{ $date_to ?? '' }}" class="mt-1 block w-full rounded-lg border-slate-300"></label>
    @endif
    <div class="flex items-end gap-2"><button class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white">Apply filters</button><a href="{{ route($filterRoute) }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm">Clear</a></div>
</form>
