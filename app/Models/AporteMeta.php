<?php

namespace App\Models;

use App\Traits\BelongsToOwner;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $owner_id
 * @property int $meta_id
 * @property int|null $movimiento_id
 * @property int $monto
 * @property Carbon $fecha
 * @property string|null $nota
 */
class AporteMeta extends Model
{
    use BelongsToOwner, HasFactory;

    protected $table = 'libro_diario_aportes';

    protected $fillable = [
        'owner_id',
        'meta_id',
        'movimiento_id',
        'monto',
        'fecha',
        'nota',
    ];

    protected function casts(): array
    {
        return [
            'monto' => 'integer',
            'fecha' => 'date',
        ];
    }

    public function meta(): BelongsTo
    {
        return $this->belongsTo(MetaFinanciera::class, 'meta_id');
    }

    public function movimiento(): BelongsTo
    {
        return $this->belongsTo(MovimientoFinanciero::class, 'movimiento_id');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeDelOwner(Builder $query, int $ownerId): Builder
    {
        return $query->where($query->qualifyColumn('owner_id'), $ownerId);
    }
}
