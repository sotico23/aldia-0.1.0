<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Catálogo global y anónimo de referencias de SKU/EAN.
 *
 * Solo almacena datos maestros básicos y sanitizados. Nunca guarda precios,
 * stock, márgenes ni el nombre de la empresa que originó la referencia.
 */
class SkuCatalogReference extends Model
{
    protected $table = 'sku_catalog_references';

    protected $fillable = [
        'codigo_normalizado',
        'codigo',
        'nombre',
        'marca',
        'presentacion',
        'categoria_sugerida',
        'descripcion',
    ];
}
