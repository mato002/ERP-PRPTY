<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PmLeaseAmendment extends Model
{
    protected $fillable = ['pm_lease_id', 'rent_term_id', 'effective_date', 'amendment_type', 'before_data', 'after_data', 'reason', 'created_by'];

    protected function casts(): array
    {
        return ['effective_date' => 'date', 'before_data' => 'array', 'after_data' => 'array'];
    }

    public function lease(): BelongsTo { return $this->belongsTo(PmLease::class, 'pm_lease_id'); }
    public function rentTerm(): BelongsTo { return $this->belongsTo(PmLeaseRentTerm::class, 'rent_term_id'); }
}
