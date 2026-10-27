<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PmLeaseRentTerm extends Model
{
    protected $table = 'pm_lease_rent_terms';

    protected $fillable = ['pm_lease_id', 'effective_from', 'effective_to', 'monthly_rent', 'discount_amount', 'discount_percent', 'escalation_percent', 'escalation_interval_months', 'label', 'notes', 'created_by'];

    protected function casts(): array
    {
        return ['effective_from' => 'date', 'effective_to' => 'date', 'monthly_rent' => 'decimal:2', 'discount_amount' => 'decimal:2', 'discount_percent' => 'decimal:3', 'escalation_percent' => 'decimal:3', 'escalation_interval_months' => 'integer'];
    }

    public function lease(): BelongsTo
    {
        return $this->belongsTo(PmLease::class, 'pm_lease_id');
    }
}
