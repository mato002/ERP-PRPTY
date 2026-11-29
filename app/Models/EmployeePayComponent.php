<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeePayComponent extends Model
{
    protected $fillable = ['employee_id','property_id','label','component_type','frequency','amount','taxable','effective_from','effective_to','is_active','notes','created_by_user_id'];
    protected function casts(): array { return ['amount' => 'decimal:2', 'taxable' => 'boolean', 'is_active' => 'boolean', 'effective_from' => 'date', 'effective_to' => 'date']; }
    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function property(): BelongsTo { return $this->belongsTo(Property::class); }
}
