<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;

class SubscriptionPackage extends Model
{
    protected $fillable = [
        'name',
        'description',
        'min_units',
        'max_units',
        'included_units',
        'included_staff_users',
        'monthly_price_ksh',
        'annual_price_ksh',
        'extra_unit_price_ksh',
        'is_active',
        'sort_order',
        'features',
        'workspace_mode',
    ];

    protected function casts(): array
    {
        return [
            'monthly_price_ksh' => 'decimal:2',
            'annual_price_ksh' => 'decimal:2',
            'extra_unit_price_ksh' => 'decimal:2',
            'is_active' => 'boolean',
            'features' => 'array',
        ];
    }

    public function agentSubscriptions(): HasMany
    {
        return $this->hasMany(AgentSubscription::class);
    }

    public function isListingsOnly(): bool
    {
        return (string) ($this->workspace_mode ?? 'management') === 'listings_only';
    }

    public function getFormattedMonthlyPriceAttribute(): string
    {
        return 'KSH ' . number_format($this->monthly_price_ksh, 2);
    }

    public function getFormattedAnnualPriceAttribute(): ?string
    {
        return $this->annual_price_ksh ? 'KSH ' . number_format($this->annual_price_ksh, 2) : null;
    }

    public function getUnitRangeAttribute(): string
    {
        if ($this->max_units === null) {
            return "Unlimited ({$this->min_units}+ units)";
        }
        
        return "{$this->min_units} - {$this->max_units} units";
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('min_units')->orderBy('sort_order')->orderBy('id');
    }

    public static function getPackageForUnits(int $unitCount): ?self
    {
        $query = static::active();
        if (Schema::hasColumn('subscription_packages', 'workspace_mode')) {
            $query->where(function ($mode): void {
                $mode->whereNull('workspace_mode')->orWhere('workspace_mode', 'management');
            });
        }
        return $query
            ->where('min_units', '<=', $unitCount)
            ->where(function ($query) use ($unitCount) {
                $query->whereNull('max_units')
                    ->orWhere('max_units', '>=', $unitCount);
            })
            ->first();
    }
}
