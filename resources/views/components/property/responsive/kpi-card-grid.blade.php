@props([
    /** @var list<array{label: string, value: string, icon: string, bar: string, route: string}> $kpis */
    'kpis' => [],
])

@if (count($kpis) > 0)
    <div {{ $attributes->merge(['class' => 'kpi-card-grid']) }}>
        @foreach ($kpis as $kpi)
            <a
                href="{{ route($kpi['route']) }}"
                data-turbo-frame="property-main"
                class="kpi-card group"
                aria-label="Open {{ $kpi['label'] }}"
            >
                <div class="kpi-card-bar {{ $kpi['bar'] }}"></div>
                <div class="kpi-card-body">
                    <div class="min-w-0 flex-1">
                        <p class="kpi-card-label">{{ $kpi['label'] }}</p>
                        <p class="kpi-card-value">{{ $kpi['value'] }}</p>
                        @if (!empty($kpi['hint']))
                            <p class="kpi-card-hint">{{ $kpi['hint'] }}</p>
                        @endif
                    </div>
                    <div class="kpi-card-icon" aria-hidden="true">
                        <i class="fa-solid {{ $kpi['icon'] }}"></i>
                    </div>
                </div>
            </a>
        @endforeach
    </div>
@endif
