<?php

namespace App\Support\Property;

use App\Models\PmLease;
use App\Models\ExpenseDefinition;
use App\Models\PropertyPortalSetting;
use App\Services\Property\PropertyMoney;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Facades\Schema;

final class LeaseStandingCharges
{
    /**
     * Recurring non-rent charges configured on a lease (utilities, service charge, etc.).
     *
     * @return list<array{type: string, type_label: string, amount: float}>
     */
    public static function lines(PmLease $lease): array
    {
        $lines = [];
        foreach (is_array($lease->utility_expenses) ? $lease->utility_expenses : [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $type = trim((string) ($row['type'] ?? ''));
            $amount = self::resolveFixedRowAmount($lease, $row, $type);
            if ($type === '' || $amount <= 0) {
                continue;
            }
            $lines[] = [
                'type' => $type,
                'type_label' => self::typeLabel($type).self::maintenanceDetail($row, $amount),
                'amount' => $amount,
            ];
        }

        if ($lines !== []) {
            return $lines;
        }

        $amount = (float) ($lease->utility_expense_amount ?? 0);
        if ($amount <= 0) {
            return [];
        }

        $type = trim((string) ($lease->utility_expense_type ?? ''));
        if ($type !== '' && self::isMeteredForLease($lease, $type)) {
            return [];
        }

        return [[
            'type' => $type !== '' ? $type : 'other',
            'type_label' => self::typeLabel($type !== '' ? $type : 'other'),
            'amount' => $amount,
        ]];
    }

    /** @return list<array{type: string, type_label: string, rate_per_unit: float}> */
    public static function meteredLines(PmLease $lease): array
    {
        $lines = [];
        foreach (is_array($lease->utility_expenses) ? $lease->utility_expenses : [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $type = trim((string) ($row['type'] ?? ''));
            if ($type === '' || ! self::isMeteredRow($lease, $row, $type)) {
                continue;
            }
            $rate = self::numericAmount($row['rate_per_unit'] ?? null);
            if ($rate <= 0.009) {
                $rate = self::numericAmount($row['amount'] ?? null);
            }
            if ($rate > 0.009) {
                $lines[] = ['type' => $type, 'type_label' => self::typeLabel($type), 'rate_per_unit' => $rate];
            }
        }

        if ($lines === [] && (float) ($lease->utility_expense_amount ?? 0) > 0.009) {
            $type = trim((string) ($lease->utility_expense_type ?? '')) ?: 'other';
            if (self::isMeteredForLease($lease, $type)) {
                $lines[] = [
                    'type' => $type,
                    'type_label' => self::typeLabel($type),
                    'rate_per_unit' => (float) $lease->utility_expense_amount,
                ];
            }
        }

        return $lines;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private static function maintenanceDetail(array $row, float $amount): string
    {
        $maintenance = is_numeric($row['maintenance_fee'] ?? null) ? (float) $row['maintenance_fee'] : 0.0;
        if ($maintenance <= 0.009) {
            return '';
        }

        $water = is_numeric($row['water_amount'] ?? null)
            ? (float) $row['water_amount']
            : max(0.0, $amount - $maintenance);

        return ' ('.number_format($water, 2).' + '.number_format($maintenance, 2).' maintenance)';
    }

    public static function typeLabel(string $type): string
    {
        $type = trim($type);
        if ($type === '') {
            return '';
        }

        return ucwords(str_replace('_', ' ', $type));
    }

    public static function directoryCell(?PmLease $lease): HtmlString|string
    {
        if (! $lease) {
            return '—';
        }

        $lines = self::lines($lease);
        $metered = self::meteredLines($lease);
        if ($lines === [] && $metered === []) {
            return '—';
        }

        $formatted = array_map(
            fn (array $line): string => $line['type_label'].': '.PropertyMoney::kes($line['amount']),
            $lines,
        );
        foreach ($metered as $line) {
            $formatted[] = $line['type_label'].': Metered @ '.PropertyMoney::kes($line['rate_per_unit']).'/m³';
        }

        return new HtmlString(implode('<br>', array_map(static fn (string $line): string => e($line), $formatted)));
    }

    public static function exportText(?PmLease $lease): string
    {
        if (! $lease) {
            return '';
        }

        $lines = self::lines($lease);
        $metered = self::meteredLines($lease);
        if ($lines === [] && $metered === []) {
            return '';
        }

        $formatted = array_map(
            fn (array $line): string => $line['type_label'].' '.PropertyMoney::kes($line['amount']),
            $lines,
        );
        foreach ($metered as $line) {
            $formatted[] = $line['type_label'].' metered at '.PropertyMoney::kes($line['rate_per_unit']).'/m³';
        }

        return implode('; ', $formatted);
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private static function resolveFixedRowAmount(PmLease $lease, array $row, string $type): float
    {
        $fixed = self::numericAmount($row['fixed_charge'] ?? $row['fixed'] ?? null);
        if ($fixed > 0.009) {
            return $fixed;
        }

        return self::isMeteredRow($lease, $row, $type) ? 0.0 : self::numericAmount($row['amount'] ?? null);
    }

    /** @param array<string,mixed> $row */
    private static function isMeteredRow(PmLease $lease, array $row, string $type): bool
    {
        $mode = strtolower(trim((string) ($row['billing_mode'] ?? $row['amount_mode'] ?? '')));
        if (in_array($mode, ['metered', 'variable', 'per_unit', 'rate_per_unit'], true)) {
            return true;
        }
        if (in_array($mode, ['fixed', 'flat_charge', 'flat'], true)) {
            return false;
        }
        if (self::numericAmount($row['rate_per_unit'] ?? null) > 0.009) {
            return true;
        }

        return self::isMeteredForLease($lease, $type);
    }

    private static function isMeteredForLease(PmLease $lease, string $type): bool
    {
        $unit = $lease->units->first();
        $propertyId = (int) ($unit?->property_id ?? 0);
        if ($propertyId <= 0) {
            return false;
        }
        static $cache = [];
        $normalizedType = strtolower(trim($type));
        $cacheKey = $propertyId.'|'.$normalizedType;
        if (array_key_exists($cacheKey, $cache)) {
            return $cache[$cacheKey];
        }

        if (Schema::hasTable('expense_definitions')) {
            $definition = ExpenseDefinition::query()
                ->where('property_id', $propertyId)
                ->where('is_active', true)
                ->whereRaw('LOWER(charge_key) = ?', [$normalizedType])
                ->orderByRaw('property_unit_id IS NULL')
                ->orderByDesc('property_unit_id')
                ->first();
            if ($definition) {
                return $cache[$cacheKey] = $definition->amount_mode === ExpenseDefinition::MODE_RATE_PER_UNIT;
            }
        }

        $templates = json_decode((string) PropertyPortalSetting::getValue('utility_property_charge_templates_json', '{}'), true);
        foreach (is_array($templates[$propertyId] ?? null) ? $templates[$propertyId] : [] as $template) {
            if (! is_array($template) || strtolower(trim((string) ($template['charge_type'] ?? ''))) !== $normalizedType) {
                continue;
            }
            $mode = strtolower(trim((string) ($template['billing_mode'] ?? $template['amount_mode'] ?? '')));
            $rate = self::numericAmount($template['rate_per_unit'] ?? null);
            $fixed = self::numericAmount($template['fixed_charge'] ?? null);
            return $cache[$cacheKey] = in_array($mode, ['metered', 'variable', 'per_unit', 'rate_per_unit'], true)
                || ($rate > 0.009 && $fixed <= 0.009);
        }

        return $cache[$cacheKey] = false;
    }

    private static function numericAmount(mixed $value): float
    {
        return is_numeric($value) ? max(0.0, (float) $value) : 0.0;
    }
}
