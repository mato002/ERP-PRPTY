<?php

namespace App\Models;

use App\Models\Concerns\AgentWorkspaceScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UtilityMeterAssignment extends Model
{
    protected $fillable = ['property_unit_id', 'utility_meter_id', 'assigned_at', 'unassigned_at', 'opening_reading', 'closing_reading', 'status', 'notes'];

    protected function casts(): array
    {
        return ['assigned_at' => 'date', 'unassigned_at' => 'date', 'opening_reading' => 'decimal:3', 'closing_reading' => 'decimal:3'];
    }

    protected static function booted(): void
    {
        static::addGlobalScope('agent_workspace', fn (Builder $query) => AgentWorkspaceScope::applyByPropertyUnit($query, 'utility_meter_assignments'));
    }

    public function meter(): BelongsTo { return $this->belongsTo(UtilityMeter::class, 'utility_meter_id'); }
    public function unit(): BelongsTo { return $this->belongsTo(PropertyUnit::class, 'property_unit_id'); }
}
