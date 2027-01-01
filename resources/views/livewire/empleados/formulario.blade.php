@php
    $grupos = [
        'Datos personales' => [
            'nombre' => ['Nombre'], 'apellido' => ['Apellido'], 'rut' => ['RUT'],
            'fecha_nacimiento' => ['Fecha de nacimiento', 'date'], 'estado_civil' => ['Estado civil'],
            'email' => ['Correo electrónico', 'email'], 'direccion' => ['Dirección'], 'comuna' => ['Comuna'],
        ],
        'Contrato y jornada' => [
            'departamento' => ['Departamento'], 'tipo_contrato' => ['Tipo de contrato'], 'fecha_contratacion' => ['Fecha de contratación', 'date'],
            'salario' => ['Sueldo bruto', 'number'], 'sueldo_liquido_pactado' => ['Sueldo líquido pactado', 'number'],
            'hora_entrada' => ['Hora de entrada', 'time'], 'hora_salida' => ['Hora de salida', 'time'],
        ],
        'Previsión y datos bancarios' => [
            'afp' => ['AFP'], 'sistema_salud' => ['Sistema de salud'], 'isapre_nombre' => ['Isapre'],
            'banco_nombre' => ['Banco'], 'banco_tipo_cuenta' => ['Tipo de cuenta'], 'banco_numero_cuenta' => ['Número de cuenta'],
        ],
    ];
    $estilos = [
        ['border-violet-200 bg-violet-50', 'text-violet-500', 'text-violet-900'],
        ['border-emerald-200 bg-emerald-50', 'text-emerald-600', 'text-emerald-900'],
        ['border-teal-200 bg-teal-50', 'text-teal-600', 'text-teal-900'],
    ];
    $tituloModal = $empleadoId ? 'Editar empleado' : 'Nuevo empleado';
    $etiquetaModal = $empleadoId ? 'Edición de empleado' : 'Registro de empleado';
