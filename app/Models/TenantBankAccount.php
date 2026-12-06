<?php

namespace App\Models;

use App\Traits\BelongsToOwner;
use Database\Factories\TenantBankAccountFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TenantBankAccount extends Model
{
    /** @use HasFactory<TenantBankAccountFactory> */
    use BelongsToOwner, HasFactory;

    protected $fillable = [
        'owner_id',
        'bank_name',
        'account_type',
        'account_number',
        'holder_name',
        'holder_rut',
        'email',
        'currency',
        'notes',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'bank_name' => $this->bank_name,
            'account_type' => $this->account_type,
            'account_number' => $this->account_number,
            'holder_name' => $this->holder_name,
            'holder_rut' => $this->holder_rut,
            'email' => $this->email,
            'currency' => $this->currency,
            'notes' => $this->notes,
        ];
    }
}
