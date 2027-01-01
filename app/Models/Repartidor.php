<?php

namespace App\Models;

use App\Scopes\OwnerScope;
use App\Traits\BelongsToOwner;
use Database\Factories\RepartidorFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Repartidor extends Model
{
    /** @use HasFactory<RepartidorFactory> */
    use BelongsToOwner;

    use HasFactory;

    protected $table = 'repartidores';

    protected static function booted(): void
    {
        static::creating(function (self $repartidor): void {
            $repartidor->comision_pct ??= MasterAppConfig::getConfig()->default_commission_pct;
        });
    }

    /** Rol Spatie asignado automáticamente a repartidores de empresa. */
    public const DEFAULT_ROLE = 'Repartidor';

    // Tipos de repartidor
    const TYPE_EMPLOYEE = 'employee';

    const TYPE_FREELANCER = 'freelancer';

    // Estados de aprobación
    const APPROVAL_PENDING = 'pending_approval';

    const APPROVAL_APPROVED = 'approved';

    const APPROVAL_REJECTED = 'rejected';

    // Estados de revisión administrators (derivados de approval_status + is_blocked + reenvíos)
    const REVIEW_PENDING = 'pending';

    const REVIEW_RESUBMITTED = 'resubmitted';

    const REVIEW_APPROVED = 'approved';

    const REVIEW_REJECTED = 'rejected';

    const REVIEW_BLOCKED = 'blocked';

    /**
     * Nombre del rol Spatie que se asigna a los repartidores de empresa.
     */
    public static function defaultRole(): string
    {
        return (string) config('delivery.default_role', self::DEFAULT_ROLE);
    }

    protected $fillable = [
        'owner_id',
        'user_id',
        'estado',
        'driver_type',
        'vehiculo_tipo',
        'vehiculo_marca',
        'vehiculo_modelo',
        'vehiculo_anio',
        'vehiculo_color',
        'vehiculo_patente',
        'vehiculo_capacidad_carga',
        'vehiculo_fotos',
        'approval_status',
        'is_online',
        'comision_pct',
        'rejected_reason',
        'resubmission_count',
        'resubmitted_at',
        'reviewed_at',
        'reviewed_by',
        'review_notes',
        'is_blocked',
        'blocked_at',
        'blocked_reason',
        'antecedentes_aceptados_at',
        'documentos',
        'capacidad_max',
        'lat',
        'lng',
        'vehiculo_id',
        'usa_vehiculo_personal',
        'radio_km',
        'telegram_chat_id',
        'last_position_at',
        'last_online_at',
    ];

    protected function casts(): array
    {
        return [
            'lat' => 'float',
            'lng' => 'float',
            'is_online' => 'boolean',
            'is_blocked' => 'boolean',
            'usa_vehiculo_personal' => 'boolean',
            'capacidad_max' => 'integer',
            'vehiculo_anio' => 'integer',
            'vehiculo_capacidad_carga' => 'decimal:2',
            'vehiculo_fotos' => 'array',
            'resubmission_count' => 'integer',
            'comision_pct' => 'decimal:2',
            'radio_km' => 'decimal:2',
            'documentos' => 'array',
            'last_position_at' => 'datetime',
            'last_online_at' => 'datetime',
            'antecedentes_aceptados_at' => 'datetime',
            'resubmitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'blocked_at' => 'datetime',
        ];
    }

    // ─── Relaciones ───────────────────────────────────────────────────────────

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function vehiculo(): BelongsTo
    {
        return $this->belongsTo(Vehiculo::class);
    }

    public function positions(): HasMany
    {
        return $this->hasMany(DeliveryPosition::class);
    }

    public function orderOffers(): HasMany
    {
        return $this->hasMany(DriverOrderOffer::class);
    }

    // ─── Helpers de estado ────────────────────────────────────────────────────

    public function isDisponible(): bool
    {
        return $this->estado === 'disponible';
    }

    public function isApproved(): bool
    {
        return $this->approval_status === self::APPROVAL_APPROVED;
    }

    public function isFreelancer(): bool
    {
        return $this->driver_type === self::TYPE_FREELANCER;
    }

    public function isEmployee(): bool
    {
        return $this->driver_type === self::TYPE_EMPLOYEE;
    }

    // ─── Revisión documental ──────────────────────────────────────────────────

    /**
     * Estado efectivo de revisión para la administración.
     * El bloqueo es transversal y prevalece sobre approval_status.
     */
    public function reviewStatus(): string
    {
        if ($this->is_blocked) {
            return self::REVIEW_BLOCKED;
        }

        if ($this->approval_status === self::APPROVAL_PENDING) {
            return (int) ($this->resubmission_count ?? 0) > 0
                ? self::REVIEW_RESUBMITTED
                : self::REVIEW_PENDING;
        }

        return match ($this->approval_status) {
            self::APPROVAL_APPROVED => self::REVIEW_APPROVED,
            self::APPROVAL_REJECTED => self::REVIEW_REJECTED,
            default => (string) $this->approval_status,
        };
    }

    /**
     * @return array<string, string>
     */
    public static function reviewStatusLabels(): array
    {
        return [
            self::REVIEW_PENDING => 'Registrados / Pendientes',
            self::REVIEW_RESUBMITTED => 'Reenviados / Nueva revisión',
            self::REVIEW_APPROVED => 'Aceptados / Aprobados',
            self::REVIEW_REJECTED => 'Rechazados',
            self::REVIEW_BLOCKED => 'Bloqueados',
        ];
    }

    public function reviewStatusLabel(): string
    {
        return self::reviewStatusLabels()[$this->reviewStatus()] ?? 'Desconocido';
    }

    /**
     * Registra un reenvío de documentos: vuelve a pendiente y aumenta el historial.
     */
    public function registrarReenvio(?string $nota = null): void
    {
        $this->update([
            'approval_status' => self::APPROVAL_PENDING,
            'resubmission_count' => (int) ($this->resubmission_count ?? 0) + 1,
            'resubmitted_at' => now(),
            'rejected_reason' => null,
            'review_notes' => $nota ?: $this->review_notes,
            'reviewed_at' => null,
            'reviewed_by' => null,
            'is_blocked' => false,
            'blocked_at' => null,
            'blocked_reason' => null,
        ]);
    }

    // ─── Scopes de revisión ───────────────────────────────────────────────────

    public function scopeFreelancer(Builder $query): void
    {
        $query->where('driver_type', self::TYPE_FREELANCER);
    }

    public function scopeReviewPending(Builder $query): void
    {
        $query->where('is_blocked', false)
            ->where('approval_status', self::APPROVAL_PENDING)
            ->where(function (Builder $q): void {
                $q->whereNull('resubmission_count')->orWhere('resubmission_count', 0);
            });
    }

    public function scopeReviewResubmitted(Builder $query): void
    {
        $query->where('is_blocked', false)
            ->where('approval_status', self::APPROVAL_PENDING)
            ->where('resubmission_count', '>', 0);
    }

    public function scopeReviewApproved(Builder $query): void
    {
        $query->where('is_blocked', false)
            ->where('approval_status', self::APPROVAL_APPROVED);
    }

    public function scopeReviewRejected(Builder $query): void
    {
        $query->where('is_blocked', false)
            ->where('approval_status', self::APPROVAL_REJECTED);
    }

    public function scopeReviewBlocked(Builder $query): void
    {
        $query->where('is_blocked', true);
    }

    /**
     * El repartidor puede recibir pedidos:
     * debe estar aprobado, online y con capacidad disponible.
     */
    public function puedeRecibirPedidos(): bool
    {
        return $this->isApproved()
            && $this->is_online
            && $this->isDisponible()
            && $this->tieneCapacidad();
    }

    /**
     * Pedidos en curso (preparando/enviado) asignados al repartidor.
     */
    public function pedidosActivos(): int
    {
        return Pedido::query()
            ->withoutGlobalScope(OwnerScope::class)
            ->where('owner_id', $this->owner_id)
            ->where('repartidor_id', $this->user_id)
            ->whereIn('estado', ['pendiente', 'preparando', 'enviado'])
            ->count();
    }

    public function tieneCapacidad(int $extra = 0): bool
    {
        return $this->pedidosActivos() + $extra < (int) $this->capacidad_max;
    }

    /**
     * Calcula la ganancia estimada del repartidor para un costo de envío dado.
     */
    public function gananciaEstimada(float $costoEnvio): float
    {
        return round($costoEnvio * ((float) $this->comision_pct / 100), 0);
    }

    /**
     * Fórmula de Haversine: distancia en kilómetros.
     */
    public function distanciaA(float $lat, float $lng): ?float
    {
        if ($this->lat === null || $this->lng === null) {
            return null;
        }

        $radioTierra = 6371.0;
        $dLat = deg2rad($lat - $this->lat);
        $dLng = deg2rad($lng - $this->lng);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($this->lat)) * cos(deg2rad($lat)) * sin($dLng / 2) ** 2;

        return $radioTierra * 2 * asin(sqrt($a));
    }
}
