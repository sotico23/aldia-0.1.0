<?php

namespace App\Models;

use App\Traits\BelongsToOwner;
use Database\Factories\TenantCryptoWalletFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TenantCryptoWallet extends Model
{
    /** @use HasFactory<TenantCryptoWalletFactory> */
    use BelongsToOwner, HasFactory;

    protected $fillable = [
        'owner_id',
        'wallet_name',
        'currency',
        'network',
        'address',
        'pay_id',
        'holder_label',
        'qr_path',
        'notes',
        'is_binance_pay',
        'is_active',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_binance_pay' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function qrUrl(): ?string
    {
        if (! $this->qr_path) {
            return null;
        }

        if (filter_var($this->qr_path, FILTER_VALIDATE_URL)) {
            return $this->qr_path;
        }

        return asset('storage/'.ltrim($this->qr_path, '/'));
    }

    /**
     * @return array<string, mixed>
     */
    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'wallet_name' => $this->wallet_name,
            'currency' => $this->currency,
            'network' => $this->network,
            'address' => $this->address,
            'pay_id' => $this->pay_id,
            'holder_label' => $this->holder_label,
            'qr_url' => $this->qrUrl(),
            'notes' => $this->notes,
            'is_binance_pay' => (bool) $this->is_binance_pay,
        ];
    }
}
