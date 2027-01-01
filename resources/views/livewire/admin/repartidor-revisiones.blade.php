<div class="space-y-5">
    {{-- Flash --}}
    @if($flashMessage)
        <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            <span class="min-w-0 break-words">{{ $flashMessage }}</span>
            <button type="button" wire:click="$set('flashMessage', null)" class="shrink-0 text-xs font-semibold text-emerald-700 hover:underline">
                Cerrar
            </button>
        </div>
    @endif

    {{-- Encabezado --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">Revisión de Repartidores</h1>
            <p class="mt-1 text-xs text-slate-500 sm:text-sm">
                Revisa documentos, aprueba solicitudes y administra el acceso de los repartidores de RedCliente.
            </p>
        </div>
        <div class="shrink-0 text-xs text-slate-500">
            Total: <span class="font-semibold text-slate-900">{{ $stats['todos'] }}</span>
        </div>
    </div>

    {{-- Contadores por estado --}}
    <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-6">
        @foreach([
            ['key' => 'pending', 'label' => 'Pendientes', 'value' => $stats['pending'], 'class' => 'text-amber-600', 'icon' => '⏳'],
            ['key' => 'resubmitted', 'label' => 'Reenviados', 'value' => $stats['resubmitted'], 'class' => 'text-blue-600', 'icon' => '🔁'],
            ['key' => 'approved', 'label' => 'Aprobados', 'value' => $stats['approved'], 'class' => 'text-emerald-600', 'icon' => '✅'],
            ['key' => 'rejected', 'label' => 'Rechazados', 'value' => $stats['rejected'], 'class' => 'text-rose-600', 'icon' => '✖️'],
            ['key' => 'blocked', 'label' => 'Bloqueados', 'value' => $stats['blocked'], 'class' => 'text-slate-700', 'icon' => '🔒'],
            ['key' => 'todos', 'label' => 'Todos', 'value' => $stats['todos'], 'class' => 'text-indigo-600', 'icon' => '📋'],
        ] as $kpi)
            <button
                type="button"
                wire:click="setEstado('{{ $kpi['key'] }}')"
                class="min-w-0 rounded-xl border bg-white p-3 text-left shadow-xs transition hover:border-slate-400 {{ $estado === $kpi['key'] ? 'border-slate-900 ring-1 ring-slate-900' : 'border-slate-200' }}"
            >
                <div class="flex items-center gap-1.5 text-[11px] font-medium text-slate-500">
                    <span aria-hidden="true">{{ $kpi['icon'] }}</span>
                    <span class="truncate">{{ $kpi['label'] }}</span>
                </div>
                <div class="mt-1 text-xl font-bold {{ $kpi['class'] }}">{{ $kpi['value'] }}</div>
            </button>
        @endforeach
    </div>

    {{-- Filtros y buscador --}}
    <div class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-white p-3 sm:p-4">
        <div class="flex flex-wrap gap-1.5">
            @foreach($estados as $key => $label)
                <button
                    type="button"
                    wire:click="setEstado('{{ $key }}')"
                    class="max-w-full truncate rounded-lg px-3 py-1.5 text-xs font-semibold transition {{ $estado === $key ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}"
                >
                    {{ $label }} ({{ $stats[$key] ?? 0 }})
                </button>
            @endforeach
        </div>
        <div class="w-full sm:w-80">
            <input
                type="search"
                wire:model.live.debounce.350ms="busqueda"
                placeholder="Buscar por nombre, correo, RUT, teléfono o patente…"
                class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:outline-none"
            />
        </div>
    </div>

    {{-- Tabla (escritorio) --}}
    <div class="hidden overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xs md:block">
        <div class="overflow-x-auto">
            <table class="min-w-[900px] w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="px-4 py-3">Repartidor</th>
                        <th class="px-4 py-3">Contacto / RUT</th>
                        <th class="px-4 py-3">Estado</th>
                        <th class="px-4 py-3">Envíos</th>
                        <th class="px-4 py-3">Vehículo</th>
                        <th class="px-4 py-3 text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 bg-white">
                    @forelse($repartidores as $repartidor)
                        @php
                            $status = $repartidor->reviewStatus();
                            $badge = [
                                'pending' => 'bg-amber-100 text-amber-800',
                                'resubmitted' => 'bg-blue-100 text-blue-800',
                                'approved' => 'bg-emerald-100 text-emerald-800',
                                'rejected' => 'bg-rose-100 text-rose-800',
                                'blocked' => 'bg-slate-200 text-slate-800',
                            ][$status] ?? 'bg-slate-100 text-slate-700';
                        @endphp
                        <tr wire:key="rev-row-{{ $repartidor->id }}" class="hover:bg-slate-50/70">
                            <td class="px-4 py-3">
                                <div class="font-medium text-slate-900">{{ $repartidor->user?->name ?? 'Sin nombre' }}</div>
                                <div class="text-xs text-slate-500">Registro: {{ $repartidor->created_at?->format('d/m/Y') }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="break-all text-xs text-slate-700">{{ $repartidor->user?->email ?? '—' }}</div>
                                <div class="text-xs text-slate-500">{{ $repartidor->user?->rut ?? '—' }} · {{ $repartidor->user?->telefono ?? '—' }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $badge }}">
                                    {{ $repartidor->reviewStatusLabel() }}
                                </span>
                                @if($status === 'rejected' && $repartidor->rejected_reason)
                                    <div class="mt-1 max-w-[220px] truncate text-xs text-rose-600" title="{{ $repartidor->rejected_reason }}">
                                        Motivo: {{ $repartidor->rejected_reason }}
                                    </div>
                                @endif
                                @if($status === 'blocked' && $repartidor->blocked_reason)
                                    <div class="mt-1 max-w-[220px] truncate text-xs text-slate-600" title="{{ $repartidor->blocked_reason }}">
                                        Motivo: {{ $repartidor->blocked_reason }}
                                    </div>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-700">
                                @if((int) ($repartidor->resubmission_count ?? 0) > 0)
                                    <span class="font-semibold text-blue-700">{{ (int) $repartidor->resubmission_count }} reenvío(s)</span>
                                    <div class="text-slate-500">{{ $repartidor->resubmitted_at?->format('d/m/Y H:i') }}</div>
                                @else
                                    <span class="text-slate-400">Sin reenvíos</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-700">
                                <div>{{ $repartidor->vehiculo_tipo ?? '—' }}</div>
                                @if($repartidor->usa_vehiculo_personal)
                                    <div class="text-slate-500">
                                        {{ trim(($repartidor->vehiculo_marca ?? '').' '.($repartidor->vehiculo_modelo ?? '')) ?: 'Vehículo personal' }}
                                        @if($repartidor->vehiculo_patente)
                                            · {{ $repartidor->vehiculo_patente }}
                                        @endif
                                    </div>
                                @else
                                    <div class="text-slate-500">{{ $repartidor->vehiculo?->placa ?? '—' }}</div>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap justify-end gap-1.5">
                                    @role('Master')
                                        <button type="button" wire:click="verDetalle({{ $repartidor->id }})" class="rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                                            Revisar
                                        </button>
                                        @if($status === 'pending' || $status === 'resubmitted' || $status === 'rejected')
                                            <button type="button" wire:click="aprobar({{ $repartidor->id }})" wire:confirm="¿Aprobar a {{ $repartidor->user?->name ?? 'este repartidor' }}?" wire:loading.attr="disabled" class="rounded-md bg-emerald-600 px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700 disabled:opacity-50">
                                                Aprobar
                                            </button>
                                            <button type="button" wire:click="abrirAccion({{ $repartidor->id }}, 'rechazar')" class="rounded-md border border-rose-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-50">
                                                Rechazar
                                            </button>
                                        @endif
                                        @if($status === 'blocked')
                                            <button type="button" wire:click="desbloquear({{ $repartidor->id }})" wire:confirm="¿Desbloquear a {{ $repartidor->user?->name ?? 'este repartidor' }}?" class="rounded-md bg-slate-900 px-2.5 py-1.5 text-xs font-semibold text-white hover:bg-slate-800">
                                                Desbloquear
                                            </button>
                                        @else
                                            <button type="button" wire:click="abrirAccion({{ $repartidor->id }}, 'bloquear')" class="rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                                                Bloquear
                                            </button>
                                        @endif
                                    @else
                                        <span class="text-xs text-slate-400">Solo lectura</span>
                                    @endrole
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-10 text-center text-sm text-slate-500">No hay repartidores que coincidan con los filtros.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-slate-200 px-4 py-3">
            {{ $repartidores->links() }}
        </div>
    </div>

    {{-- Tarjetas/Accordion (móvil) --}}
    <div class="space-y-2 md:hidden">
        @forelse($repartidores as $repartidor)
            @php
                $status = $repartidor->reviewStatus();
                $badge = [
                    'pending' => 'bg-amber-100 text-amber-800',
                    'resubmitted' => 'bg-blue-100 text-blue-800',
                    'approved' => 'bg-emerald-100 text-emerald-800',
                    'rejected' => 'bg-rose-100 text-rose-800',
                    'blocked' => 'bg-slate-200 text-slate-800',
                ][$status] ?? 'bg-slate-100 text-slate-700';
            @endphp
            <details wire:key="rev-card-{{ $repartidor->id }}" class="min-w-0 rounded-xl border border-slate-200 bg-white p-3 shadow-xs" @if($detalleId === $repartidor->id) open @endif>
                <summary class="flex cursor-pointer list-none items-start justify-between gap-2">
                    <div class="min-w-0">
                        <div class="truncate text-sm font-semibold text-slate-900">{{ $repartidor->user?->name ?? 'Sin nombre' }}</div>
                        <div class="truncate text-xs text-slate-500">{{ $repartidor->user?->rut ?? '—' }} · {{ $repartidor->vehiculo_tipo ?? '—' }}</div>
                    </div>
                    <span class="shrink-0 rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $badge }}">
                        {{ $repartidor->reviewStatusLabel() }}
                    </span>
                </summary>

                <div class="mt-3 min-w-0 space-y-2 border-t border-slate-100 pt-3 text-xs">
                    <div class="min-w-0 break-words text-slate-700">{{ $repartidor->user?->email ?? '—' }}</div>
                    <div class="text-slate-500">Teléfono: {{ $repartidor->user?->telefono ?? '—' }}</div>
                    @if((int) ($repartidor->resubmission_count ?? 0) > 0)
                        <div class="font-semibold text-blue-700">{{ (int) $repartidor->resubmission_count }} reenvío(s) · {{ $repartidor->resubmitted_at?->format('d/m/Y H:i') }}</div>
                    @endif
                    @if($status === 'rejected' && $repartidor->rejected_reason)
                        <div class="break-words text-rose-600">Motivo: {{ $repartidor->rejected_reason }}</div>
                    @endif
                    @if($status === 'blocked' && $repartidor->blocked_reason)
                        <div class="break-words text-slate-700">Motivo: {{ $repartidor->blocked_reason }}</div>
                    @endif

                    <div class="flex flex-wrap gap-1.5 pt-1">
                        @role('Master')
                            <button type="button" wire:click="verDetalle({{ $repartidor->id }})" class="rounded-md border border-slate-300 px-2.5 py-1.5 text-xs font-semibold text-slate-700">Ver documentos</button>
                            @if($status === 'pending' || $status === 'resubmitted' || $status === 'rejected')
                                <button type="button" wire:click="aprobar({{ $repartidor->id }})" wire:confirm="¿Aprobar este repartidor?" class="rounded-md bg-emerald-600 px-2.5 py-1.5 text-xs font-semibold text-white">Aprobar</button>
                                <button type="button" wire:click="abrirAccion({{ $repartidor->id }}, 'rechazar')" class="rounded-md border border-rose-300 px-2.5 py-1.5 text-xs font-semibold text-rose-700">Rechazar</button>
                            @endif
                            @if($status === 'blocked')
                                <button type="button" wire:click="desbloquear({{ $repartidor->id }})" wire:confirm="¿Desbloquear este repartidor?" class="rounded-md bg-slate-900 px-2.5 py-1.5 text-xs font-semibold text-white">Desbloquear</button>
                            @else
                                <button type="button" wire:click="abrirAccion({{ $repartidor->id }}, 'bloquear')" class="rounded-md border border-slate-300 px-2.5 py-1.5 text-xs font-semibold text-slate-700">Bloquear</button>
                            @endif
                        @else
                            <span class="text-xs text-slate-400">Solo lectura</span>
                        @endrole
                    </div>
                </div>
            </details>
        @empty
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-10 text-center text-sm text-slate-500">
                No hay repartidores que coincidan con los filtros.
            </div>
        @endforelse
        <div class="pt-2">{{ $repartidores->links() }}</div>
    </div>

    {{-- Modal: motivo de rechazo / bloqueo --}}
    @if($accionId && in_array($accion, ['rechazar', 'bloquear'], true))
        <div class="fixed inset-0 z-50 flex items-end justify-center bg-slate-900/50 p-0 sm:items-center sm:p-4" wire:click.self="cerrarAccion">
            <div class="w-full max-w-lg rounded-t-2xl bg-white p-5 shadow-xl sm:rounded-2xl" wire:click.stop>
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-base font-bold text-slate-900">
                        {{ $accion === 'rechazar' ? 'Rechazar repartidor' : 'Bloquear repartidor' }}
                    </h2>
                    <button type="button" wire:click="cerrarAccion" class="rounded-md p-1 text-slate-500 hover:bg-slate-100" aria-label="Cerrar">✕</button>
                </div>
                <p class="mt-1 text-xs text-slate-500">
                    {{ $accion === 'rechazar' ? 'El motivo será visible para que el repartidor corrija y reenvíe sus documentos.' : 'El repartidor no podrá operar mientras esté bloqueado.' }}
                </p>

                <div class="mt-4 space-y-1">
                    <label for="motivo-revision" class="block text-xs font-semibold text-slate-700">
                        Motivo {{ $accion === 'bloquear' ? '(obligatorio)' : '(opcional)' }}
                    </label>
                    <textarea
                        id="motivo-revision"
                        wire:model="motivo"
                        rows="4"
                        maxlength="500"
                        class="w-full resize-none rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-500 focus:outline-none"
                        placeholder="Describe qué debe corregir o el motivo del bloqueo…"
                    ></textarea>
                    @error('motivo') <p class="text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>

                <div class="mt-4 flex flex-wrap justify-end gap-2">
                    <button type="button" wire:click="cerrarAccion" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Cancelar</button>
                    <button
                        type="button"
                        wire:click="{{ $accion === 'rechazar' ? 'rechazar' : 'bloquear' }}"
                        wire:loading.attr="disabled"
                        class="rounded-lg px-4 py-2 text-sm font-semibold text-white disabled:opacity-50 {{ $accion === 'rechazar' ? 'bg-rose-600 hover:bg-rose-700' : 'bg-slate-900 hover:bg-slate-800' }}"
                    >
                        Confirmar {{ $accion === 'rechazar' ? 'rechazo' : 'bloqueo' }}
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- Modal: detalle y documentos --}}
    @if($detalle)
        <div class="fixed inset-0 z-50 flex items-end justify-center bg-slate-900/50 p-0 sm:items-center sm:p-4" wire:click.self="cerrarDetalle">
            <div class="max-h-[92dvh] w-full max-w-3xl overflow-y-auto rounded-t-2xl bg-white p-5 shadow-xl sm:rounded-2xl" wire:click.stop>
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 class="text-base font-bold text-slate-900 sm:text-lg">Revisión de {{ $detalle->user?->name ?? 'repartidor' }}</h2>
                        <p class="text-xs text-slate-500">{{ $detalle->reviewStatusLabel() }} · Registro {{ $detalle->created_at?->format('d/m/Y') }}</p>
                    </div>
                    <button type="button" wire:click="cerrarDetalle" class="shrink-0 rounded-md p-1 text-slate-500 hover:bg-slate-100" aria-label="Cerrar">✕</button>
                </div>

                @if($detalle->rejected_reason)
                    <div class="mt-3 break-words rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-800">
                        <span class="font-semibold">Motivo de rechazo:</span> {{ $detalle->rejected_reason }}
                    </div>
                @endif
                @if($detalle->blocked_reason)
                    <div class="mt-3 break-words rounded-lg border border-slate-300 bg-slate-100 px-3 py-2 text-xs text-slate-800">
                        <span class="font-semibold">Motivo de bloqueo:</span> {{ $detalle->blocked_reason }}
                    </div>
                @endif

                <div class="mt-4 grid grid-cols-1 gap-3 text-xs sm:grid-cols-2 lg:grid-cols-3">
                    <div class="min-w-0 rounded-lg border border-slate-200 p-3">
                        <p class="font-semibold text-slate-900">Datos personales</p>
                        <p class="mt-1 break-words text-slate-600">Correo: {{ $detalle->user?->email ?? '—' }}</p>
                        <p class="text-slate-600">RUT: {{ $detalle->user?->rut ?? '—' }}</p>
                        <p class="text-slate-600">Teléfono: {{ $detalle->user?->telefono ?? '—' }}</p>
                    </div>
                    <div class="min-w-0 rounded-lg border border-slate-200 p-3">
                        <p class="font-semibold text-slate-900">Empresa y consentimiento</p>
                        <p class="mt-1 break-words text-slate-600">
                            Código de empresa:
                            @if($empresa)
                                <span class="font-semibold text-slate-900">{{ $empresa->name }}</span>
                                <span class="text-slate-500">(ID {{ $empresa->id }})</span>
                            @else
                                <span class="text-slate-500">Independiente / Sin código</span>
                            @endif
                        </p>
                        <p class="mt-1 break-words text-slate-600">
                            Consentimiento de verificación de antecedentes y tratamiento de datos:
                            @if($consentimiento['aceptado'])
                                <span class="font-semibold text-emerald-700">Aceptado</span>
                                @if($consentimiento['fecha'])
                                    <span class="text-slate-500">({{ $consentimiento['fecha'] }})</span>
                                @endif
                            @else
                                <span class="font-semibold text-amber-700">No registrado</span>
                            @endif
                        </p>
                    </div>
                    <div class="min-w-0 rounded-lg border border-slate-200 p-3">
                        <p class="font-semibold text-slate-900">Vehículo y cobertura</p>
                        <p class="mt-1 text-slate-600">Tipo: {{ $detalle->vehiculo_tipo ?: '—' }}</p>
                        <p class="text-slate-600">Uso: {{ $detalle->usa_vehiculo_personal ? 'Vehículo personal' : ($detalle->vehiculo_id ? 'Vehículo de flota' : 'Sin asignar') }}</p>
                        @if($detalle->usa_vehiculo_personal)
                            <p class="text-slate-600">Marca: {{ $detalle->vehiculo_marca ?: '—' }}</p>
                            <p class="text-slate-600">Modelo: {{ $detalle->vehiculo_modelo ?: '—' }}</p>
                            <p class="text-slate-600">Año: {{ $detalle->vehiculo_anio ?: '—' }}</p>
                            <p class="text-slate-600">Color: {{ $detalle->vehiculo_color ?: '—' }}</p>
                        @endif
                        <p class="text-slate-600">Patente: {{ $detalle->vehiculo_patente ?: ($detalle->vehiculo?->placa ?: '—') }}</p>
                        @if($detalle->usa_vehiculo_personal)
                            <p class="text-slate-600">Capacidad de carga: {{ $detalle->vehiculo_capacidad_carga !== null ? rtrim(rtrim(number_format((float) $detalle->vehiculo_capacidad_carga, 2, '.', ''), '0'), '.').' kg' : '—' }}</p>
                        @endif
                        <p class="text-slate-600">Capacidad de pedidos: {{ $detalle->capacidad_max ?? 1 }}</p>
                        <p class="text-slate-600">Radio: {{ $detalle->radio_km !== null ? $detalle->radio_km.' km' : '—' }}</p>
                        <p class="text-slate-600">Antecedentes: {{ $detalle->antecedentes_aceptados_at ? 'Aceptados' : 'Pendientes' }}</p>
                    </div>
                </div>

                @if(! empty($detalle->vehiculo_fotos))
                    <div class="mt-4">
                        <p class="text-xs font-semibold text-slate-900">Fotos del vehículo personal</p>
                        <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4">
                            @foreach($detalle->vehiculo_fotos as $rutaFoto)
                                <a href="{{ \App\Support\RepartidorVehiclePhotos::url($rutaFoto) }}" target="_blank" rel="noopener noreferrer" class="block overflow-hidden rounded-lg border border-slate-200">
                                    <img src="{{ \App\Support\RepartidorVehiclePhotos::url($rutaFoto) }}" alt="Foto del vehículo personal" class="h-24 w-full object-cover" loading="lazy">
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div class="mt-4">
                    <p class="text-xs font-semibold text-slate-900">
                        Documentos enviados
                        <span class="font-normal text-slate-500">({{ collect($documentos)->where('enviado', true)->count() }}/{{ count($documentos) }})</span>
                    </p>
                    <ul class="mt-2 space-y-1.5">
                        @foreach($documentos as $documento)
                            <li class="flex flex-wrap items-center justify-between gap-2 rounded-lg border px-3 py-2 text-xs {{ $documento['enviado'] ? 'border-slate-200' : 'border-dashed border-slate-300 bg-slate-50' }}">
                                <span class="min-w-0 break-words text-slate-700">
                                    {{ $documento['label'] }}
                                    @if($documento['requerido'])
                                        <span class="ml-1 rounded bg-amber-100 px-1 py-0.5 text-[10px] font-semibold uppercase text-amber-700">requerido</span>
                                    @endif
                                    @if($documento['enviado'] && $documento['nombre'])
                                        <span class="block truncate text-[11px] text-slate-500">{{ $documento['nombre'] }}</span>
                                    @endif
                                </span>
                                @if($documento['enviado'])
                                    @if($documento['url'])
                                        <a href="{{ $documento['url'] }}" target="_blank" rel="noopener noreferrer" class="shrink-0 font-semibold text-blue-700 hover:underline">Abrir</a>
                                    @else
                                        <span class="shrink-0 font-semibold text-amber-600">Archivo no disponible</span>
                                    @endif
                                @else
                                    <span class="shrink-0 font-semibold {{ $documento['requerido'] ? 'text-rose-600' : 'text-slate-400' }}">No enviado</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>

                @role('Master')
                    <div class="mt-5 flex flex-wrap justify-end gap-2 border-t border-slate-100 pt-4">
                        @if($detalle->reviewStatus() === 'blocked')
                            <button type="button" wire:click="desbloquear({{ $detalle->id }})" class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white">Desbloquear</button>
                        @else
                            <button type="button" wire:click="abrirAccion({{ $detalle->id }}, 'bloquear')" class="rounded-lg border border-slate-300 px-4 py-2 text-sm font-semibold text-slate-700">Bloquear</button>
                        @endif
                        <button type="button" wire:click="abrirAccion({{ $detalle->id }}, 'rechazar')" class="rounded-lg border border-rose-300 px-4 py-2 text-sm font-semibold text-rose-700">Rechazar</button>
                        <button type="button" wire:click="aprobar({{ $detalle->id }})" wire:confirm="¿Aprobar este repartidor?" wire:loading.attr="disabled" class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50">Aprobar</button>
                    </div>
                @endrole
            </div>
        </div>
    @endif
</div>
