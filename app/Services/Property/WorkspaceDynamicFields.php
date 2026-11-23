<?php

namespace App\Services\Property;

use App\Models\Concerns\AgentWorkspaceScope;
use App\Models\PropertyPortalSetting;
use App\Models\PropertyWorkspaceCustomFieldValue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class WorkspaceDynamicFields
{
    /** @return list<array{key:string,label:string,type:string,required:bool,enabled:bool,help_text:string,options:string}> */
    public function definitions(string $module): array
    {
        $raw = PropertyPortalSetting::getWorkspaceValue('system_setup_'.$module.'_fields_json', '');
        if (! filled($raw)) {
            // Read older global configuration until an agency saves its own copy.
            $raw = PropertyPortalSetting::getGlobalValue('system_setup_'.$module.'_fields_json', '');
        }
        $rows = json_decode((string) $raw, true);
        if (! is_array($rows)) {
            return [];
        }

        return collect($rows)->filter(fn ($row) => is_array($row)
            && preg_match('/^[a-z][a-z0-9_]{0,99}$/', (string) ($row['key'] ?? ''))
            && trim((string) ($row['label'] ?? '')) !== '')
            ->map(fn (array $row) => [
                'key' => (string) $row['key'],
                'label' => trim((string) $row['label']),
                'type' => in_array(($row['type'] ?? 'text'), ['text', 'textarea', 'number', 'select', 'date', 'checkbox'], true) ? $row['type'] : 'text',
                'required' => (bool) ($row['required'] ?? false),
                'enabled' => ! array_key_exists('enabled', $row) || (bool) $row['enabled'],
                'help_text' => trim((string) ($row['help_text'] ?? '')),
                'options' => trim((string) ($row['options'] ?? '')),
            ])->values()->all();
    }

    /** @return list<array{key:string,label:string,type:string,required:bool,enabled:bool,help_text:string,options:string}> */
    public function customDefinitions(string $module): array
    {
        return array_values(array_filter($this->definitions($module), fn (array $field) => $field['enabled']
            && (bool) (($this->rawField($module, $field['key'])['custom'] ?? false))));
    }

    /** @return array<string, array<int, string|\Illuminate\Validation\Rules\In>> */
    public function validationRules(string $module): array
    {
        $definitions = collect($this->customDefinitions($module))->values();
        if ($definitions->isEmpty()) {
            return [];
        }

        $keys = $definitions->pluck('key')->all();
        $rules = ['custom_fields' => ['sometimes', 'array:'.implode(',', $keys)]];
        foreach ($definitions as $field) {
            $fieldRules = [$field['required'] ? 'required' : 'nullable'];
            $fieldRules[] = match ($field['type']) {
                'number' => 'numeric',
                'date' => 'date',
                'checkbox' => 'boolean',
                'textarea' => 'string',
                'select' => $field['options'] !== '' ? Rule::in(array_map('trim', explode(',', $field['options']))) : 'string',
                default => 'string',
            };
            $fieldRules[] = match ($field['type']) {
                'textarea' => 'max:4000',
                'number' => 'numeric',
                default => 'max:1000',
            };
            $rules['custom_fields.'.$field['key']] = $fieldRules;
        }

        return $rules;
    }

    /** @return array<string, mixed> */
    public function valuesFor(Model $record, string $module): array
    {
        if (! Schema::hasTable('property_workspace_custom_field_values') || ! $record->exists) {
            return [];
        }
        $workspaceId = $this->workspaceId($record);
        if ($workspaceId <= 0) {
            return [];
        }

        return PropertyWorkspaceCustomFieldValue::query()
            ->where('agent_user_id', $workspaceId)
            ->where('module', $module)
            ->where('record_type', $record->getMorphClass())
            ->where('record_id', $record->getKey())
            ->get(['field_key', 'field_value'])
            ->mapWithKeys(function ($row): array {
                $payload = (string) $row->field_value;
                try {
                    $payload = Crypt::decryptString($payload);
                } catch (\Throwable) {
                    // Support values stored before at-rest encryption was enabled.
                }
                $decoded = json_decode($payload, true);

                return [$row->field_key => json_last_error() === JSON_ERROR_NONE ? $decoded : $payload];
            })
            ->all();
    }

    /** @param array<string, mixed>|null $values */
    public function save(Model $record, string $module, ?array $values): void
    {
        if ($values === null || ! Schema::hasTable('property_workspace_custom_field_values') || ! $record->exists) {
            return;
        }
        $workspaceId = $this->workspaceId($record);
        if ($workspaceId <= 0) {
            return;
        }

        foreach ($this->definitions($module) as $field) {
            if (! $field['enabled'] || ! array_key_exists($field['key'], $values)) {
                continue;
            }
            PropertyWorkspaceCustomFieldValue::query()->updateOrCreate([
                'agent_user_id' => $workspaceId,
                'module' => $module,
                'record_type' => $record->getMorphClass(),
                'record_id' => (int) $record->getKey(),
                'field_key' => $field['key'],
            ], [
                'field_label' => $field['label'],
                'field_type' => $field['type'],
                'field_value' => Crypt::encryptString(json_encode($values[$field['key']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
            ]);
        }
    }

    private function workspaceId(Model $record): int
    {
        $ownerIds = AgentWorkspaceScope::workspaceOwnerIds();
        $candidate = (int) ($record->agent_user_id ?? 0);
        if ($candidate > 0 && ($ownerIds === [] || in_array($candidate, $ownerIds, true))) {
            return $candidate;
        }

        return (int) ($ownerIds[0] ?? Auth::id() ?? 0);
    }

    /** @return array<string, mixed> */
    private function rawField(string $module, string $key): array
    {
        $raw = PropertyPortalSetting::getWorkspaceValue('system_setup_'.$module.'_fields_json', '');
        if (! filled($raw)) {
            $raw = PropertyPortalSetting::getGlobalValue('system_setup_'.$module.'_fields_json', '');
        }
        foreach ((array) json_decode((string) $raw, true) as $row) {
            if (is_array($row) && (string) ($row['key'] ?? '') === $key) {
                return $row;
            }
        }

        return [];
    }
}
