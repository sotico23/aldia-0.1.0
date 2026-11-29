<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SubscriptionPaymentAttempt extends Model
{
    use HasFactory;

    protected $fillable = [
        'reference', 'business_id', 'payment_config_id', 'gateway', 'status',
        'amount', 'currency', 'plan_snapshot', 'provider_order_id',
        'provider_payment_id', 'subscription_id',
    ];

    protected function casts(): array
    {
        return ['plan_snapshot' => 'array', 'amount' => 'decimal:2'];
    }
}