@endphp
<div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-slate-950/60 p-3 backdrop-blur-sm sm:items-center" wire:keydown.escape.window="cerrar">
    <section class="flex max-h-[92dvh] w-full max-w-4xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl" role="dialog" aria-modal="true" aria-labelledby="empleado-formulario" x-trap.noscroll="true">
        <header class="relative shrink-0 overflow-hidden bg-gradient-to-r from-violet-700 via-purple-700 to-teal-700 px-4 py-5 text-white sm:px-6 sm:py-6">
            <span aria-hidden="true" class="pointer-events-none absolute -right-2 top-1/2 -translate-y-1/2 select-none text-[130px] leading-none opacity-10">👤</span>
            <button class="absolute right-4 top-4 rounded-full bg-white/15 p-1.5 text-white transition hover:bg-white/30" type="button" wire:click="cerrar" aria-label="Cerrar formulario">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 0 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z" />
                </svg>
            </button>
            <span class="inline-flex rounded-full bg-white/20 px-3 py-1 text-[10px] font-bold uppercase tracking-widest">{{ $etiquetaModal }}</span>
            <h2 class="mt-3 text-2xl font-black uppercase tracking-tight sm:text-3xl" id="empleado-formulario">{{ $tituloModal }}</h2>
            <p class="mt-1 text-sm text-white/80">Datos personales, contrato, previsión y acceso a la plataforma.</p>
        </header>

        <form wire:submit="guardar" class="flex min-h-0 flex-1 flex-col">
            <div class="min-h-0 flex-1 space-y-4 overflow-y-auto px-4 py-5 sm:px-6">
                @foreach($grupos as $indice => $campos)
                    @php($estilo = $estilos[$loop->index % count($estilos)])
                    <fieldset class="grid grid-cols-1 gap-3 rounded-xl border p-4 sm:grid-cols-2 lg:grid-cols-3 {{ $estilo[0] }}">
                        <legend class="px-1 text-[10px] font-bold uppercase tracking-widest {{ $estilo[1] }}">{{ $indice }}</legend>
                        @foreach($campos as $campo => $config)
                            <label class="space-y-1 text-sm {{ $estilo[2] }}">{{ $config[0] }}
                                <input class="{{ $input }}" type="{{ $config[1] ?? 'text' }}" wire:model="form.{{ $campo }}"
                                    @if(($config[1] ?? '') === 'number') min="0" step="0.01" @endif
                                    @required(in_array($campo, ['nombre','apellido','email'], true))>
                            </label>
                        @endforeach
                        @if($indice === 'Datos personales')
                            <label class="space-y-1 text-sm {{ $estilo[2] }}">Nacionalidad
                                <select class="{{ $input }}" wire:model.live="form.nacionalidad_codigo">
                                    <option value="">Sin nacionalidad</option>
                                    @foreach($paisesLatam as $pais)
                                        <option value="{{ $pais['code'] }}">{{ $pais['nationality'] }} ({{ $pais['name'] }})</option>
                                    @endforeach
                                </select>
                                @if(! empty($form['nacionalidad']) && empty($form['nacionalidad_codigo']))
                                    <span class="block text-xs text-slate-500">Valor actual: {{ $form['nacionalidad'] }}</span>
                                @endif
                            </label>
                            <label class="space-y-1 text-sm {{ $estilo[2] }}">Teléfono
                                <div class="grid grid-cols-[7.5rem_minmax(0,1fr)] gap-2">
                                    <select class="{{ $input }} min-w-0" wire:model.live="form.telefono_pais" aria-label="Prefijo del país">
                                        <option value="">—</option>
                                        @foreach($paisesLatam as $pais)
                                            <option value="{{ $pais['code'] }}">{{ $pais['phone_code'] }} {{ $pais['code'] }}</option>
                                        @endforeach
                                    </select>
                                    <input class="{{ $input }} min-w-0" type="tel" inputmode="numeric" wire:model="form.telefono_numero"
                                        maxlength="{{ $paisTelefonoSeleccionado['max_digits'] ?? 15 }}"
                                        placeholder="{{ $paisTelefonoSeleccionado['placeholder'] ?? 'Número local' }}">
                                </div>
                                <span class="block text-xs text-slate-500">Número local sin prefijo internacional.</span>
                            </label>
                        @endif
                    </fieldset>
                @endforeach

                <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                    <p class="mb-3 text-[10px] font-bold uppercase tracking-widest text-slate-500">Cargo y ubicación</p>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <label class="space-y-1 text-sm">Cargo
                            <input class="{{ $input }}" list="cargos-empleado" wire:model="form.cargo" placeholder="Ej: Cajero, Repartidor, Administrativo">
                            <datalist id="cargos-empleado">
                                <option value="Cajero">
                                <option value="Repartidor">
                                <option value="Administrativo">
                                <option value="Supervisor">
                                <option value="Bodega">
                            </datalist>
                            <span class="block text-xs text-slate-500">Dato laboral; no otorga permisos de acceso.</span>
                        </label>
                        <label class="space-y-1 text-sm">Almacén
                            <select class="{{ $input }}" wire:model="form.almacen_id">
                                <option value="">Sin almacén</option>
                                @foreach($almacenes as $opcion)
                                    <option value="{{ $opcion->id }}">{{ $opcion->nombre }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="space-y-1 text-sm">Estado
                            <input class="{{ $input }}" list="estados-empleado" wire:model="form.estado" required>
                            <datalist id="estados-empleado"><option value="activo"><option value="inactivo"><option value="licencia"><option value="vacaciones"></datalist>
                        </label>
                        <label class="space-y-1 text-sm">Foto
                            <input class="{{ $input }}" type="file" wire:model="foto" accept="image/*">
                        </label>
                    </div>
                </div>

                <fieldset class="space-y-3 rounded-xl border border-amber-200 bg-amber-50 p-4">
                    <legend class="px-1 text-[10px] font-bold uppercase tracking-widest text-amber-700">Acceso a la plataforma</legend>
                    @if($cuentaBloqueada)
                        <p class="rounded-lg border border-amber-300 bg-amber-100/60 p-3 text-xs text-amber-900" role="status">
                            Esta cuenta tiene un rol fuera de tu alcance. Puedes editar sus datos laborales, pero no puedes modificar su rol, contraseña ni acceso.
                        </p>
                    @endif
                    <label class="flex gap-2 text-sm text-amber-900"><input type="checkbox" wire:model.live="form.crear_usuario" @disabled($cuentaBloqueada)> Habilitar acceso</label>
                    <p class="text-xs text-amber-700">El rol define los permisos de plataforma. El cargo es solo informativo y no otorga acceso.</p>
                    @if($form['crear_usuario'])
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <label class="space-y-1 text-sm">Contraseña
                                <input class="{{ $input }}" type="password" wire:model="form.password" autocomplete="new-password" minlength="6" @disabled($cuentaBloqueada)>
                            </label>
                            <label class="space-y-1 text-sm">Rol de acceso
                                @if($cuentaBloqueada)
                                    <select class="{{ $input }}" disabled>
                                        <option>{{ $rolActualNombre ?: 'Sin rol asignado' }}</option>
                                    </select>
                                @elseif($roles->isEmpty())
                                    <select class="{{ $input }}" disabled>
                                        <option value="">Sin roles disponibles</option>
                                    </select>
                                    <span class="block text-xs text-amber-700">No hay roles disponibles dentro de tu alcance.</span>
                                @else
                                    <select class="{{ $input }}" wire:model.live="form.rol_id" required>
                                        <option value="">Seleccionar rol</option>
                                        @foreach($roles as $rol)
                                            <option value="{{ $rol->id }}">
                                                {{ $rol->name }}{{ $rol->name === \App\Models\Repartidor::defaultRole() ? ' (perfil de repartidor)' : '' }}
                                            </option>
                                        @endforeach
                                    </select>
                                @endif
                            </label>
                        </div>
                    @endif
                </fieldset>

                @if($esRepartidorSeleccionado)
                    <fieldset class="space-y-3 rounded-xl border border-emerald-200 bg-emerald-50 p-4">
                        <legend class="px-1 text-[10px] font-bold uppercase tracking-widest text-emerald-700">Vehículo del repartidor</legend>
                        <label class="flex gap-2 text-sm text-emerald-900">
                            <input type="checkbox" wire:model.live="form.usa_vehiculo_personal" @disabled($cuentaBloqueada)>
                            Usará vehículo personal
                        </label>

                        @if($form['usa_vehiculo_personal'] ?? false)
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                <label class="space-y-1 text-sm text-emerald-900">Tipo de vehículo
                                    <select class="{{ $input }}" wire:model="form.vehiculo_tipo" @disabled($cuentaBloqueada)>
                                        <option value="">Seleccionar tipo</option>
                                        @foreach(['bicicleta' => 'Bicicleta', 'moto' => 'Moto', 'auto' => 'Auto', 'camioneta' => 'Camioneta', 'pie' => 'A pie'] as $valorTipo => $etiquetaTipo)
                                            <option value="{{ $valorTipo }}">{{ $etiquetaTipo }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <label class="space-y-1 text-sm text-emerald-900">Marca
                                    <input class="{{ $input }}" wire:model="form.vehiculo_marca" maxlength="100" placeholder="Ej: Honda" @disabled($cuentaBloqueada)>
                                </label>
                                <label class="space-y-1 text-sm text-emerald-900">Modelo
                                    <input class="{{ $input }}" wire:model="form.vehiculo_modelo" maxlength="100" placeholder="Ej: CB 190" @disabled($cuentaBloqueada)>
                                </label>
                                <label class="space-y-1 text-sm text-emerald-900">Año
                                    <input class="{{ $input }}" type="number" min="1980" max="{{ now()->year + 1 }}" wire:model="form.vehiculo_anio" placeholder="Ej: 2022" @disabled($cuentaBloqueada)>
                                </label>
                                <label class="space-y-1 text-sm text-emerald-900">Color
                                    <input class="{{ $input }}" wire:model="form.vehiculo_color" maxlength="50" placeholder="Ej: Rojo" @disabled($cuentaBloqueada)>
                                </label>
                                <label class="space-y-1 text-sm text-emerald-900">Patente / Placa
                                    <input class="{{ $input }} uppercase" wire:model="form.vehiculo_patente" maxlength="20" placeholder="Ej: AB123CD" @disabled($cuentaBloqueada)>
                                </label>
                                <label class="space-y-1 text-sm text-emerald-900">Capacidad de carga (kg)
                                    <input class="{{ $input }}" type="number" min="0" step="0.01" wire:model="form.vehiculo_capacidad_carga" placeholder="Ej: 50" @disabled($cuentaBloqueada)>
                                </label>
                                <label class="space-y-1 text-sm text-emerald-900 sm:col-span-2">Fotos del vehículo
                                    <input class="{{ $input }}" type="file" wire:model="fotosVehiculo" accept="image/*" multiple @disabled($cuentaBloqueada)>
                                    <span class="block text-xs text-emerald-700">Hasta 5 imágenes JPG/PNG, máximo 4 MB cada una.</span>
                                </label>
                            </div>

                            @if($fotosVehiculoExistentes !== [])
                                <div class="space-y-2">
                                    <p class="text-xs font-semibold uppercase tracking-wide text-emerald-800">Fotos guardadas</p>
                                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                                        @foreach($fotosVehiculoExistentes as $indiceFoto => $rutaFoto)
                                            <div class="overflow-hidden rounded-lg border border-emerald-200 bg-white" wire:key="foto-vehiculo-existente-{{ $rutaFoto }}">
                                                <img class="h-24 w-full object-cover" src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($rutaFoto) }}" alt="Foto del vehículo {{ $indiceFoto + 1 }}">
                                                <button class="{{ $button }} mt-1 w-full justify-center text-xs" type="button" wire:click="quitarFotoVehiculo({{ $indiceFoto }})" @disabled($cuentaBloqueada)>Quitar</button>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            @endif

                            @if($fotosVehiculo !== [])
                                <div class="space-y-2">
                                    <p class="text-xs font-semibold uppercase tracking-wide text-emerald-800">Nuevas fotos por subir</p>
                                    <ul class="space-y-1 text-sm text-emerald-900">
                                        @foreach($fotosVehiculo as $indiceFoto => $archivoFoto)
                                            <li class="flex items-center justify-between gap-2 rounded-md border border-emerald-200 bg-white px-3 py-1.5" wire:key="foto-vehiculo-nueva-{{ $indiceFoto }}">
                                                <span class="truncate">{{ method_exists($archivoFoto, 'getClientOriginalName') ? $archivoFoto->getClientOriginalName() : 'Imagen '.($indiceFoto + 1) }}</span>
                                                <button class="text-xs text-destructive hover:underline" type="button" wire:click="quitarFotoNuevaVehiculo({{ $indiceFoto }})" @disabled($cuentaBloqueada)>Quitar</button>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif
                        @else
                            <label class="space-y-1 text-sm text-emerald-900">Vehículo de flota
                                <select class="{{ $input }}" wire:model="form.vehiculo_id" @disabled($cuentaBloqueada)>
                                    <option value="">Sin vehículo de flota</option>
                                    @foreach($vehiculos as $vehiculo)
                                        <option value="{{ $vehiculo->id }}">
                                            {{ $vehiculo->placa }}{{ $vehiculo->marca ? ' - '.$vehiculo->marca : '' }}{{ $vehiculo->modelo ? ' '.$vehiculo->modelo : '' }}
                                        </option>
                                    @endforeach
                                </select>
                            </label>
                        @endif

                        <label class="space-y-1 text-sm text-emerald-900">Capacidad máxima de pedidos simultáneos
                            <input class="{{ $input }} max-w-40" type="number" min="1" max="999" wire:model="form.capacidad_max" @disabled($cuentaBloqueada)>
                        </label>
                        <p class="text-xs text-emerald-700">
                            @if($form['usa_vehiculo_personal'] ?? false)
                                No se asignará un vehículo de la flota al repartidor.
                            @elseif($vehiculos->isEmpty())
                                No hay vehículos disponibles en la flota.
                            @else
                                Selecciona un vehículo disponible o marca que usará vehículo personal.
                            @endif
                        </p>
                        @error('form.vehiculo_id')
                            <p class="text-xs text-destructive" role="alert">{{ $message }}</p>
                        @enderror
                    </fieldset>
                @endif

                <label class="block space-y-1 text-sm rounded-xl border border-slate-200 bg-white p-4 shadow-sm">Notas<textarea class="{{ $input }}" rows="2" wire:model="form.notas"></textarea></label>

                @if($errors->any())
                    <ul class="list-inside list-disc rounded-xl border border-destructive/30 bg-destructive/5 p-3 text-sm text-destructive" role="alert">
                        @foreach($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>

            <footer class="flex shrink-0 flex-wrap items-center justify-end gap-2 border-t border-slate-200 bg-slate-50 px-4 py-4 sm:px-6">
                <button class="{{ $button }} w-full justify-center bg-white sm:w-auto" type="button" wire:click="cerrar">Cerrar</button>
                <button class="{{ $primary }} w-full justify-center sm:w-auto" type="submit" wire:loading.attr="disabled" wire:target="foto,guardar">
                    <span wire:loading.remove wire:target="foto,guardar">Guardar empleado</span>
                    <span wire:loading wire:target="foto,guardar">Guardando…</span>
                </button>
            </footer>
        </form>
    </section>
</div>
