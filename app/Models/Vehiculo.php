<?php

namespace App\Models;

use App\Traits\BelongsToOwner;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Vehiculo extends Model
{
    use BelongsToOwner, HasFactory;

    protected $table = 'vehiculos';

    protected $fillable = [
        'owner_id',
        'placa', 'imei', 'marca', 'modelo', 'tipo', 'año', 'color',
        'lat', 'lng', 'velocidad', 'ultima_actualizacion',
        'estado', 'kilometraje', 'capacidad_carga', 'notas', 'fotos',
    ];

    protected function casts(): array
    {
        return [
            'kilometraje' => 'decimal:2',
            'capacidad_carga' => 'decimal:2',
            'año' => 'integer',
            'lat' => 'float',
            'lng' => 'float',
            'velocidad' => 'integer',
            'ultima_actualizacion' => 'datetime',
            'fotos' => 'array',
        ];
    }

    public function conductor(): HasOne
    {
        return $this->hasOne(Conductor::class);
    }

    public function repartidor(): HasOne
    {
        return $this->hasOne(Repartidor::class);
    }
}
