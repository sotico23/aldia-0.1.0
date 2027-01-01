<?php

namespace App\Http\Controllers\Backend;

use App\Actions\Delivery\CreateCompanyDriver;
use App\Actions\Delivery\SyncRepartidorVehiculo;
use App\Exports\EmpleadosExport;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\HasBulkOperations;
use App\Http\Requests\Backend\StoreEmpleadoRequest;
use App\Imports\EmpleadosImport;
use App\Livewire\Empleados\Index as EmpleadosIndex;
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
use App\Support\RepartidorVehiclePhotos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class EmpleadoController extends Controller implements HasMiddleware
{
    use HasBulkOperations;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:rrhh.empleados.create', only: ['create', 'store']),
            new Middleware('permission:rrhh.empleados.edit', only: ['edit', 'update']),
            new Middleware('permission:rrhh.empleados.delete', only: ['destroy']),
            new Middleware('permission:rrhh.empleados.export', only: ['exportCsv', 'exportExcel']),
            new Middleware('permission:rrhh.empleados.import', only: ['importCsv', 'importExcel']),
        ];
    }

    protected function getExportClass(array $filters): object
    {
        return new EmpleadosExport($filters);
    }

    protected function getImportClass(): object
    {
        return new EmpleadosImport;
    }

    public function index(Request $request): Response
    {
        if ($request->header('X-Inertia')) {
            return Inertia::location(route('empleados.index'));
        }

        config(['livewire.csp_safe' => true]);

        return app(EmpleadosIndex::class)();
    }

    public function store(StoreEmpleadoRequest $request, CreateCompanyDriver $createDriver): RedirectResponse
    {
        $mensaje = $this->crearEmpleado($request->validated(), $request->user(), $createDriver);

        return redirect()->route('empleados.index')->with('success', $mensaje);
    }

    public function crearEmpleado(array $validated, User $actor, CreateCompanyDriver $createDriver): string
    {
        $validated = EmpleadoContact::normalize($validated, EmpleadoContact::defaultCountryCode($actor));

        if (empty($validated['almacen_id'])) {
            $validated['almacen_id'] = null;
        }

        $legacyEsRepartidor = (bool) ($validated['es_repartidor'] ?? false);
        $crearUsuario = (bool) ($validated['crear_usuario'] ?? false) || $legacyEsRepartidor;
        $password = $validated['password'] ?? null;
        $rolId = isset($validated['rol_id']) && $validated['rol_id'] !== null ? (int) $validated['rol_id'] : null;
        $vehiculoId = isset($validated['vehiculo_id']) && $validated['vehiculo_id'] !== null
            ? (int) $validated['vehiculo_id']
            : null;
        $usaVehiculoPersonal = (bool) ($validated['usa_vehiculo_personal'] ?? false);
        $accessRole = null;
        $esRepartidor = false;

        if ($crearUsuario) {
            $accessRole = $this->resolveAccessRole($actor, $rolId, $legacyEsRepartidor);
            $esRepartidor = app(RoleDelegationService::class)->isDriverRole($accessRole);
        }

        $capacidadMax = isset($validated['capacidad_max']) && $validated['capacidad_max'] !== null
            ? max(1, (int) $validated['capacidad_max'])
            : 1;
        $personalVehicle = [];

        if ($esRepartidor) {
            $fotosVehiculo = $usaVehiculoPersonal
                ? $this->storeVehiclePhotos($validated['fotos_vehiculo'] ?? [], (int) $actor->getOwnerId())
                : [];

            $personalVehicle = array_merge(
                RepartidorVehicleData::emptyPayload(),
                RepartidorVehicleData::payload($validated),
                ['vehiculo_fotos' => $fotosVehiculo],
            );
        }

        if (isset($validated['foto'])) {
            $validated['foto'] = $validated['foto']->store('empleados', 'public');
        }

        unset(
            $validated['crear_usuario'],
            $validated['password'],
            $validated['rol_id'],
            $validated['es_repartidor'],
            $validated['vehiculo_id'],
            $validated['usa_vehiculo_personal'],
        );

        foreach (array_keys($validated) as $key) {
            if (RepartidorVehicleData::isPersonalField($key)) {
                unset($validated[$key]);
            }
        }

        try {
            DB::transaction(function () use ($validated, $crearUsuario, $esRepartidor, $password, $accessRole, $vehiculoId, $usaVehiculoPersonal, $personalVehicle, $capacidadMax, $createDriver, $actor) {
            $validated['user_id'] = null;
            $validated['creator_id'] = $actor->id;

            if ($crearUsuario) {
                if ($esRepartidor) {
                    $result = $createDriver->handle([
                        'name' => trim($validated['nombre'].' '.$validated['apellido']),
                        'email' => $validated['email'],
                        'password' => $password,
                        'telefono' => $validated['telefono'] ?? null,
                        'rut' => $validated['rut'] ?? null,
                        'job' => $validated['cargo'] ?? null,
                        'estado' => 'offline',
                        'radio_km' => 10,
                        'capacidad_max' => $capacidadMax,
                    ], $actor);

                    $validated['user_id'] = $result['user']->id;

                    app(SyncRepartidorVehiculo::class)->handle(
                        $result['repartidor'],
                        $vehiculoId,
                        $usaVehiculoPersonal,
                        (int) $actor->getOwnerId(),
                        $personalVehicle,
                        $capacidadMax,
                    );
                } else {
                    $passwordHash = $password
                        ? Hash::make($password)
                        : Hash::make(Str::random(16));

                    $user = (new User)->forceFill([
                        'creator_id' => $actor->id,
                        'name' => $validated['nombre'].' '.$validated['apellido'],
                        'email' => $validated['email'],
                        'password' => $passwordHash,
                        'job' => $validated['cargo'] ?? null,
                        'telefono' => $validated['telefono'] ?? null,
                        'direccion' => $validated['direccion'] ?? null,
                    ]);
                    $user->has_explicit_role = true;
                    $user->save();

                    $user->syncRoles([$accessRole->name]);

                    $validated['user_id'] = $user->id;
                }
            }

            Empleado::create($validated);
            });
        } catch (\Throwable $e) {
            $this->deleteVehiclePhotos($personalVehicle['vehiculo_fotos'] ?? []);
            throw $e;
        }

        return $crearUsuario
            ? 'Empleado y acceso a plataforma creado correctamente.'
            : 'Empleado creado correctamente.';
    }

    public function update(Request $request, Empleado $empleado, CreateCompanyDriver $createDriver): RedirectResponse
    {
        $this->actualizarEmpleado($request, $empleado, $createDriver);

        return redirect()->route('empleados.index')->with('success', 'Empleado actualizado correctamente.');
    }

    public function actualizarEmpleado(Request $request, Empleado $empleado, CreateCompanyDriver $createDriver): void
    {
        /** @var User $actor */
        $actor = $request->user() ?? Auth::user();
        $ownerId = $actor->getOwnerId();
        $roleDelegation = app(RoleDelegationService::class);

        $empleado->loadMissing(['user.roles.permissions', 'user.permissions', 'user.repartidor']);
        $usuarioExistente = $empleado->user;
        $cuentaGestionable = $usuarioExistente === null
            || $roleDelegation->canManageTargetAccount($actor, $usuarioExistente);

        $rolesActualesIds = $usuarioExistente?->roles->pluck('id')->map(fn (mixed $id): int => (int) $id)->all() ?? [];
        $rolesSeleccionablesIds = $roleDelegation->selectableEmployeeRoles($actor)
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
        $rolesPermitidosIds = array_values(array_unique(array_merge($rolesSeleccionablesIds, $rolesActualesIds)));
        $esRepartidorActual = $usuarioExistente?->hasRole(Repartidor::defaultRole()) ?? false;

        $vehiculosDisponibles = Vehiculo::query()
            ->where('owner_id', $ownerId)
            ->where('estado', 'disponible')
            ->pluck('id');

        $vehiculoActual = $usuarioExistente?->repartidor?->vehiculo_id;
        if ($vehiculoActual) {
            $vehiculosDisponibles->push($vehiculoActual);
        }

        $contacto = $request->only([
            'nacionalidad',
            'nacionalidad_codigo',
            'telefono',
            'telefono_pais',
            'telefono_numero',
        ]);
        $request->merge(EmpleadoContact::normalize($contacto, EmpleadoContact::defaultCountryCode($actor)));

        $validated = $request->validate(array_merge([
            'nombre' => 'nullable|string|max:255',
            'apellido' => 'nullable|string|max:255',
            'foto' => 'nullable|image|max:2048',
            'rut' => 'nullable|string|max:20|unique:empleados,rut,'.$empleado->id,
            'email' => [
                'nullable',
                'email',
                'unique:empleados,email,'.$empleado->id,
                'unique:users,email,'.($empleado->user_id ?? '_'),
            ],
            'telefono' => 'nullable|string|max:50',
            'telefono_pais' => [
                'nullable',
                'string',
                Rule::in(LatamCountries::codes()),
            ],
            'telefono_numero' => EmpleadoContact::phoneNumberRules(fn (): mixed => $request->input('telefono_pais')),
            'fecha_nacimiento' => 'nullable|date',
            'nacionalidad' => 'nullable|string|max:100',
            'nacionalidad_codigo' => [
                'nullable',
                'string',
                Rule::in(LatamCountries::codes()),
            ],
            'estado_civil' => 'nullable|string|max:50',
            'direccion' => 'nullable|string',
            'comuna' => 'nullable|string|max:100',
            'cargo' => 'nullable|string|max:100',
            'departamento' => 'nullable|string|max:100',
            'almacen_id' => [
                'nullable',
                'exists:almacenes,id',
                Rule::in(Almacen::where('owner_id', $ownerId)->pluck('id')),
            ],
            'fecha_contratacion' => 'nullable|date',
            'tipo_contrato' => 'nullable|string|max:50',
            'salario' => 'nullable|numeric|min:0',
            'sueldo_liquido_pactado' => 'nullable|numeric|min:0',
            'afp' => 'nullable|string|max:100',
            'sistema_salud' => 'nullable|string|max:100',
            'isapre_nombre' => 'nullable|string|max:100',
            'banco_nombre' => 'nullable|string|max:100',
            'banco_tipo_cuenta' => 'nullable|string|max:100',
            'banco_numero_cuenta' => 'nullable|string|max:100',
            'hora_entrada' => 'nullable|date_format:H:i',
            'hora_salida' => 'nullable|date_format:H:i',
            'estado' => 'nullable|string|max:50',
            'notas' => 'nullable|string',
            'crear_usuario' => 'nullable|boolean',
            'es_repartidor' => [
                'nullable',
                'boolean',
                function (string $attribute, mixed $value, \Closure $fail) use ($actor, $roleDelegation, $cuentaGestionable, $esRepartidorActual): void {
                    if ($value
                        && ! $roleDelegation->canAssignDriverRole($actor)
                        && ! ($esRepartidorActual && ! $cuentaGestionable)) {
                        $fail('No tienes permiso para habilitar usuarios como repartidor.');
                    }
                },
            ],
            'usa_vehiculo_personal' => 'nullable|boolean',
            'vehiculo_id' => [
                'nullable',
                'integer',
                Rule::in($vehiculosDisponibles->all()),
            ],
            'password' => 'nullable|string|min:6',
            'rol_id' => [
                Rule::excludeIf(fn () => $request->boolean('es_repartidor')),
                Rule::requiredIf(fn () => $cuentaGestionable && $request->boolean('crear_usuario') && ! $request->boolean('es_repartidor')),
                'nullable',
                'integer',
                'exists:roles,id',
                Rule::in($rolesPermitidosIds),
            ],
        ], RepartidorVehicleData::rules()), RepartidorVehicleData::messages());

        if (! $cuentaGestionable) {
            $this->assertProtectedAccountUntouched(
                $request,
                $usuarioExistente,
                $esRepartidorActual,
                $rolesActualesIds,
            );
        }

        if ($request->hasFile('foto')) {
            if ($empleado->foto) {
                Storage::disk('public')->delete($empleado->foto);
            }
            $validated['foto'] = $request->file('foto')->store('empleados', 'public');
        }

        $legacyEsRepartidor = $request->boolean('es_repartidor');
        $crearUsuario = $request->filled('crear_usuario')
            ? (bool) ($validated['crear_usuario'] ?? false)
            : false;
        $crearUsuario = $crearUsuario || $legacyEsRepartidor;
        $actualizarUsuario = $request->filled('crear_usuario') || $legacyEsRepartidor;

        if (! $cuentaGestionable) {
            $crearUsuario = false;
            $actualizarUsuario = false;
        }

        $rolId = isset($validated['rol_id']) && $validated['rol_id'] !== null
            ? (int) $validated['rol_id']
            : null;
        $vehiculoId = isset($validated['vehiculo_id']) && $validated['vehiculo_id'] !== null
            ? (int) $validated['vehiculo_id']
            : null;
        $repartidorActual = $usuarioExistente?->repartidor;
        $usaVehiculoPersonal = array_key_exists('usa_vehiculo_personal', $validated)
            ? (bool) $validated['usa_vehiculo_personal']
            : (bool) ($repartidorActual?->usa_vehiculo_personal ?? false);
        $accessRole = null;
        $esRepartidor = false;

        if ($actualizarUsuario && $crearUsuario) {
            $accessRole = $this->resolveAccessRole($actor, $rolId, $legacyEsRepartidor, $usuarioExistente);
            $esRepartidor = app(RoleDelegationService::class)->isDriverRole($accessRole);
        }

        $capacidadMax = $request->filled('capacidad_max') && isset($validated['capacidad_max'])
            ? max(1, (int) $validated['capacidad_max'])
            : (int) ($repartidorActual?->capacidad_max ?? 1);
        $gestionaPerfilRepartidor = $actualizarUsuario && $crearUsuario && $esRepartidor;
        $personalVehicle = [];
        $fotosVehiculoNuevas = [];
        $fotosVehiculoAEliminar = [];

        if ($gestionaPerfilRepartidor) {
            $fotosExistentes = $repartidorActual?->vehiculo_fotos ?? [];

            if ($usaVehiculoPersonal) {
                $fotosSolicitadasEliminar = $validated['vehiculo_fotos_eliminadas'] ?? [];
                $fotosVehiculoAEliminar = array_values(array_intersect($fotosExistentes, $fotosSolicitadasEliminar));
                $fotosRestantes = array_values(array_diff($fotosExistentes, $fotosVehiculoAEliminar));
                $archivosNuevos = $validated['fotos_vehiculo'] ?? [];

                if (count($fotosRestantes) + count($archivosNuevos) > 5) {
                    throw ValidationException::withMessages([
                        'fotos_vehiculo' => 'Puedes tener como máximo 5 fotos del vehículo.',
                    ]);
                }

                $fotosVehiculoNuevas = $this->storeVehiclePhotos($archivosNuevos, (int) $ownerId);
                $personalVehicle = RepartidorVehicleData::payload($validated);
                $personalVehicle['vehiculo_fotos'] = array_values(array_unique(array_merge($fotosRestantes, $fotosVehiculoNuevas)));
            } else {
                $personalVehicle = array_merge(RepartidorVehicleData::emptyPayload(), ['vehiculo_fotos' => []]);
                $fotosVehiculoAEliminar = $fotosExistentes;
            }
        }

        unset(
            $validated['crear_usuario'],
            $validated['rol_id'],
            $validated['es_repartidor'],
            $validated['vehiculo_id'],
            $validated['usa_vehiculo_personal'],
        );

        foreach (array_keys($validated) as $key) {
            if (RepartidorVehicleData::isPersonalField($key)) {
                unset($validated[$key]);
            }
        }

        $updateData = [];
        foreach ($validated as $key => $value) {
            if ($value !== null && ($request->filled($key) || $request->hasFile($key))) {
                $updateData[$key] = $value;
            }
        }

        $requestData = $request->all();

        if (array_key_exists('telefono_pais', $requestData)) {
            $updateData['telefono_pais'] = $validated['telefono_pais'] ?? null;
            $updateData['telefono_numero'] = $validated['telefono_numero'] ?? null;
            $updateData['telefono'] = $validated['telefono'] ?? null;
        }

        if (array_key_exists('nacionalidad_codigo', $requestData)) {
            $updateData['nacionalidad_codigo'] = $validated['nacionalidad_codigo'] ?? null;
            $updateData['nacionalidad'] = $validated['nacionalidad'] ?? null;
        }

        if (empty($updateData['almacen_id']) && $request->filled('almacen_id')) {
            $updateData['almacen_id'] = null;
        }

        try {
            DB::transaction(function () use ($updateData, $empleado, $crearUsuario, $actualizarUsuario, $usuarioExistente, $request, $accessRole, $esRepartidor, $vehiculoId, $usaVehiculoPersonal, $personalVehicle, $capacidadMax, $createDriver, $ownerId, $actor) {
            if ($actualizarUsuario) {
                $telefonoUsuario = array_key_exists('telefono', $updateData)
                    ? $updateData['telefono']
                    : $empleado->telefono;

                if ($crearUsuario && ! $usuarioExistente && $request->filled('email') && $request->filled('nombre') && $request->filled('apellido')) {
                    if ($esRepartidor) {
                        $result = $createDriver->handle([
                            'name' => trim(($updateData['nombre'] ?? $empleado->nombre).' '.($updateData['apellido'] ?? $empleado->apellido)),
                            'email' => $updateData['email'] ?? $empleado->email,
                            'password' => $request->input('password'),
                            'telefono' => $telefonoUsuario,
                            'rut' => $updateData['rut'] ?? $empleado->rut,
                            'job' => $updateData['cargo'] ?? $empleado->cargo,
                            'estado' => 'offline',
                            'radio_km' => 10,
                            'capacidad_max' => $capacidadMax,
                        ], $actor);

                        $updateData['user_id'] = $result['user']->id;

                        app(SyncRepartidorVehiculo::class)->handle(
                            $result['repartidor'],
                            $vehiculoId,
                            $usaVehiculoPersonal,
                            (int) $ownerId,
                            $personalVehicle,
                            $capacidadMax,
                        );
                    } else {
                        $passwordInput = $request->input('password');
                        $passwordHash = $passwordInput
                            ? Hash::make($passwordInput)
                            : Hash::make(Str::random(16));

                        $user = (new User)->forceFill([
                            'creator_id' => Auth::id(),
                            'name' => ($updateData['nombre'] ?? $empleado->nombre).' '.($updateData['apellido'] ?? $empleado->apellido),
                            'email' => $updateData['email'] ?? $empleado->email,
                            'password' => $passwordHash,
                            'job' => $updateData['cargo'] ?? $empleado->cargo,
                            'telefono' => $telefonoUsuario,
                            'direccion' => $updateData['direccion'] ?? $empleado->direccion,
                        ]);
                        $user->has_explicit_role = true;
                        $user->save();

                        $user->syncRoles([$accessRole->name]);

                        $updateData['user_id'] = $user->id;
                    }
                } elseif ($crearUsuario && $usuarioExistente) {
                    if (array_key_exists('telefono', $updateData)) {
                        $usuarioExistente->update([
                            'telefono' => $updateData['telefono'],
                        ]);
                    }

                    if ($request->filled('password')) {
                        $usuarioExistente->update([
                            'password' => Hash::make($request->input('password')),
                        ]);
                    }

                    if ($esRepartidor) {
                        $usuarioExistente->has_explicit_role = true;
                        $usuarioExistente->save();
                        $usuarioExistente->syncRoles([$accessRole->name]);

                        $this->ensureDriverProfile($usuarioExistente, (int) $ownerId);

                        $repartidor = $usuarioExistente->repartidor()->first();
                        if ($repartidor) {
                            app(SyncRepartidorVehiculo::class)->handle(
                                $repartidor,
                                $vehiculoId,
                                $usaVehiculoPersonal,
                                (int) $ownerId,
                                $personalVehicle,
                                $capacidadMax,
                            );
                        }
                    } elseif ($accessRole !== null) {
                        $usuarioExistente->syncRoles([$accessRole->name]);
                        $this->deactivateDriverProfile($usuarioExistente, (int) $ownerId);
                    }
                } elseif (! $crearUsuario && $usuarioExistente) {
                    $this->deactivateDriverProfile($usuarioExistente, (int) $ownerId);

                    $usuarioExistente->delete();
                    $updateData['user_id'] = null;
                }
            } elseif ($usuarioExistente !== null && array_key_exists('telefono', $updateData)) {
                $usuarioExistente->update([
                    'telefono' => $updateData['telefono'],
                ]);
            }

            if (! empty($updateData)) {
                $empleado->update($updateData);
            }
            });
        } catch (\Throwable $e) {
            $this->deleteVehiclePhotos($fotosVehiculoNuevas);
            throw $e;
        }

        $this->deleteVehiclePhotos($fotosVehiculoAEliminar);

    }

    private function resolveAccessRole(User $actor, ?int $roleId, bool $legacyDriver, ?User $existingUser = null): Role
    {
        $roleDelegation = app(RoleDelegationService::class);

        if ($legacyDriver) {
            if (! $roleDelegation->canAssignDriverRole($actor)) {
                throw ValidationException::withMessages([
                    'es_repartidor' => 'No tienes permiso para habilitar usuarios como repartidor.',
                ]);
            }

            return Role::firstOrCreate(
                ['name' => Repartidor::defaultRole(), 'guard_name' => 'web'],
                ['owner_id' => null, 'level' => 3]
            );
        }

        $role = $roleId !== null ? Role::findById($roleId, 'web') : null;

        if (! $role) {
            throw ValidationException::withMessages([
                'rol_id' => 'Debes seleccionar un rol válido.',
            ]);
        }

        $isCurrentRole = $existingUser !== null
            && $existingUser->roles()->where('roles.id', $role->id)->exists();

        if (! $isCurrentRole && ! $roleDelegation->canAssignEmployeeRole($actor, $role)) {
            throw ValidationException::withMessages([
                'rol_id' => 'El rol seleccionado no está disponible dentro de tu alcance.',
            ]);
        }

        return $role;
    }

    /**
     * @param  list<int>  $rolesActualesIds
     */
    private function assertProtectedAccountUntouched(
        Request $request,
        ?User $usuarioExistente,
        bool $esRepartidorActual,
        array $rolesActualesIds,
    ): void {
        if ($usuarioExistente === null) {
            return;
        }

        $input = $request->all();
        $hasKey = fn (string $key): bool => array_key_exists($key, $input);
        $message = 'Esta cuenta tiene un rol fuera de tu alcance; no puedes modificar su acceso.';

        if ($hasKey('crear_usuario') && $request->boolean('crear_usuario') !== true) {
            throw ValidationException::withMessages(['crear_usuario' => $message]);
        }

        if ($hasKey('es_repartidor') && $request->boolean('es_repartidor') !== $esRepartidorActual) {
            throw ValidationException::withMessages(['es_repartidor' => $message]);
        }

        if ($request->filled('password')) {
            throw ValidationException::withMessages(['password' => $message]);
        }

        if ($request->filled('rol_id') && ! in_array((int) $request->input('rol_id'), $rolesActualesIds, true)) {
            throw ValidationException::withMessages(['rol_id' => $message]);
        }

        if ($hasKey('vehiculo_id')) {
            $vehiculoSolicitado = $request->filled('vehiculo_id') ? (int) $request->input('vehiculo_id') : null;
            $vehiculoActual = $usuarioExistente->repartidor?->vehiculo_id;
            $vehiculoActual = $vehiculoActual !== null ? (int) $vehiculoActual : null;

            if ($vehiculoSolicitado !== $vehiculoActual) {
                throw ValidationException::withMessages(['vehiculo_id' => $message]);
            }
        }

        if ($hasKey('usa_vehiculo_personal')) {
            $actual = (bool) ($usuarioExistente->repartidor?->usa_vehiculo_personal ?? false);

            if ($request->boolean('usa_vehiculo_personal') !== $actual) {
                throw ValidationException::withMessages(['usa_vehiculo_personal' => $message]);
            }
        }

        $repartidorExistente = $usuarioExistente->repartidor;
        foreach (RepartidorVehicleData::FIELDS as $campo) {
            if (! $hasKey($campo)) {
                continue;
            }

            $actual = $repartidorExistente?->{$campo};
            $solicitado = $request->input($campo);

            $coincide = in_array($campo, ['vehiculo_anio', 'vehiculo_capacidad_carga'], true)
                ? (string) ($solicitado ?? '') === (string) ($actual ?? '')
                : strtoupper(trim((string) ($solicitado ?? ''))) === strtoupper(trim((string) ($actual ?? '')));

            if (! $coincide) {
                throw ValidationException::withMessages([$campo => $message]);
            }
        }

        if ($hasKey('capacidad_max')
            && (int) $request->input('capacidad_max') !== (int) ($repartidorExistente?->capacidad_max ?? 1)) {
            throw ValidationException::withMessages(['capacidad_max' => $message]);
        }

        if ($request->hasFile('fotos_vehiculo')
            || ! empty($request->input('vehiculo_fotos_eliminadas', []))) {
            throw ValidationException::withMessages(['fotos_vehiculo' => $message]);
        }
    }

    private function ensureDriverProfile(User $user, int $ownerId): void
    {
        Repartidor::firstOrCreate(
            ['user_id' => $user->id],
            [
                'owner_id' => $ownerId,
                'driver_type' => Repartidor::TYPE_EMPLOYEE,
                'approval_status' => Repartidor::APPROVAL_APPROVED,
                'is_online' => false,
                'estado' => 'offline',
                'radio_km' => 10,
                'capacidad_max' => 1,
            ],
        );
    }

    private function deactivateDriverProfile(User $user, int $ownerId): void
    {
        $repartidor = $user->repartidor()->first();

        if ($repartidor === null) {
            return;
        }

        $fotos = $repartidor->vehiculo_fotos ?? [];

        app(SyncRepartidorVehiculo::class)->handle(
            $repartidor,
            null,
            false,
            $ownerId,
            array_merge(RepartidorVehicleData::emptyPayload(), ['vehiculo_fotos' => []]),
        );
        $this->deleteVehiclePhotos($fotos);
        $repartidor->update([
            'is_online' => false,
            'estado' => 'offline',
        ]);
    }

    /**
     * @param  array<int, UploadedFile>  $files
     * @return list<string>
     */
    private function storeVehiclePhotos(array $files, int $ownerId): array
    {
        return RepartidorVehiclePhotos::store($files, $ownerId);
    }

    /**
     * @param  array<int, string>  $paths
     */
    private function deleteVehiclePhotos(array $paths): void
    {
        RepartidorVehiclePhotos::delete($paths);
    }

    public function destroy(Empleado $empleado): RedirectResponse
    {
        $this->eliminarEmpleado($empleado);

        return redirect()->route('empleados.index');
    }

    public function eliminarEmpleado(Empleado $empleado): void
    {
        $fotosVehiculo = $empleado->user?->repartidor?->vehiculo_fotos ?? [];

        if ($empleado->user) {
            $empleado->user->delete();
        }

        $this->deleteVehiclePhotos($fotosVehiculo);
        $empleado->delete();
    }
}
