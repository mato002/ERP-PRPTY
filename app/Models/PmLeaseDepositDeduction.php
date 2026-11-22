<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PmLeaseDepositDeduction extends Model
{
    protected $fillable = ['lease_deposit_line_id', 'pm_lease_id', 'pm_invoice_id', 'pm_payment_id', 'source_movement_id', 'inspection_item', 'evidence_path', 'amount', 'category', 'description', 'incurred_on', 'status', 'created_by'];

    protected function casts(): array { return ['amount' => 'decimal:2', 'incurred_on' => 'date']; }
    public function lease(): BelongsTo { return $this->belongsTo(PmLease::class, 'pm_lease_id'); }
    public function depositLine(): BelongsTo { return $this->belongsTo(LeaseDepositLine::class, 'lease_deposit_line_id'); }
}
