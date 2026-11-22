<?php

namespace App\Services\Property;

use App\Models\PropertyPortalSetting;
use App\Models\PropertyUnit;

final class PropertyWorkspaceCatalogService
{
    public function values(string $key, array $default = [], ?int $workspaceId = null): array
    {
        $raw = PropertyPortalSetting::getWorkspaceValue('agency_catalog_'.$key.'_json', null, $workspaceId);
        if (! $raw) return $default;
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : $default;
    }

    public function unitTypes(): array
    {
        return array_merge(PropertyUnit::typeOptions(), $this->values('unit_types', []));
    }

    public function maintenanceCategories(?int $workspaceId = null): array
    {
        $defaults = [];
        foreach ((array) config('property_maintenance.categories', []) as $key => $label) {
            $defaults[$key] = ['label' => $label, 'response_hours' => 24, 'resolution_hours' => 120, 'active' => true];
        }
        return $this->values('maintenance_categories', $defaults, $workspaceId);
    }

    public function activeMaintenanceCategories(?int $workspaceId = null): array
    {
        return collect($this->maintenanceCategories($workspaceId))->filter(fn ($row) => is_array($row) && (bool) ($row['active'] ?? true))
            ->mapWithKeys(fn ($row, $key) => [(string) $key => (string) ($row['label'] ?? $key)])->all();
    }

    /** @return array{sla_response_due_at: \Illuminate\Support\Carbon, sla_resolution_due_at: \Illuminate\Support\Carbon} */
    public function maintenanceDeadlines(string $category, ?int $workspaceId = null): array
    {
        $row = $this->maintenanceCategories($workspaceId)[$category] ?? [];
        $createdAt = now();
        return [
            'sla_response_due_at' => $createdAt->copy()->addHours(max(0, (int) ($row['response_hours'] ?? 24))),
            'sla_resolution_due_at' => $createdAt->copy()->addHours(max(1, (int) ($row['resolution_hours'] ?? 120))),
        ];
    }

    public function branches(): array { return $this->values('branches', []); }
    public function zones(): array { return $this->values('zones', []); }
    public function propertyTypes(): array { return $this->values('property_types', ['Residential', 'Commercial', 'Mixed use']); }
    public function layouts(): array { return $this->values('layouts', ['multi_unit' => 'Multi-unit / multi-space', 'single_unit' => 'Single unit', 'mixed' => 'Mixed']); }
}
