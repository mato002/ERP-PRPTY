<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffHrAuditEvent extends Model
{
    protected $fillable = ['employee_id','actor_user_id','agent_user_id','event_type','subject_type','subject_id','details'];
    protected function casts(): array { return ['details' => 'array']; }
    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function actor(): BelongsTo { return $this->belongsTo(User::class, 'actor_user_id'); }
}
