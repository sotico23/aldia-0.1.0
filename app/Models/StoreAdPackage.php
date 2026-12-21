<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StoreAdPackage extends Model
{
    protected $fillable = ['days', 'price', 'is_active'];

    protected function casts(): array
    {
        return [
            'days' => 'integer',
            'price' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
