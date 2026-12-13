<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class DriverPaymentMethod extends Model
{
    use SoftDeletes;

    protected $fillable = ['user_id', 'type', 'label', 'details'];

    protected function casts(): array
    {
        return ['details' => 'encrypted:array'];
    }
}
