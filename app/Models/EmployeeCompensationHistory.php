<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Models\User;

class EmployeeCompensationHistory extends Model
{
    protected $fillable = ['employee_id','changed_by_user_id','effective_from','pay_basis','pay_rate','pay_frequency','reason'];
    protected function casts(): array { return ['effective_from' => 'date', 'pay_rate' => 'decimal:2']; }
    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function changedBy(): BelongsTo { return $this->belongsTo(User::class, 'changed_by_user_id'); }
}
