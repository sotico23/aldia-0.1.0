<?php

namespace App\Models;

use App\Enums\LibroDiario\EstadoMovimiento;
use App\Enums\LibroDiario\TipoMovimiento;
use App\Traits\BelongsToOwner;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $owner_id
 * @property TipoMovimiento $tipo
 * @property int $monto
 * @property Carbon $fecha
 * @property string $categoria
 * @property string|null $metodo_pago
 * @property string|null $referencia
 * @property string|null $nota
 * @property EstadoMovimiento $estado
 */
class MovimientoFinanciero extends Model
{
    use BelongsToOwner, HasFactory;

    protected $table = 'libro_diario_movimientos';

    protected $fillable = [
        'owner_id',
        'tipo',
        'monto',
        'fecha',
        'categoria',
        'metodo_pago',
        'referencia',
        'nota',
        'estado',
    ];

    protected function casts(): array
    {
        return [
            'tipo' => TipoMovimiento::class,
            'estado' => EstadoMovimiento::class,
            'monto' => 'integer',
            'fecha' => 'date',
        ];
    }

    public function aporte(): HasOne
    {
        return $this->hasOne(AporteMeta::class, 'movimiento_id');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeDelOwner(Builder $query, int $ownerId): Builder
    {
        return $query->where($query->qualifyColumn('owner_id'), $ownerId);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeConfirmados(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('estado'), EstadoMovimiento::Confirmado->value);
    }
}
