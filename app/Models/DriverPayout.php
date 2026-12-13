<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DriverPayout extends Model
{
    public const Pending = 'pending';

    public const Paid = 'paid';

    public const Rejected = 'rejected';

    protected $fillable = [
        'user_id', 'owner_id', 'driver_name', 'freelancer', 'amount', 'status',
        'method', 'request_key', 'resolved_by', 'resolved_at', 'note',
    ];

    protected function casts(): array
    {
        return [
            'freelancer' => 'boolean',
            'method' => 'encrypted:array',
            'amount' => 'integer',
            'resolved_at' => 'datetime',
        ];
    }
}
