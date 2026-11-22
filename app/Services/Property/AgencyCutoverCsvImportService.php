<?php

namespace App\Services\Property;

use App\Models\PmLease;
use App\Models\PmTenant;
use App\Models\PmWaterReading;
use App\Models\Property;
use App\Models\PropertyUnit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use RuntimeException;

final class AgencyCutoverCsvImportService
{
    public const TYPE_LANDLORDS = 'landlords_csv';
    public const TYPE_TENANTS = 'tenants_csv';
    public const TYPE_ACTIVE_LEASES = 'active_leases_csv';
    public const TYPE_WATER_BASELINES = 'water_baselines_csv';

    public function template(string $type): string
    {
        $templates = [
            self::TYPE_LANDLORDS => ['property_code,landlord_name,email,phone,ownership_percent', 'RIFT-001,Jane Wanjiku,jane@example.co.ke,+254712345678,100'],
            self::TYPE_TENANTS => ['name,phone,email,national_id,risk_level,notes', 'John Kamau,+254712345678,john@example.co.ke,12345678,normal,Imported at agency cutover'],
            self::TYPE_ACTIVE_LEASES => ['property_code,unit_label,tenant_name,tenant_phone,tenant_email,tenant_national_id,start_date,end_date,monthly_rent,deposit_amount,rent_due_day,opening_arrears,opening_arrears_as_of,notes', 'RIFT-001,A1,John Kamau,+254712345678,john@example.co.ke,12345678,2026-01-01,2026-12-31,25000,50000,5,12000,2026-11-01,Imported at agency cutover'],
            self::TYPE_WATER_BASELINES => ['property_code,unit_label,meter_number,billing_month,reading,notes', 'RIFT-001,A1,WTR-1001,2026-11,125.500,Opening water meter baseline at cutover'],
        ];
        if (! isset($templates[$type])) throw new RuntimeException('Unknown onboarding template.');
        return implode("\n", $templates[$type])."\n";
    }

    public function import(string $path, string $type, int $agentUserId, bool $dryRun = false): array
    {
        $columns = $type === self::TYPE_LANDLORDS
            ? ['property_code', 'landlord_name', 'email', 'phone', 'ownership_percent']
            : ($type === self::TYPE_TENANTS
                ? ['name', 'phone', 'email', 'national_id', 'risk_level', 'notes']
                : ($type === self::TYPE_WATER_BASELINES
                ? ['property_code', 'unit_label', 'meter_number', 'billing_month', 'reading', 'notes']
                : ['property_code', 'unit_label', 'tenant_name', 'tenant_phone', 'tenant_email', 'tenant_national_id', 'start_date', 'end_date', 'monthly_rent', 'deposit_amount', 'rent_due_day', 'opening_arrears', 'opening_arrears_as_of', 'notes']));
        $handle = fopen($path, 'rb');
        if (! $handle) throw new RuntimeException('Could not read onboarding CSV.');
        $header = fgetcsv($handle) ?: [];
        $map = array_flip(array_map(fn ($value) => Str::of((string) $value)->lower()->replaceMatches('/[^a-z0-9]+/', '_')->trim('_')->toString(), $header));
        $missing = array_values(array_diff($columns, array_keys($map)));
        if ($missing !== []) { fclose($handle); throw new RuntimeException('Missing columns: '.implode(', ', $missing)); }

        $summary = ['dry_run' => $dryRun, 'parsed' => 0, 'created' => 0, 'updated' => 0, 'skipped' => 0, 'errors' => [], 'warnings' => []];
        DB::beginTransaction();
        try {
            $rowNumber = 1;
            while (($row = fgetcsv($handle)) !== false) {
                $rowNumber++;
                if (count(array_filter($row, fn ($v) => trim((string) $v) !== '')) === 0) continue;
                $summary['parsed']++;
                $values = [];
                foreach ($map as $key => $index) $values[$key] = trim((string) ($row[$index] ?? ''));
                try {
                    match ($type) {
                        self::TYPE_LANDLORDS => $this->importLandlord($values, $agentUserId, $summary),
                        self::TYPE_TENANTS => $this->importTenant($values, $agentUserId, $summary),
                        self::TYPE_WATER_BASELINES => $this->importWaterBaseline($values, $agentUserId, $summary),
                        default => $this->importLease($values, $agentUserId, $summary),
                    };
                } catch (\Throwable $e) {
                    $summary['errors'][] = "Row {$rowNumber}: ".$e->getMessage();
                }
            }
            fclose($handle);
            if ($dryRun || $summary['errors'] !== []) DB::rollBack();
            else DB::commit();
        } catch (\Throwable $e) {
            if (is_resource($handle)) fclose($handle);
            DB::rollBack();
            throw $e;
        }
        $summary['committed'] = ! $dryRun && $summary['errors'] === [];
        return $summary;
    }

