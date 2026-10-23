<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgentSubscriptionCheckout extends Model
{
    protected $fillable = ['user_id', 'subscription_package_id', 'billing_term', 'payment_method', 'amount', 'units_count', 'phone', 'status', 'checkout_request_id', 'paystack_reference', 'merchant_request_id', 'mpesa_receipt', 'meta', 'paid_at'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'meta' => 'array', 'paid_at' => 'datetime'];
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function package(): BelongsTo { return $this->belongsTo(SubscriptionPackage::class, 'subscription_package_id'); }
}
