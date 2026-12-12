<?php

namespace App\Models;

use App\Models\Concerns\AgentWorkspaceScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UtilityMeter extends Model
{
    protected $fillable = ['property_id', 'parent_meter_id', 'serial_number', 'utility_type', 'meter_type', 'status', 'rate_per_unit', 'fixed_charge', 'opening_reading', 'unit_of_measure', 'notes'];

    protected function casts(): array
    {
        return ['rate_per_unit' => 'decimal:2', 'fixed_charge' => 'decimal:2', 'opening_reading' => 'decimal:3'];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('agent_workspace', fn (Builder $query) => AgentWorkspaceScope::applyByProperty($query, 'utility_meters'));
    }

    public function property(): BelongsTo { return $this->belongsTo(Property::class); }
    public function parent(): BelongsTo { return $this->belongsTo(self::class, 'parent_meter_id'); }
    public function children(): HasMany { return $this->hasMany(self::class, 'parent_meter_id'); }
    public function assignments(): HasMany { return $this->hasMany(UtilityMeterAssignment::class); }
    public function readings(): HasMany { return $this->hasMany(UtilityMeterReading::class, 'utility_meter_id'); }
}
