<?php

namespace App\Http\Controllers\Property\Agent;

use App\Http\Controllers\Controller;
use App\Models\PropertyPortalSetting;
use App\Services\Property\PropertyWorkspaceCatalogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

final class PropertyConfigurationCatalogController extends Controller
{
    public function index(PropertyWorkspaceCatalogService $catalogs): View
    {
        $maintenance = $catalogs->maintenanceCategories();
        return property_view('property.agent.settings.catalogs', [
            'branches' => $catalogs->branches(), 'zones' => $catalogs->zones(),
            'propertyTypes' => $catalogs->propertyTypes(), 'unitTypes' => $catalogs->unitTypes(), 'layouts' => $catalogs->layouts(),
            'maintenanceCategories' => $maintenance,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'branch_names' => ['nullable', 'string', 'max:10000'], 'zone_names' => ['nullable', 'string', 'max:10000'],
            'property_type_names' => ['nullable', 'string', 'max:10000'],
            'layout_names' => ['nullable', 'string', 'max:10000'],
            'unit_types' => ['nullable', 'array', 'max:100'], 'unit_types.*.key' => ['nullable', 'string', 'max:64', 'regex:/^[a-z0-9_-]+$/'],
            'unit_types.*.label' => ['nullable', 'string', 'max:100'],
            'maintenance_categories' => ['nullable', 'array', 'max:100'],
            'maintenance_categories.*.key' => ['nullable', 'string', 'max:64', 'regex:/^[a-z0-9_-]+$/'],
            'maintenance_categories.*.label' => ['nullable', 'string', 'max:100'],
            'maintenance_categories.*.response_hours' => ['nullable', 'integer', 'min:0', 'max:8760'],
            'maintenance_categories.*.resolution_hours' => ['nullable', 'integer', 'min:1', 'max:8760'],
            'maintenance_categories.*.active' => ['nullable', 'boolean'],
        ]);

        $lines = static fn (?string $raw): array => collect(preg_split('/\r\n|\r|\n/', (string) $raw) ?: [])
            ->map(static fn ($v) => trim((string) $v))->filter()->unique(fn ($v) => mb_strtolower($v))->values()->all();
        $unitTypes = [];
        foreach ((array) ($data['unit_types'] ?? []) as $row) {
            $label = trim((string) ($row['label'] ?? ''));
            if ($label === '') continue;
            $key = $this->uniqueCatalogKey(trim((string) ($row['key'] ?? '')) ?: $label, $unitTypes);
            $unitTypes[$key] = $label;
        }
        $maintenance = [];
        foreach ((array) ($data['maintenance_categories'] ?? []) as $row) {
            $label = trim((string) ($row['label'] ?? ''));
            if ($label === '') continue;
            $key = $this->uniqueCatalogKey(trim((string) ($row['key'] ?? '')) ?: $label, $maintenance);
            $maintenance[$key] = [
                'label' => $label,
                'response_hours' => (int) ($row['response_hours'] ?? 24),
                'resolution_hours' => (int) ($row['resolution_hours'] ?? 120),
                'active' => (bool) ($row['active'] ?? false),
            ];
        }
        foreach ([
            'branches' => $lines($data['branch_names'] ?? ''),
            'zones' => $lines($data['zone_names'] ?? ''),
            'property_types' => $lines($data['property_type_names'] ?? ''),
            'layouts' => collect($lines($data['layout_names'] ?? ''))->mapWithKeys(fn ($label) => [\Illuminate\Support\Str::slug($label, '_') => $label])->all(),
            'unit_types' => $unitTypes,
            'maintenance_categories' => $maintenance,
        ] as $key => $value) {
            PropertyPortalSetting::setWorkspaceValue('agency_catalog_'.$key.'_json', json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        }

        return back()->with('success', 'Agency catalogs and maintenance service levels saved.');
    }

    /** Generate stable, unique internal keys for catalog labels. */
    private function uniqueCatalogKey(string $source, array $existing): string
    {
        $base = Str::limit(Str::slug($source, '_') ?: 'item', 64, '');
        $key = $base;
        $suffix = 2;
        while (array_key_exists($key, $existing)) {
            $tail = '_'.$suffix++;
            $key = Str::limit($base, 64 - strlen($tail), '').$tail;
        }

        return $key;
    }
}
