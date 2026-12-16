<?php

namespace App\Models;

use App\Scopes\OwnerScope;
use App\Traits\BelongsToOwner;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

class Venta extends Model
{
    public const ESTADOS_PARA_ENTREGA = ['pendiente', 'pagada', 'confirmado'];

    use BelongsToOwner, HasFactory;

    protected $appends = ['numero_factura'];

    protected $fillable = [
        'numero',
        'pedido_marketplace_id',
        'owner_id',
        'cliente_id',
        'almacen_id',
        'user_id',
        'appointment_id',
        'fecha',
        'subtotal',
        'iva',
        'total',
        'metodo_pago',
        'tipo_documento',
        'empleado_id',
        'es_pos',
        'estado',
        'notas',
        'incluye_iva',
        'has_delivery',
        'dispatch_mode',
        'delivery_rate_id',
        'delivery_cost',
        'delivery_distance_km',
        'delivery_recipient_name',
        'delivery_phone',
        'delivery_address',
        'delivery_commune',
        'tipo_descuento',
        'valor_descuento',
        'monto_descuento',
        'folio',
        'tipo_dte',
        'descuento',
        'cupon_id',
        'monto_descuento_cupon',
        'currency',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Pedido de Marketplace/POS móvil originario de esta venta.
     *
     * Las ventas creadas desde un pedido no tenían una FK, así que se localiza
     * por el número registrado en las notas, por el número de venta o por la
     * entrega asociada. Sirve para recuperar destinatario y dirección originales.
     */
    public function pedidoOrigen(): ?Pedido
    {
        if (! $this->relationLoaded('pedidoOrigenResuelto')) {
            static::cargarPedidosOrigen([$this]);
        }

        return $this->getRelation('pedidoOrigenResuelto');
    }

    /** @param iterable<Venta> $ventas */
    public static function cargarPedidosOrigen(iterable $ventas): void
    {
        foreach (collect($ventas)->groupBy('owner_id') as $ownerId => $grupo) {
            (new Collection($grupo->all()))->loadMissing('entrega');
            $numeros = $grupo->mapWithKeys(fn (self $venta): array => [$venta->id => $venta->numeroPedidoOrigen()]);
            $ids = $grupo->map(fn (self $venta) => $venta->pedido_marketplace_id ?: $venta->entrega?->pedido_id)->filter()->unique();
            $pedidos = Pedido::withoutGlobalScope(OwnerScope::class)->where('owner_id', $ownerId)
                ->with('entrega')
                ->where(fn (Builder $query) => $query->whereIn('id', $ids)->orWhereIn('numero_pedido', $numeros->filter()->unique()))
                ->get();
            $porId = $pedidos->keyBy('id');
            $porNumero = $pedidos->keyBy('numero_pedido');

            foreach ($grupo as $venta) {
                $pedido = $porId->get($venta->pedido_marketplace_id)
                    ?? $porNumero->get($numeros->get($venta->id))
                    ?? $porId->get($venta->entrega?->pedido_id);
                $venta->setRelation('pedidoOrigenResuelto', $pedido);
            }
        }
    }

    private function numeroPedidoOrigen(): ?string
    {
        if (preg_match('/#(PED-[A-Za-z0-9-]+)/', (string) $this->notas, $matches)) {
            return $matches[1];
        }

        $numero = (string) $this->numero;

        return match (true) {
            str_starts_with($numero, 'VMT-') => 'PED-'.substr($numero, 4),
            str_starts_with($numero, 'V-PED-') => substr($numero, 2),
            str_starts_with($numero, 'PED-') => $numero,
            default => null,
        };
    }

    public function repartoRegistrado(): bool
    {
        $pedido = $this->pedidoOrigen();

        return $this->entrega !== null || $pedido?->entrega !== null || ($pedido?->repartoRegistrado() ?? false);
    }

    /**
     * Limita la consulta a ventas registradas desde el terminal POS.
     */
    public function scopePos(Builder $query): Builder
    {
        return $query->where('es_pos', true);
    }

    /**
     * Excluye ventas anuladas o canceladas de los totales operativos.
     */
    public function scopeVigentes(Builder $query): Builder
    {
        return $query->whereNotIn('estado', ['anulada', 'cancelada']);
    }

    /**
     * Limita la consulta a las ventas de un cajero específico.
     */
    public function scopeDelCajero(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    /**
     * Filtra las ventas por un rango de fechas inclusivo.
     */
    public function scopeEntreFechas(Builder $query, Carbon|string $desde, Carbon|string $hasta): Builder
    {
        $fechaDesde = $desde instanceof Carbon ? $desde->toDateString() : $desde;
        $fechaHasta = $hasta instanceof Carbon ? $hasta->toDateString() : $hasta;

        return $query
            ->whereDate('fecha', '>=', $fechaDesde)
            ->whereDate('fecha', '<=', $fechaHasta);
    }

    /**
     * Filtra por tipo de documento tributario.
     */
    public function scopeTipoDocumento(Builder $query, string $tipoDocumento): Builder
    {
        return $query->where('tipo_documento', $tipoDocumento);
    }

    /**
     * Filtra por uno o más métodos de pago.
     *
     * @param  array<int, string>  $metodosPago
     */
    public function scopeMetodosPago(Builder $query, array $metodosPago): Builder
    {
        return $query->whereIn('metodo_pago', $metodosPago);
    }

    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'subtotal' => 'decimal:2',
            'iva' => 'decimal:2',
            'tipo_dte' => 'string',
            'total' => 'decimal:2',
            'incluye_iva' => 'boolean',
            'has_delivery' => 'boolean',
            'delivery_cost' => 'decimal:2',
            'delivery_distance_km' => 'decimal:2',
            'valor_descuento' => 'decimal:2',
            'monto_descuento' => 'decimal:2',
            'descuento' => 'decimal:2',
            'monto_descuento_cupon' => 'decimal:2',
        ];
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'empleado_id');
    }

    public function detalleVentas(): HasMany
    {
        return $this->hasMany(DetalleVenta::class);
    }

    public function almacen(): BelongsTo
    {
        return $this->belongsTo(Almacen::class);
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function entrega(): HasOne
    {
        return $this->hasOne(Entrega::class);
    }

    public function deliveryRate(): BelongsTo
    {
        return $this->belongsTo(DeliveryRate::class);
    }

    public function cupon(): BelongsTo
    {
        return $this->belongsTo(Cupon::class);
    }

    /**
     * Movimientos financieros (ledger) derivados de esta venta, por ejemplo la
     * comisión del cajero que cerró la venta o la reversa por anulación.
     */
    public function walletTransactions(): MorphMany
    {
        return $this->morphMany(WalletTransaction::class, 'reference');
    }

    /**
     * Relación polimórfica inversa hacia el movimiento de billetera.
     */
    public function walletTransaction(): MorphTo
    {
        return $this->morphTo('reference');
    }

    public function almacenes(): BelongsToMany
    {
        return $this->belongsToMany(Almacen::class, 'venta_almacenes')
            ->withPivot('cantidad_descontada')
            ->withTimestamps();
    }

    /**
     * Get items grouped for display in tickets/invoices
     * Groups recargas with their envases and return info
     */
    public function getItemsForTicket(): array
    {
        $items = $this->detalleVentas()->with('producto')->get();
        $grouped = [];

        foreach ($items as $item) {
            $producto = $item->producto;
            if (! $producto) {
                continue;
            }

            // Check if this is a recarga with returnable container
            if ($producto->envase_retornable && $producto->envase_producto_id) {
                // Find the corresponding envase item (physical cylinder delivered)
                $envaseItem = $items->first(fn ($i) => $i->producto_id === $producto->envase_producto_id);

                $grouped[] = [
                    'tipo' => 'recarga',
                    'item' => $item,
                    'producto' => $producto,
                    'envase_item' => $envaseItem,
                    'cantidad_retornada' => $item->cantidad_retornada ?? 0,
                ];
            } elseif ($producto->esEnvase()) {
                // This is a standalone envase sale (not part of a recarga)
                // Check if it's already shown as part of a recarga
                $yaAgrupado = collect($grouped)->contains(fn ($g) => $g['envase_item'] && $g['envase_item']->id === $item->id);
                if (! $yaAgrupado) {
                    $grouped[] = [
                        'tipo' => 'envase_solo',
                        'item' => $item,
                        'producto' => $producto,
                    ];
                }
            } else {
                // Regular product
                $grouped[] = [
                    'tipo' => 'normal',
                    'item' => $item,
                    'producto' => $producto,
                ];
            }
        }

        return $grouped;
    }

    protected function numeroFactura(): Attribute
    {
        return Attribute::make(
            get: function (): ?string {
                if (filled($this->numero)) {
                    return $this->numero;
                }

                return preg_match('/^Generado automáticamente desde Pedido #(PED-[A-Za-z0-9-]+)$/u', (string) $this->notas, $matches)
                    ? 'V-'.$matches[1].'-'.$this->id
                    : $this->numero;
            },
        );
    }

    public function egresosMarketplace(): HasMany
    {
        return $this->hasMany(InventoryMovement::class)
            ->withoutGlobalScope('hierarchy')->where('type', 'EGRESO');
    }
}
