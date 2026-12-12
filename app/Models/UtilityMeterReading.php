<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UtilityMeterReading extends Model
{
    protected $fillable = ['utility_meter_id', 'reading_date', 'billing_month', 'reading', 'source', 'recorded_by', 'notes'];

    protected function casts(): array
    {
        return ['reading_date' => 'date', 'reading' => 'decimal:3'];
    }

    public function meter(): BelongsTo { return $this->belongsTo(UtilityMeter::class, 'utility_meter_id'); }
    public function recorder(): BelongsTo { return $this->belongsTo(User::class, 'recorded_by'); }
}
