<?php

namespace App\Livewire\Empleados;

use App\Actions\Delivery\CreateCompanyDriver;
use App\Helpers\SearchHelper;
use App\Http\Controllers\Backend\EmpleadoController;
use App\Http\Requests\Backend\StoreEmpleadoRequest;
use App\Imports\EmpleadosImport;
use App\Models\Almacen;
use App\Models\Empleado;
use App\Models\Repartidor;
use App\Models\Role;
use App\Models\User;
use App\Models\Vehiculo;
use App\Services\RoleDelegationService;
use App\Support\EmpleadoContact;
use App\Support\LatamCountries;
use App\Support\RepartidorVehicleData;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;

#[Title('Empleados')]
class Index extends Component
{
    use WithFileUploads, WithPagination;

    private const CAMPOS = [
        'nombre', 'apellido', 'rut', 'email', 'telefono_pais', 'telefono_numero', 'fecha_nacimiento',
        'nacionalidad_codigo', 'nacionalidad', 'estado_civil', 'direccion', 'comuna', 'cargo', 'departamento',
        'almacen_id', 'fecha_contratacion', 'tipo_contrato', 'salario', 'sueldo_liquido_pactado',
        'afp', 'sistema_salud', 'isapre_nombre', 'banco_nombre', 'banco_tipo_cuenta',
        'banco_numero_cuenta', 'hora_entrada', 'hora_salida', 'estado', 'notas',
    ];

    public string $busqueda = '';

    public string $estado = '';

    public string $almacen = '';

    public bool $formulario = false;

    public array $form = [];

    public $foto = null;

    public $fotosVehiculo = [];

    public array $fotosVehiculoExistentes = [];

    public array $fotosVehiculoEliminadas = [];

    public $archivo = null;

    public string $mensaje = '';

    #[Locked]
    public ?int $empleadoId = null;

    #[Locked]
    public ?int $detalle = null;

