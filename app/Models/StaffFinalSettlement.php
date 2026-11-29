<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StaffFinalSettlement extends Model
{
    protected $fillable = ['employee_id','agent_user_id','exit_date','salary_due','leave_encashment','notice_pay','other_pay','recoveries','status','created_by_user_id','approved_by_user_id','approved_at','accounting_payroll_line_id','notes'];
    protected function casts(): array { return ['exit_date' => 'date','salary_due' => 'decimal:2','leave_encashment' => 'decimal:2','notice_pay' => 'decimal:2','other_pay' => 'decimal:2','recoveries' => 'decimal:2','approved_at' => 'datetime']; }
    public function employee(): BelongsTo { return $this->belongsTo(Employee::class); }
    public function payrollLine(): BelongsTo { return $this->belongsTo(AccountingPayrollLine::class, 'accounting_payroll_line_id'); }
}
