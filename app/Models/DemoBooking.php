<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DemoBooking extends Model
{
    protected $fillable = [
        'name', 'email', 'phone', 'message', 'starts_at', 'ends_at', 'timezone',
        'google_event_id', 'meet_url', 'status',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
        ];
    }
}
