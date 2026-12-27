<?php

namespace App\Models;

use App\Enums\LibroDiario\PrioridadMeta;
use App\Traits\BelongsToOwner;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $owner_id
 * @property string $nombre
 * @property int $monto_objetivo
 * @property Carbon $fecha_limite
 * @property PrioridadMeta $prioridad
 * @property string|null $categoria
 */
class MetaFinanciera extends Model
{
    use BelongsToOwner, HasFactory;

    protected $table = 'libro_diario_metas';

    protected $fillable = [
        'owner_id',
        'nombre',
        'monto_objetivo',
        'fecha_limite',
        'prioridad',
        'categoria',
    ];

    protected function casts(): array
    {
        return [
            'monto_objetivo' => 'integer',
            'fecha_limite' => 'date',
            'prioridad' => PrioridadMeta::class,
        ];
    }

    public function aportes(): HasMany
    {
        return $this->hasMany(AporteMeta::class, 'meta_id');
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
