<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlatformTestimonial extends Model
{
    protected $fillable = [
        'name', 'role', 'company', 'portfolio_units', 'quote', 'email',
        'consent_to_publish', 'status', 'sort_order', 'logo_path',
    ];

    protected function casts(): array
    {
        return [
            'consent_to_publish' => 'boolean',
            'portfolio_units' => 'integer',
            'sort_order' => 'integer',
        ];
    }
}
