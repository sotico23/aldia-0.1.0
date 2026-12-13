<?php

namespace App\Livewire\Admin;

use App\Events\RepartidorEstadoActualizado;
use App\Models\Repartidor;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Revisión de Repartidores')]
class RepartidorRevisiones extends Component
{
    use WithPagination;

    private const DOCUMENT_LABELS = [
        'cedula_frontal' => 'Cédula de identidad · frontal',
        'cedula_reverso' => 'Cédula de identidad · reverso',
        'licencia' => 'Licencia de conducir',
        'antecedentes_penales' => 'Certificado de antecedentes penales',
        'permiso_circulacion' => 'Permiso de circulación',
        'foto_vehiculo' => 'Foto del vehículo',
        'otro' => 'Otro documento',
    ];

    #[Url]
    public string $busqueda = '';

    #[Url]
    public string $estado = 'todos';

    #[Locked]
    public ?int $detalleId = null;

    #[Locked]
    public ?int $accionId = null;

    public string $accion = '';

    public string $motivo = '';

    public ?string $flashMessage = null;

    public function mount(): void
    {
        Gate::authorize('admin.web-settings.viewAny');
    }

    public function updatedBusqueda(): void
    {
        $this->resetPage();
    }

    public function updatedEstado(): void
    {
        $this->resetPage();
    }

    public function setEstado(string $estado): void
    {
        abort_unless(array_key_exists($estado, $this->estadosDisponibles()), 422);
        $this->estado = $estado;
        $this->resetPage();
    }

    public function verDetalle(int $id): void
    {
        $this->requireMaster();
        $this->detalleId = $id;
        $this->reset('accionId', 'accion', 'motivo');
    }

    public function cerrarDetalle(): void
    {
        $this->reset('detalleId', 'accionId', 'accion', 'motivo');
    }

    public function abrirAccion(int $id, string $accion): void
    {
        $this->requireMaster();
        abort_unless(in_array($accion, ['rechazar', 'bloquear'], true), 422);

        $this->accionId = $id;
        $this->accion = $accion;
        $this->motivo = '';
    }

    public function cerrarAccion(): void
    {
        $this->reset('accionId', 'accion', 'motivo');
    }

    public function aprobar(int $id): void
    {
        $this->requireMaster();
        $repartidor = $this->repartidor($id);

        abort_unless($repartidor->approval_status !== Repartidor::APPROVAL_APPROVED, 422, 'El repartidor ya está aprobado.');

        $repartidor->update([
            'approval_status' => Repartidor::APPROVAL_APPROVED,
            'estado' => 'disponible',
            'rejected_reason' => null,
            'reviewed_at' => now(),
            'reviewed_by' => auth()->id(),
            'review_notes' => 'Aprobado desde revisión administrativa',
            'is_blocked' => false,
            'blocked_at' => null,
            'blocked_reason' => null,
        ]);

        $user = $repartidor->user;
        if ($user) {
            $user->assignRole(Repartidor::defaultRole());
            $this->notify($user, 'aprobado', 'Tu solicitud de repartidor ha sido aprobada. Ya puedes recibir entregas.');
        }

        $this->flashMessage = 'Repartidor aprobado correctamente.';
        $this->cerrarDetalle();
    }

    public function rechazar(): void
    {
        $this->requireMaster();
        abort_unless($this->accion === 'rechazar' && $this->accionId !== null, 422);

        $this->validate(['motivo' => 'nullable|string|max:500']);
        $repartidor = $this->repartidor((int) $this->accionId);
        $motivo = trim($this->motivo) ?: null;

        $repartidor->update([
            'approval_status' => Repartidor::APPROVAL_REJECTED,
            'estado' => 'offline',
            'rejected_reason' => $motivo,
            'reviewed_at' => now(),
            'reviewed_by' => auth()->id(),
            'review_notes' => $motivo,
        ]);

        $user = $repartidor->user;
        if ($user) {
            $this->notify($user, 'rechazado', 'Tu solicitud de repartidor ha sido rechazada.'.($motivo ? ' Motivo: '.$motivo : ''));
        }

        $this->flashMessage = 'Repartidor rechazado. El motivo quedó registrado para su reenvío.';
        $this->cerrarDetalle();
    }

    public function bloquear(): void
    {
        $this->requireMaster();
        abort_unless($this->accion === 'bloquear' && $this->accionId !== null, 422);

        $this->validate(['motivo' => 'required|string|max:500']);
        $repartidor = $this->repartidor((int) $this->accionId);

        $repartidor->update([
            'is_blocked' => true,
            'blocked_at' => now(),
            'blocked_reason' => trim($this->motivo),
            'estado' => 'offline',
            'is_online' => false,
            'reviewed_at' => now(),
            'reviewed_by' => auth()->id(),
        ]);

        $user = $repartidor->user;
        if ($user) {
            $this->notify($user, 'bloqueado', 'Tu cuenta de repartidor ha sido bloqueada. Motivo: '.trim($this->motivo));
        }

        $this->flashMessage = 'Repartidor bloqueado correctamente.';
        $this->cerrarDetalle();
    }