    public function boot(): void
    {
        Gate::authorize('rrhh.empleados.viewAny');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['busqueda', 'estado', 'almacen'], true)) {
            $this->resetPage();
        }

        if ($property === 'form.crear_usuario' && ! $this->form['crear_usuario']) {
            $this->form['rol_id'] = '';
            $this->form['password'] = '';
            $this->limpiarDatosRepartidor();
        }

        if ($property === 'form.rol_id') {
            if ($this->rolSeleccionadoEsRepartidor()) {
                $this->form['crear_usuario'] = true;
            } else {
                $this->limpiarDatosRepartidor();
            }
        }

        if ($property === 'form.nacionalidad_codigo' && trim((string) ($this->form['nacionalidad_codigo'] ?? '')) === '') {
            $this->form['nacionalidad'] = '';
        }

        if ($property === 'form.usa_vehiculo_personal' && $this->form['usa_vehiculo_personal']) {
            $this->form['vehiculo_id'] = '';
        }
    }

    private function defaultCountryCode(): string
    {
        $actor = auth()->user();

        return EmpleadoContact::defaultCountryCode($actor instanceof User ? $actor : null);
    }

    private function limpiarDatosRepartidor(): void
    {
        $this->form['usa_vehiculo_personal'] = false;
        $this->form['vehiculo_id'] = '';

        foreach (RepartidorVehicleData::FIELDS as $campo) {
            $this->form[$campo] = '';
        }

        $this->form['capacidad_max'] = '1';
        $this->fotosVehiculo = [];
    }

    public function quitarFotoVehiculo(int $index): void
    {
        $ruta = $this->fotosVehiculoExistentes[$index] ?? null;

        if ($ruta === null) {
            return;
        }

        unset($this->fotosVehiculoExistentes[$index]);
        $this->fotosVehiculoExistentes = array_values($this->fotosVehiculoExistentes);
        $this->fotosVehiculoEliminadas = array_values(array_unique([...$this->fotosVehiculoEliminadas, $ruta]));
    }

    public function quitarFotoNuevaVehiculo(int $index): void
    {
        unset($this->fotosVehiculo[$index]);
        $this->fotosVehiculo = array_values($this->fotosVehiculo);
    }

    private function rolSeleccionadoEsRepartidor(): bool
    {
        $rolId = (int) ($this->form['rol_id'] ?? 0);

        if ($rolId <= 0) {
            return false;
        }

        return Role::query()
            ->whereKey($rolId)
            ->where('guard_name', 'web')
            ->whereNull('owner_id')
            ->where('name', Repartidor::defaultRole())
            ->exists();
    }

    public function ver(int $id): void
    {
        $this->detalle = $this->empleados()->findOrFail($id)->id;
    }

    public function cerrarDetalle(): void
    {
        $this->reset('detalle');
    }

    public function nuevo(): void
    {
        Gate::authorize('rrhh.empleados.create');
        $this->cerrar();
        $paisDefault = LatamCountries::find($this->defaultCountryCode());
        $this->form = array_replace(array_fill_keys(self::CAMPOS, ''), [
            'estado' => 'activo',
            'nacionalidad_codigo' => $paisDefault['code'] ?? '',
            'nacionalidad' => $paisDefault['nationality'] ?? '',
            'telefono_pais' => $paisDefault['code'] ?? '',
            'telefono_numero' => '',
            'estado_civil' => 'Soltero(a)',
            'tipo_contrato' => 'Indefinido', 'sistema_salud' => 'Fonasa',
            'crear_usuario' => false, 'rol_id' => '', 'password' => '',
            'vehiculo_id' => '', 'usa_vehiculo_personal' => false,
            'capacidad_max' => '1',
            'vehiculo_tipo' => '', 'vehiculo_marca' => '', 'vehiculo_modelo' => '',
            'vehiculo_anio' => '', 'vehiculo_color' => '', 'vehiculo_patente' => '',
            'vehiculo_capacidad_carga' => '',
        ]);
        $this->fotosVehiculo = [];
        $this->fotosVehiculoExistentes = [];
        $this->fotosVehiculoEliminadas = [];
        $this->formulario = true;
    }

    public function editar(int $id): void
    {
        Gate::authorize('rrhh.empleados.edit');
        $empleado = $this->empleados()->with(['user.roles', 'user.repartidor'])->findOrFail($id);
        $this->cerrar();
        $this->empleadoId = $empleado->id;
        foreach (self::CAMPOS as $campo) {
            $this->form[$campo] = $empleado->{$campo} ?? '';
        }
        foreach (['fecha_nacimiento', 'fecha_contratacion', 'hora_entrada', 'hora_salida'] as $campo) {
            $this->form[$campo] = $empleado->{$campo}?->format(str_starts_with($campo, 'hora_') ? 'H:i' : 'Y-m-d') ?? '';
        }

        $defaultCountry = $this->defaultCountryCode();
        $paisNacionalidad = LatamCountries::find($empleado->nacionalidad_codigo)
            ?? LatamCountries::findByText($empleado->nacionalidad);
        $this->form['nacionalidad_codigo'] = $paisNacionalidad['code'] ?? '';

        if ($paisNacionalidad !== null) {
            $this->form['nacionalidad'] = $paisNacionalidad['nationality'];
        }

        $paisTelefono = LatamCountries::find($empleado->telefono_pais);
        $telefonoParseado = LatamCountries::parsePhone($empleado->telefono, $defaultCountry);

        if ($paisTelefono !== null && filled($empleado->telefono_numero)) {
            $this->form['telefono_pais'] = $paisTelefono['code'];
            $this->form['telefono_numero'] = (string) $empleado->telefono_numero;
        } elseif ($telefonoParseado !== null) {
            $this->form['telefono_pais'] = $telefonoParseado['code'];
            $this->form['telefono_numero'] = $telefonoParseado['local'];
        } else {
            $this->form['telefono_pais'] = $defaultCountry;
            $this->form['telefono_numero'] = '';
        }

        $this->form['crear_usuario'] = $empleado->user !== null;
        $this->form['rol_id'] = $empleado->user?->roles->first()?->id ?? '';
        $this->form['password'] = '';
        $repartidor = $empleado->user?->repartidor;
        $this->form['vehiculo_id'] = $repartidor?->vehiculo_id ?? '';
        $this->form['usa_vehiculo_personal'] = (bool) ($repartidor?->usa_vehiculo_personal ?? false);
        $this->form['capacidad_max'] = (string) ($repartidor?->capacidad_max ?? 1);

        foreach (RepartidorVehicleData::FIELDS as $campo) {
            $valor = $repartidor?->{$campo};
            $this->form[$campo] = $valor !== null ? (string) $valor : '';
        }

        $this->fotosVehiculo = [];
        $this->fotosVehiculoExistentes = $repartidor?->vehiculo_fotos ?? [];
        $this->fotosVehiculoEliminadas = [];
        $this->formulario = true;
    }

    public function cerrar(): void
    {
        $this->reset(
            'formulario',
            'form',
            'foto',
            'fotosVehiculo',
            'fotosVehiculoExistentes',
            'fotosVehiculoEliminadas',
            'empleadoId',
            'detalle',
        );
        $this->resetValidation();
    }

    public function guardar(EmpleadoController $controller, CreateCompanyDriver $createDriver): void
    {
        Gate::authorize($this->empleadoId === null ? 'rrhh.empleados.create' : 'rrhh.empleados.edit');
        $datos = array_map(fn ($valor) => $valor === '' ? null : $valor, $this->form);
        $datos = EmpleadoContact::normalize($datos, $this->defaultCountryCode());
        $datos['vehiculo_fotos_eliminadas'] = $this->fotosVehiculoEliminadas;
        $archivos = [];

        if ($this->foto) {
            $archivos['foto'] = $this->foto;
        }

        if ($this->fotosVehiculo !== []) {
            $archivos['fotos_vehiculo'] = array_values($this->fotosVehiculo);
        }

        $request = Request::create('/empleados', 'POST', $datos, [], $archivos);
        $request->setUserResolver(fn () => auth()->user());

        if ($this->empleadoId === null) {
            $reglas = StoreEmpleadoRequest::createFrom($request);
            $validated = Validator::make($request->all(), $reglas->rules(), $reglas->messages())->validate();
            $this->mensaje = $controller->crearEmpleado($validated, auth()->user(), $createDriver);
            $this->resetPage();
        } else {
            $empleado = $this->empleados()->findOrFail($this->empleadoId);
            $controller->actualizarEmpleado($request, $empleado, $createDriver);
            $this->mensaje = 'Empleado actualizado correctamente.';
        }

        $this->cerrar();
    }

    public function eliminar(int $id, EmpleadoController $controller): void
    {
        Gate::authorize('rrhh.empleados.delete');
        $controller->eliminarEmpleado($this->empleados()->findOrFail($id));
        $this->mensaje = 'Empleado eliminado.';
        $this->resetPage();
    }

    public function importar(): void
    {
        Gate::authorize('rrhh.empleados.import');
        $this->validate(['archivo' => 'required|file|mimes:csv,txt,xlsx,xls|max:12288']);

        try {
            Excel::import(new EmpleadosImport, $this->archivo);
        } catch (\Exception $error) {
            report($error);
            $this->addError('archivo', 'No se pudo importar el archivo. Revisa el formato y vuelve a intentarlo.');

            return;
        }

        $this->reset('archivo');
        $this->resetPage();
        $this->mensaje = 'Importación completada.';
    }

    public function render(): View
    {
        /** @var \App\Models\User $actor */
        $actor = auth()->user();
        $roleDelegation = app(RoleDelegationService::class);
        $busqueda = '%'.SearchHelper::escapeLike(mb_substr(trim($this->busqueda), 0, 120)).'%';
        $ownerId = $actor->getOwnerId();
        $vehiculoFormId = (int) ($this->form['vehiculo_id'] ?? 0);

        $empleadoEnEdicion = $this->empleadoId !== null
            ? $this->empleados()
                ->with(['user.roles.permissions', 'user.permissions', 'user.repartidor'])
                ->find($this->empleadoId)
            : null;
        $usuarioEnEdicion = $empleadoEnEdicion?->user;
        $cuentaBloqueada = $usuarioEnEdicion !== null
            && ! $roleDelegation->canManageTargetAccount($actor, $usuarioEnEdicion);
        $rolActualNombre = $usuarioEnEdicion?->roles->pluck('name')->join(', ') ?? '';

        $roles = collect();
        if ($this->formulario && ($this->form['crear_usuario'] ?? false)) {
            $roles = $roleDelegation->selectableEmployeeRoles($actor);

            if ($usuarioEnEdicion !== null && ! $cuentaBloqueada) {
                $roleIdsDisponibles = $roles->pluck('id')->map(fn (mixed $id): int => (int) $id)->all();
                $rolesActualesFaltantes = $usuarioEnEdicion->roles
                    ->reject(fn ($role): bool => in_array((int) $role->id, $roleIdsDisponibles, true))
                    ->each(fn ($role) => $role->loadMissing('permissions'));

                if ($rolesActualesFaltantes->isNotEmpty()) {
                    $roles = $roles->concat($rolesActualesFaltantes)->sortBy('name')->values();
                }
            }
        }

        $rolSeleccionadoId = (int) ($this->form['rol_id'] ?? 0);
        $rolSeleccionado = $roles->first(fn ($role): bool => (int) $role->id === $rolSeleccionadoId);

        if ($rolSeleccionado === null && $rolSeleccionadoId > 0) {
            $rolSeleccionado = $usuarioEnEdicion?->roles
                ->first(fn ($role): bool => (int) $role->id === $rolSeleccionadoId);
        }

        $esRepartidorSeleccionado = $rolSeleccionado !== null
            && $roleDelegation->isDriverRole($rolSeleccionado);

        $paisTelefonoSeleccionado = LatamCountries::find($this->form['telefono_pais'] ?? null)
            ?? LatamCountries::find($this->defaultCountryCode());

        return view('livewire.empleados.index', [
            'empleadoDetalle' => $this->detalle === null
                ? null
                : $this->empleados()->with(['almacen:id,nombre', 'user.roles', 'user.repartidor.vehiculo'])->find($this->detalle),
            'empleados' => $this->empleados()->with(['almacen:id,nombre', 'user.repartidor.vehiculo'])
                ->when(trim($this->busqueda) !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                    ->where('nombre', 'like', $busqueda)->orWhere('apellido', 'like', $busqueda)
                    ->orWhere('email', 'like', $busqueda)->orWhere('rut', 'like', $busqueda)))
                ->when($this->estado !== '', fn (Builder $query) => $query->where('estado', $this->estado))
                ->when(ctype_digit($this->almacen), fn (Builder $query) => $query->where('almacen_id', $this->almacen))
                ->orderBy('nombre')->orderBy('id')->paginate(15),
            'almacenes' => Almacen::where('owner_id', $ownerId)
                ->where(fn (Builder $query) => $query->where('activo', true)->orWhere('id', (int) ($this->form['almacen_id'] ?? 0)))
                ->orderBy('nombre')->get(['id', 'nombre']),
            'vehiculos' => Vehiculo::where('owner_id', $ownerId)
                ->where(function (Builder $query) use ($vehiculoFormId) {
                    $query->where('estado', 'disponible');

                    if ($vehiculoFormId > 0) {
                        $query->orWhere('id', $vehiculoFormId);
                    }
                })
                ->orderBy('placa')->get(['id', 'placa', 'marca', 'modelo']),
            'roles' => $roles,
            'cuentaBloqueada' => $cuentaBloqueada,
            'rolActualNombre' => $rolActualNombre,
            'esRepartidorSeleccionado' => $esRepartidorSeleccionado,
            'paisesLatam' => LatamCountries::all(),
            'paisTelefonoSeleccionado' => $paisTelefonoSeleccionado,
        ])->layout('components.app-layout', [
            'breadcrumbs' => [['title' => 'Empleados', 'href' => route('empleados.index')]],
        ]);
    }

    private function empleados(): Builder
    {
        return Empleado::where('owner_id', auth()->user()->getOwnerId());
    }
}
