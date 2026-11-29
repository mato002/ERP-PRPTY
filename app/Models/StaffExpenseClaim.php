<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffExpenseClaim extends Model
{
    protected $fillable = ['employee_id','agent_user_id','property_id','claim_number','category','title','description','expense_date','amount','currency','receipt_path','receipt_name','status','reviewed_by_user_id','reviewed_at','review_note','paid_by_user_id','paid_at','payment_reference'];
    protected function casts(): array { return ['expense_date' => 'date', 'paid_at' => 'date', 'reviewed_at' => 'datetime', 'amount' => 'decimal:2']; }
    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function property(): BelongsTo { return $this->belongsTo(Property::class); }
    public function reviewer(): BelongsTo { return $this->belongsTo(User::class, 'reviewed_by_user_id'); }
}
