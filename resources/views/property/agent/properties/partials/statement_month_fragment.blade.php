<tr data-property-statement-month-fragment="{{ $month }}" class="bg-slate-50/80">
    <td colspan="4" class="px-3 py-4">
        @if (is_array($settlement))
            @include('property.agent.landlords.partials.month-statement-detail', ['settlement' => $settlement])
        @else
            <p class="text-sm text-slate-600">No unit statement for this month.</p>
        @endif
    </td>
</tr>
