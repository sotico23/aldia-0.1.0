<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class SubscriptionCoupon extends Model
{
    /** @use HasFactory<\Database\Factories\SubscriptionCouponFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = ['code', 'days', 'active'];

    protected function casts(): array
    {
        return ['days' => 'integer', 'active' => 'boolean'];
    }

    public function businesses(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'subscription_coupon_redemptions', 'subscription_coupon_id', 'business_id')
            ->withPivot('days')
            ->withTimestamps();
    }
}