    public function desbloquear(int $id): void
    {
        $this->requireMaster();
        $repartidor = $this->repartidor($id);

        $updates = [
            'is_blocked' => false,
            'blocked_at' => null,
            'blocked_reason' => null,
            'reviewed_at' => now(),
            'reviewed_by' => auth()->id(),
            'review_notes' => 'Desbloqueado desde revisión administrativa',
        ];

        if ($repartidor->approval_status === Repartidor::APPROVAL_APPROVED) {
            $updates['estado'] = 'disponible';
        }

        $repartidor->update($updates);

        $user = $repartidor->user;
        if ($user) {
            $this->notify($user, 'desbloqueado', 'Tu cuenta de repartidor ha sido desbloqueada.');
        }

        $this->flashMessage = 'Repartidor desbloqueado correctamente.';
    }

    public function render(): View
    {
        $base = Repartidor::query()->freelancer();

        $stats = [
            'todos' => (clone $base)->count(),
            'pending' => (clone $base)->reviewPending()->count(),
            'resubmitted' => (clone $base)->reviewResubmitted()->count(),
            'approved' => (clone $base)->reviewApproved()->count(),
            'rejected' => (clone $base)->reviewRejected()->count(),
            'blocked' => (clone $base)->reviewBlocked()->count(),
        ];

        $query = (clone $base)
            ->with([
                'user:id,name,email,rut,telefono,created_at',
                'vehiculo:id,placa,marca,modelo',
            ])
            ->when($this->estado !== 'todos', function (Builder $q): void {
                $scope = [
                    'pending' => 'reviewPending',
                    'resubmitted' => 'reviewResubmitted',
                    'approved' => 'reviewApproved',
                    'rejected' => 'reviewRejected',
                    'blocked' => 'reviewBlocked',
                ][$this->estado] ?? null;

                if ($scope !== null) {
                    $q->{$scope}();
                }
            })
            ->when(trim($this->busqueda) !== '', function (Builder $q): void {
                $term = '%'.mb_substr(trim($this->busqueda), 0, 120).'%';
                $q->where(function (Builder $sub) use ($term): void {
                    $sub->whereHas('user', fn (Builder $u) => $u->where('name', 'like', $term)
                        ->orWhere('email', 'like', $term)
                        ->orWhere('rut', 'like', $term)
                        ->orWhere('telefono', 'like', $term))
                        ->orWhere('vehiculo_tipo', 'like', $term)
                        ->orWhereHas('vehiculo', fn (Builder $v) => $v->where('placa', 'like', $term)
                            ->orWhere('marca', 'like', $term)
                            ->orWhere('modelo', 'like', $term));
                });
            })
            ->orderByDesc('resubmission_count')
            ->orderByDesc('created_at');

        $repartidores = $query->paginate(15);

        $detalle = $this->detalleId !== null
            ? Repartidor::query()->with(['user:id,name,email,rut,telefono,created_at', 'vehiculo:id,placa,marca,modelo'])->find($this->detalleId)
            : null;

        return view('livewire.admin.repartidor-revisiones', [
            'repartidores' => $repartidores,
            'stats' => $stats,
            'estados' => $this->estadosDisponibles(),
            'detalle' => $detalle,
            'documentos' => $detalle ? $this->documentos($detalle) : [],
        ])->layout('components.app-layout', [
            'breadcrumbs' => [
                ['title' => 'Dashboard', 'href' => route('dashboard')],
                ['title' => 'Revisión de Repartidores', 'href' => route('admin.repartidores.revision')],
            ],
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function estadosDisponibles(): array
    {
        return ['todos' => 'Todos'] + Repartidor::reviewStatusLabels();
    }

    private function repartidor(int $id): Repartidor
    {
        return Repartidor::query()->findOrFail($id);
    }

    private function requireMaster(): void
    {
        abort_unless(auth()->user()?->hasRole('Master'), 403, 'Solo el rol Master puede revisar o decidir sobre repartidores.');
    }

    private function notify(User $user, string $token, string $message): void
    {
        Broadcast::channel('notifications.'.$user->id, fn ($u) => (int) $u->id === (int) $user->id);
        broadcast(new RepartidorEstadoActualizado($user, $token, $message));
    }

    /**
     * @return array<int, array<string, string|null>>
     */
    private function documentos(Repartidor $repartidor): array
    {
        return collect($repartidor->documentos ?? [])
            ->map(function (mixed $documento, string|int $key) use ($repartidor): ?array {
                $tipo = is_array($documento) ? (string) ($documento['tipo'] ?? $key) : (string) $key;
                $path = is_array($documento) ? (string) ($documento['path'] ?? '') : '';

                if ($path === '' && is_string($documento) && filter_var($documento, FILTER_VALIDATE_URL)) {
                    return [
                        'tipo' => $tipo,
                        'label' => self::DOCUMENT_LABELS[$tipo] ?? Str::headline($tipo),
                        'nombre' => basename((string) parse_url($documento, PHP_URL_PATH)) ?: 'Documento',
                        'url' => $documento,
                    ];
                }

                if ($path === '') {
                    return null;
                }

                return [
                    'tipo' => $tipo,
                    'label' => self::DOCUMENT_LABELS[$tipo] ?? Str::headline($tipo),
                    'nombre' => (string) (is_array($documento) ? ($documento['nombre'] ?? 'Documento') : 'Documento'),
                    'url' => route('admin.repartidores.documento', ['id' => $repartidor->id, 'tipo' => $tipo]),
                ];
            })
            ->filter()
            ->values()
            ->all();
    }
}
