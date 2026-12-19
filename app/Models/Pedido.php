<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use App\Scopes\OwnerScope;
use App\Services\DeliveryStoreService;
use App\Traits\BelongsToOwner;
use App\Traits\LogsPaymentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Pedido extends Model
{
    use BelongsToOwner;
    use HasFactory;
    use LogsPaymentStatus;

    // Modalidades de despacho
    const DISPATCH_INTERNAL = 'internal';

    const DISPATCH_MARKETPLACE = 'marketplace';

    protected $fillable = [
        'owner_id',
        'business_id',
        'user_id',
        'public_profile_id',
        'cliente_id',
        'numero_pedido',
        'estado',
        'dispatch_mode',
        'delivery_type',
        'subtotal',
        'impuesto',
        'total',
        'costo_envio',
        'ganancia_repartidor',
        'notas',
        'nombre_cliente',
        'telefono_cliente',
        'direccion_cliente',
        'destino_lat',
        'destino_lng',
        'distancia_km',
        'pool_reenvios',
        'pool_entrada_at',
        'pool_bloqueado',
        'pool_visible_at',
        'hora_aceptado',
        'hora_recogido',
        'hora_entregado',
        'delivery_photo_path',
        'repartidor_id',
        'metodo_pago',
        'fecha_confirmacion',
        'fecha_entrega',
        'payment_id',
        'payment_status',
        'payment_data',
        'erp_synced_at',
        'currency',
    ];

    protected $hidden = ['marketplace_return_nonce_hash'];

    protected function casts(): array
    {
        return [
            'estado' => 'string',
            'payment_status' => PaymentStatus::class,
            'subtotal' => 'decimal:2',
            'impuesto' => 'decimal:2',
            'total' => 'decimal:2',
            'costo_envio' => 'decimal:2',
            'ganancia_repartidor' => 'decimal:2',
            'fecha_confirmacion' => 'datetime',
            'fecha_entrega' => 'datetime',
            'erp_synced_at' => 'datetime',
            'payment_data' => 'array',
            'destino_lat' => 'float',
            'destino_lng' => 'float',
            'distancia_km' => 'decimal:2',
            'pool_reenvios' => 'integer',
            'pool_entrada_at' => 'datetime',
            'pool_bloqueado' => 'boolean',
            'pool_visible_at' => 'datetime',
            'hora_aceptado' => 'datetime',
            'hora_recogido' => 'datetime',
            'hora_entregado' => 'datetime',
        ];
    }

    public static function generarNumeroPedido(): string
    {
        do {
            $numero = 'PED-'.date('Ymd').'-'.Str::random(5);
        } while (self::withoutGlobalScope(OwnerScope::class)->where('numero_pedido', $numero)->exists());

        return strtoupper($numero);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function publicProfile(): BelongsTo
    {
        return $this->belongsTo(PublicProfile::class);
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cliente_id');
    }

    public function pickupStore(): BelongsTo
    {
        return $this->belongsTo(PublicProfile::class, 'public_profile_id')->withoutGlobalScope(OwnerScope::class);
    }

    public function ownerStore(): HasOne
    {
        return $this->hasOne(PublicProfile::class, 'user_id', 'owner_id')->withoutGlobalScope(OwnerScope::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PedidoItem::class);
    }

    public function numeroVentaMarketplace(): string
    {
        return str_starts_with($this->numero_pedido, 'PED-')
            ? 'VMT-'.substr($this->numero_pedido, 4)
            : 'VMT-'.$this->numero_pedido;
    }

    public function ventaMarketplaceRegistrada(): ?Venta
    {
        $ownerId = $this->pickupStore?->owner_id ?? $this->owner_id;

        return Venta::withoutGlobalScope(OwnerScope::class)
            ->where('owner_id', $ownerId)
            ->where(function ($query): void {
                $query->where('pedido_marketplace_id', $this->id)
                    ->orWhereIn('numero', [$this->numeroVentaMarketplace(), 'V-'.$this->numero_pedido])
                    ->orWhere('notas', 'Generado automáticamente desde Pedido #'.$this->numero_pedido);
            })
            ->orderByRaw('CASE WHEN pedido_marketplace_id = ? THEN 0 WHEN numero = ? THEN 1 ELSE 2 END', [$this->id, $this->numeroVentaMarketplace()])
            ->oldest('id')
            ->first();
    }

    public function conversacion(): HasOne
    {
        return $this->hasOne(Conversacion::class);
    }

    public function ensureOrderConversation(): ?Conversacion
    {
        if (! $this->cliente_id || ! $this->user_id || ! $this->public_profile_id) {
            return null;
        }

        return $this->conversacion()->first() ?? DB::transaction(function (): Conversacion {
            $pedido = self::withoutGlobalScope(OwnerScope::class)->lockForUpdate()->findOrFail($this->id);

            return $pedido->conversacion()->firstOrCreate([], [
                'owner_id' => $pedido->owner_id,
                'public_profile_id' => $pedido->public_profile_id,
                'comprador_id' => $pedido->cliente_id,
                'vendedor_id' => $pedido->user_id,
                'titulo' => "Pedido #{$pedido->numero_pedido}",
            ]);
        });
    }

    public function entrega(): HasOne
    {
        return $this->hasOne(Entrega::class);
    }

    public function poolAlertKey(): string
    {
        return 'pool:'.$this->id.':'.($this->pool_entrada_at?->format('U.u') ?? '0').':'.($this->pool_reenvios ?? 0);
    }

    public function assignmentAlertKey(): string
    {
        return 'assigned:'.$this->id.':'.($this->repartidor_id ?? 0).':'.($this->hora_aceptado?->format('U.u') ?? '0');
    }

    public function repartidor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'repartidor_id');
    }

    /**
     * Pedidos listos para entrar en el pool de reparto del tenant.
     */
    public function repartoRegistrado(): bool
    {
        return $this->repartidor_id !== null || $this->hora_aceptado !== null
            || in_array($this->estado, ['enviado', 'entregado'], true)
            || (! $this->pool_bloqueado && ($this->estado === 'preparando'
                || ($this->estado === 'pendiente' && $this->pool_entrada_at !== null)));
    }

    public function scopeDisponibleEnPool($query): void
    {
        $query->whereIn('estado', ['preparando', 'pendiente'])
            ->whereNull('repartidor_id')
            ->whereNull('hora_aceptado')
            ->where('pool_bloqueado', false)
            ->where(function ($query) {
                $query->whereNull('pool_visible_at')
                    ->orWhere('pool_visible_at', '<=', now());
            });
    }

    public function scopeOfertaLibre(Builder $query): void
    {
        $query->whereHas('entrega', fn ($delivery) => $delivery
            ->withoutGlobalScope(OwnerScope::class)
            ->whereColumn('entregas.owner_id', 'pedidos.owner_id')
            ->where('estado_asignacion', 'libre')
            ->where('estado', 'pendiente')
            ->whereNull('repartidor_id')
            ->whereNull('conductor_id'));
    }

    public function scopePoolPara(Builder $query, Repartidor $driver): void
    {
        $query->disponibleEnPool()->visibleParaRepartidor($driver);
    }

    public function scopeVisibleParaRepartidor(Builder $query, Repartidor $driver): void
    {
        $query->where(fn (Builder $visible) => $visible
            ->where('owner_id', $driver->owner_id)
            ->when($driver->isFreelancer(), fn (Builder $q) => $q->orWhere('dispatch_mode', self::DISPATCH_MARKETPLACE))
            ->orWhere(fn (Builder $published) => $published->whereNotNull('pool_entrada_at')->ofertaLibre()));
    }

    public function distanciaPool(Repartidor $driver): ?float
    {
        if ($this->destino_lat !== null && $this->destino_lng !== null) {
            return $driver->distanciaA($this->destino_lat, $this->destino_lng);
        }

        $this->loadMissing(['pickupStore', 'ownerStore']);
        $store = app(DeliveryStoreService::class)->pickup($this);

        return isset($store['lat'], $store['lng']) ? $driver->distanciaA($store['lat'], $store['lng']) : null;
    }

    public function dentroDeRadioPool(Repartidor $driver): bool
    {
        if ((int) $this->owner_id === (int) $driver->owner_id && ($this->destino_lat === null || $this->destino_lng === null)) {
            return true;
        }

        $distance = $this->distanciaPool($driver);

        return $distance !== null && $distance <= (float) $driver->radio_km;
    }

    public function puedeTomarOferta(Repartidor $driver): bool
    {
        if (! $driver->isApproved() || ! $driver->is_online || ! $driver->isDisponible()) {
            return false;
        }

        $query = self::withoutGlobalScope(OwnerScope::class)->whereKey($this->id)->poolPara($driver);
        if (DeliveryConfig::withoutGlobalScope(OwnerScope::class)->where('owner_id', $driver->owner_id)->value('modo') === 'manual') {
            $query->ofertaLibre();
        }

        if (! $query->exists()) {
            return false;
        }

        $esPropio = (int) $this->owner_id === (int) $driver->owner_id;

        // Los pedidos propios no publicados como oferta en el pool conservan el
        // comportamiento previo: la empresa puede tomarlos aunque el destino
        // quede fuera del radio del repartidor.
        if ($esPropio && $this->pool_entrada_at === null) {
            return true;
        }

        return $this->dentroDeRadioPool($driver);
    }

    public function scopeMarketplace($query)
    {
        return $query->where('dispatch_mode', self::DISPATCH_MARKETPLACE);
    }

    public function scopeInternal($query)
    {
        return $query->where('dispatch_mode', self::DISPATCH_INTERNAL);
    }

    public function isMarketplace(): bool
    {
        return ($this->dispatch_mode ?? self::DISPATCH_INTERNAL) === self::DISPATCH_MARKETPLACE;
    }

    public function isInternal(): bool
    {
        return ($this->dispatch_mode ?? self::DISPATCH_INTERNAL) === self::DISPATCH_INTERNAL;
    }

    /**
     * Permite que los endpoints de delivery (aceptación, reclamo, entrega) puedan
     * resolver pedidos entre distintos tenants (ej. repartidor freelancer tomando
     * un pedido de marketplace de otra empresa).
     */
    public function resolveRouteBinding($value, $field = null)
    {
        return $this->withoutGlobalScope(OwnerScope::class)
            ->where($field ?? $this->getRouteKeyName(), $value)
            ->first();
    }

    /** @return array{monto:int, origen:string} */
    public function despachoSugerido(): array
    {
        $comuna = trim(Str::afterLast((string) $this->direccion_cliente, ','));
        $key = static fn (?string $value): string => Str::lower(Str::ascii(Str::squish(str_replace('_', ' ', $value ?? ''))));
        if ($comuna !== '') {
            $rate = DeliveryRate::query()->where('owner_id', $this->owner_id)
                ->where('is_active', true)->where('calculation_type', 'comuna')
                ->latest('id')->get(['commune', 'cost'])->first(fn (DeliveryRate $rate): bool => $key($rate->commune) === $key($comuna));
            if ($rate) {
                return ['monto' => (int) round($rate->cost), 'origen' => 'Tarifa de despacho · '.$rate->commune];
            }
        }

        if ((float) $this->costo_envio > 0) {
            return ['monto' => (int) round($this->costo_envio), 'origen' => 'Envío del pedido'];
        }

        $cost = Producto::query()->where('owner_id', $this->owner_id)
            ->whereIn('id', $this->items()->select('producto_id'))->get()
            ->max(fn (Producto $product): int => $product->costoEnvioPara($comuna));

        return ['monto' => (int) $cost, 'origen' => 'Envío de productos'];
    }

    /**
     * Costo de envío efectivo del pedido.
     *
     * Si el pedido no trae un costo explícito (flujos antiguos o pedidos sin
     * tarifa), se estima con la configuración de reparto para que el
     * repartidor siempre vea una ganancia y el dashboard no muestre $0.
     */
    public function costoEnvioEfectivo(): float
    {
        $costo = (float) ($this->costo_envio ?? 0);

        if ($costo > 0 || ($this->ganancia_repartidor !== null && (float) $this->ganancia_repartidor === 0.0)) {
            return round($costo, 0);
        }

        $distancia = (float) ($this->distancia_km ?? 0);
        $base = (float) config('delivery.costo_envio_default', 2500);
        $porKm = (float) config('delivery.costo_por_km', 350);

        return round($base + ($distancia > 0 ? $distancia * $porKm : 0), 0);
    }

    /**
     * Ganancia que corresponde al repartidor por este pedido.
     */
    public function gananciaPara(Repartidor $repartidor): float
    {
        $ganancia = (float) ($this->ganancia_repartidor ?? 0);

        if ($this->ganancia_repartidor !== null) {
            return $ganancia;
        }

        return $repartidor->gananciaEstimada($this->costoEnvioEfectivo());
    }
}