    private function importTenant(array $row, int $agentId, array &$summary): void
    {
        $name = trim($row['name']);
        $email = strtolower(trim($row['email']));
        if ($name === '') throw new RuntimeException('name is required.');
        if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('email must be a valid email address.');
        $tenant = null;
        if ($email !== '') $tenant = PmTenant::query()->where('agent_user_id', $agentId)->whereRaw('LOWER(email)=?', [$email])->first();
        if (! $tenant && $row['phone'] !== '') $tenant = PmTenant::query()->where('agent_user_id', $agentId)->where('phone', $row['phone'])->first();
        if (! $tenant && $row['national_id'] !== '') $tenant = PmTenant::query()->where('agent_user_id', $agentId)->where('national_id', $row['national_id'])->first();
        $created = ! $tenant;
        $tenant ??= new PmTenant();
        $tenant->fill([
            'name' => $name, 'phone' => $row['phone'] ?: null, 'email' => $email ?: null,
            'national_id' => $row['national_id'] ?: null, 'risk_level' => $row['risk_level'] ?: 'normal',
            'agent_user_id' => $agentId,
        ])->save();
        $created ? $summary['created']++ : $summary['updated']++;
    }

    private function importLandlord(array $row, int $agentId, array &$summary): void
    {
        $property = $this->property($row['property_code'], $agentId);
        $name = trim($row['landlord_name']);
        $email = strtolower(trim($row['email']));
        $share = is_numeric($row['ownership_percent']) ? (float) $row['ownership_percent'] : 100.0;
        if ($name === '' || $email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('landlord_name and a valid email are required.');
        if ($share <= 0 || $share > 100) throw new RuntimeException('ownership_percent must be greater than 0 and at most 100.');
        $landlord = User::query()->where('property_portal_role', 'landlord')->whereRaw('LOWER(email)=?', [$email])->first();
        $existingShare = (float) DB::table('property_landlord')->where('property_id', $property->id)
            ->when($landlord, fn ($query) => $query->where('user_id', '!=', $landlord->id))->sum('ownership_percent');
        if ($existingShare + $share > 100.01) throw new RuntimeException('ownership shares for this property would exceed 100%.');
        $created = ! $landlord;
        if (! $landlord) {
            $landlord = User::query()->create([
                'name' => $name, 'email' => $email, 'phone' => $row['phone'] ?: null,
                'password' => bcrypt(Str::password(16, symbols: false)), 'property_portal_role' => 'landlord',
                'email_verified_at' => now(), ...(Schema::hasColumn('users', 'agent_user_id') ? ['agent_user_id' => $agentId] : []),
            ]);
        }
        $property->landlords()->syncWithoutDetaching([$landlord->id => ['ownership_percent' => $share]]);
        $created ? $summary['created']++ : $summary['updated']++;
    }

    private function importLease(array $row, int $agentId, array &$summary): void
    {
        $property = $this->property($row['property_code'], $agentId);
        $unit = PropertyUnit::query()->where('property_id', $property->id)->whereRaw('LOWER(label)=?', [Str::lower($row['unit_label'])])->first();
        if (! $unit) throw new RuntimeException('unit not found on the selected property.');
        if (trim($row['tenant_name']) === '') throw new RuntimeException('tenant_name is required.');
        foreach (['start_date', 'end_date'] as $key) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $row[$key]);
            if (! $date || $date->format('Y-m-d') !== $row[$key]) throw new RuntimeException("{$key} must use a valid YYYY-MM-DD date.");
        }
        foreach (['monthly_rent', 'deposit_amount', 'opening_arrears'] as $key) if (! is_numeric($row[$key]) || (float) $row[$key] < 0) throw new RuntimeException("{$key} must be a non-negative amount.");
        $tenant = null;
        if ($row['tenant_email'] !== '') $tenant = PmTenant::query()->whereRaw('LOWER(email)=?', [Str::lower($row['tenant_email'])])->first();
        if (! $tenant && $row['tenant_phone'] !== '') $tenant = PmTenant::query()->where('phone', $row['tenant_phone'])->first();
        if (! $tenant && $row['tenant_national_id'] !== '') $tenant = PmTenant::query()->where('national_id', $row['tenant_national_id'])->first();
        $tenantCreated = ! $tenant;
        if (! $tenant) $tenant = PmTenant::query()->create([
            'name' => trim($row['tenant_name']), 'phone' => $row['tenant_phone'] ?: null,
            'email' => $row['tenant_email'] ?: null, 'national_id' => $row['tenant_national_id'] ?: null,
            'risk_level' => 'normal', 'agent_user_id' => $agentId,
        ]);
        $active = PmLease::query()->whereHas('units', fn ($q) => $q->where('property_units.id', $unit->id))->where('status', PmLease::STATUS_ACTIVE)->first();
        if ($active && (int) $active->pm_tenant_id !== (int) $tenant->id) throw new RuntimeException('unit already has an active lease for another tenant.');
        $arrears = (float) $row['opening_arrears'];
        if ($row['tenant_email'] !== '' && ! filter_var($row['tenant_email'], FILTER_VALIDATE_EMAIL)) throw new RuntimeException('tenant_email must be a valid email address.');
        if ($arrears > 0) {
            $asOf = \DateTimeImmutable::createFromFormat('!Y-m-d', $row['opening_arrears_as_of']);
            if (! $asOf || $asOf->format('Y-m-d') !== $row['opening_arrears_as_of']) throw new RuntimeException('opening_arrears_as_of must be a valid YYYY-MM-DD date when an opening arrears amount is supplied.');
        }
        if ($active && $arrears > 0 && (float) ($active->opening_arrears_manual_total ?? 0) > 0) throw new RuntimeException('lease already has an opening balance; reconcile it before importing another one.');
        $leaseData = [
            'pm_tenant_id' => $tenant->id, 'start_date' => $row['start_date'], 'end_date' => $row['end_date'],
            'monthly_rent' => (float) $row['monthly_rent'], 'deposit_amount' => (float) $row['deposit_amount'],
            'rent_due_day' => max(1, min(28, (int) ($row['rent_due_day'] ?: 1))), 'status' => PmLease::STATUS_ACTIVE,
            'opening_arrears' => $arrears > 0
                ? [['charge_type' => 'rent', 'specific_charge' => 'Opening arrears', 'period' => substr($row['opening_arrears_as_of'], 0, 7), 'amount' => number_format($arrears, 2, '.', '')]]
                : (array) ($active?->opening_arrears ?? []),
            'opening_arrears_manual_total' => $arrears > 0 ? $arrears : (float) ($active?->opening_arrears_manual_total ?? 0),
            'opening_arrears_as_of_date' => $arrears > 0 ? $row['opening_arrears_as_of'] : $active?->opening_arrears_as_of_date,
            'opening_arrears_note' => $row['notes'] ?: 'Agency cutover opening balance; no historical invoices generated.',
            'terms_summary' => $row['notes'] ?: null,
        ];
        $lease = $active ?: new PmLease();
        $lease->fill($leaseData)->save();
        if (! $active) $lease->units()->syncWithoutDetaching([$unit->id]);
        if ($arrears > 0 && Schema::hasColumn('pm_tenants', 'opening_arrears_amount')) {
            $tenant->opening_arrears_amount = round((float) PmLease::query()->where('pm_tenant_id', $tenant->id)->sum('opening_arrears_manual_total'), 2);
            if (Schema::hasColumn('pm_tenants', 'opening_arrears_as_of')) $tenant->opening_arrears_as_of = $row['opening_arrears_as_of'];
            if (Schema::hasColumn('pm_tenants', 'opening_arrears_status')) $tenant->opening_arrears_status = 'pending';
            if (Schema::hasColumn('pm_tenants', 'opening_arrears_notes')) $tenant->opening_arrears_notes = $row['notes'] ?: 'Agency cutover opening balances; no historical invoices generated.';
            $tenant->save();
        }
        $tenantCreated ? $summary['created']++ : $summary['updated']++;
    }

    private function property(string $code, int $agentId): Property
    {
        $property = Property::query()->where('agent_user_id', $agentId)->whereRaw('UPPER(code)=?', [strtoupper(trim($code))])->first();
        if (! $property) throw new RuntimeException('property_code was not found in this agency workspace.');
        return $property;
    }

    private function importWaterBaseline(array $row, int $agentId, array &$summary): void
    {
        $property = $this->property($row['property_code'], $agentId);
        $unit = PropertyUnit::query()->where('property_id', $property->id)->whereRaw('LOWER(label)=?', [Str::lower($row['unit_label'])])->first();
        if (! $unit) throw new RuntimeException('unit not found on the selected property.');
        if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $row['billing_month']) !== 1) throw new RuntimeException('billing_month must use YYYY-MM.');
        if (! is_numeric($row['reading']) || (float) $row['reading'] < 0) throw new RuntimeException('reading must be a non-negative meter value.');
        if (PmWaterReading::query()->where('property_unit_id', $unit->id)->where('billing_month', $row['billing_month'])->exists()) {
            throw new RuntimeException('a water reading already exists for this unit and billing month.');
        }
        $reading = round((float) $row['reading'], 3);
        app(WaterBillingService::class)->recordReading([
            'property_unit_id' => (int) $unit->id,
            'billing_month' => $row['billing_month'],
            'previous_reading' => $reading,
            'current_reading' => $reading,
            'rate_per_unit' => 0,
            'fixed_charge' => 0,
            'notes' => trim($row['notes']) ?: 'Opening water meter baseline imported at agency cutover.',
        ], null, true);
        if (trim($row['meter_number']) !== '') $unit->update(['water_meter' => trim($row['meter_number'])]);
        $summary['created']++;
    }
}
