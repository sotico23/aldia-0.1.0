<?php

namespace App\Http\Controllers\Backend;

use App\Actions\Delivery\CreateCompanyDriver;
use App\Actions\Delivery\SyncRepartidorVehiculo;
use App\Http\Controllers\Controller;
use App\Http\Requests\Backend\StoreRepartidorRequest;
use App\Models\Pedido;
use App\Models\Repartidor;
use App\Models\User;
use App\Scopes\OwnerScope;
use App\Support\RepartidorVehicleData;
use App\Support\RepartidorVehiclePhotos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RepartidorController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:delivery.repartidores.create', only: ['store']),
            new Middleware('permission:delivery.repartidores.edit', only: ['update']),
        ];
    }

    public function index(Request $request): Response
    {
        $ownerId = (int) $request->user()->getOwnerId();

        $activos = Pedido::query()
            ->withoutGlobalScope(OwnerScope::class)
            ->where('owner_id', $ownerId)
            ->whereIn('estado', ['preparando', 'enviado'])
            ->whereNotNull('repartidor_id')
            ->selectRaw('repartidor_id, count(*) as total')
            ->groupBy('repartidor_id')
            ->pluck('total', 'repartidor_id')
            ->all();

        $repartidores = Repartidor::query()
            ->with(['user:id,name,email', 'vehiculo:id,placa,marca,modelo'])
            ->orderBy('estado')
            ->orderBy('user_id')
            ->get()
            ->map(fn (Repartidor $repartidor) => [
                'id' => $repartidor->id,
                'user_id' => $repartidor->user_id,
                'nombre' => $repartidor->user?->name,
                'email' => $repartidor->user?->email,
                'estado' => $repartidor->estado,
                'radio_km' => (float) $repartidor->radio_km,
                'capacidad_max' => (int) $repartidor->capacidad_max,
                'comision_pct' => (float) $repartidor->comision_pct,
                'pedidos_activos' => (int) ($activos[$repartidor->user_id] ?? 0),
                'lat' => $repartidor->lat !== null ? (float) $repartidor->lat : null,
                'lng' => $repartidor->lng !== null ? (float) $repartidor->lng : null,
                'last_position_at' => $repartidor->last_position_at?->toISOString(),
                'usa_vehiculo_personal' => (bool) $repartidor->usa_vehiculo_personal,
                'vehiculo_tipo' => $repartidor->vehiculo_tipo,
                'vehiculo_marca' => $repartidor->vehiculo_marca,
                'vehiculo_modelo' => $repartidor->vehiculo_modelo,
                'vehiculo_anio' => $repartidor->vehiculo_anio,
                'vehiculo_color' => $repartidor->vehiculo_color,
                'vehiculo_patente' => $repartidor->vehiculo_patente,
                'vehiculo_capacidad_carga' => $repartidor->vehiculo_capacidad_carga !== null
                    ? (float) $repartidor->vehiculo_capacidad_carga
                    : null,
                'vehiculo_fotos' => collect($repartidor->vehiculo_fotos ?? [])
                    ->filter(fn (mixed $path): bool => is_string($path) && $path !== '')
                    ->map(fn (string $path): array => [
                        'path' => $path,
                        'url' => RepartidorVehiclePhotos::url($path),
                    ])
                    ->values()
                    ->all(),
                'vehiculo' => $repartidor->vehiculo ? [
                    'id' => $repartidor->vehiculo->id,
                    'placa' => $repartidor->vehiculo->placa,
                    'marca' => $repartidor->vehiculo->marca,
                    'modelo' => $repartidor->vehiculo->modelo,
                ] : null,
            ])
            ->values()
            ->all();

        $vinculados = Repartidor::query()->pluck('user_id');

        $candidatos = User::query()
            ->where(function ($query) use ($ownerId) {
                $query->where('creator_id', $ownerId)
                    ->orWhereHas('roles', fn ($roles) => $roles->where('name', Repartidor::defaultRole()));
            })
            ->whereNotIn('id', $vinculados)
            ->orderBy('name')
            ->get(['id', 'name', 'email'])
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ])
            ->values()
            ->all();

        return Inertia::render('Backend/Repartidores/Index', [
            'owner_id' => $ownerId,
            'repartidores' => $repartidores,
            'candidatos' => $candidatos,
        ]);
    }

    public function store(StoreRepartidorRequest $request, CreateCompanyDriver $createDriver): RedirectResponse|JsonResponse
    {
        $validated = $request->validated();
        $ownerId = (int) $request->user()->getOwnerId();
        $usaVehiculoPersonal = $request->boolean('usa_vehiculo_personal');
        $datosPersonales = [];
        $fotosNuevas = [];

        if ($usaVehiculoPersonal) {
            $fotosNuevas = RepartidorVehiclePhotos::store($validated['fotos_vehiculo'] ?? [], $ownerId);
            $datosPersonales = array_merge(
                RepartidorVehicleData::emptyPayload(),
                RepartidorVehicleData::payload($validated),
                ['vehiculo_fotos' => $fotosNuevas],
            );
        }

        try {
            $result = DB::transaction(function () use ($validated, $request, $usaVehiculoPersonal, $ownerId, $datosPersonales, $createDriver): array {
                $result = $createDriver->handle($validated, $request->user());

                app(SyncRepartidorVehiculo::class)->handle(
                    $result['repartidor'],
                    null,
                    $usaVehiculoPersonal,
                    $ownerId,
                    $datosPersonales,
                    (int) $validated['capacidad_max'],
                );

                return $result;
            });
        } catch (\Throwable $e) {
            RepartidorVehiclePhotos::delete($fotosNuevas);
            throw $e;
        }

        /** @var User $user */
        $user = $result['user'];
        $repartidor = $result['repartidor']->fresh();

        $payload = [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'creator_id' => $user->creator_id,
                'owner_id' => $user->owner_id,
                'roles' => $user->getRoleNames()->values(),
            ],
            'repartidor' => array_merge([
                'id' => $repartidor->id,
                'owner_id' => $repartidor->owner_id,
                'user_id' => $repartidor->user_id,
                'driver_type' => $repartidor->driver_type,
                'approval_status' => $repartidor->approval_status,
                'estado' => $repartidor->estado,
                'radio_km' => $repartidor->radio_km,
                'capacidad_max' => $repartidor->capacidad_max,
            ], [
                'vehiculo' => RepartidorVehicleData::present($repartidor),
            ]),
        ];

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Repartidor creado correctamente.',
                'data' => $payload,
            ], 201);
        }

        return back()->with('success', 'Repartidor creado correctamente.');
    }

    public function update(Request $request, Repartidor $repartidor): RedirectResponse
    {
        $validated = $request->validate(array_merge(
            RepartidorVehicleData::rules(),
            [
                'estado' => ['required', 'in:disponible,ocupado,offline'],
                'radio_km' => ['required', 'numeric', 'min:0.1', 'max:500'],
                'capacidad_max' => ['required', 'integer', 'min:1', 'max:999'],
                'comision_pct' => ['sometimes', 'numeric', 'min:0', 'max:100'],
                'usa_vehiculo_personal' => ['sometimes', 'boolean'],
            ],
        ), RepartidorVehicleData::messages());

        $ownerId = (int) $request->user()->getOwnerId();
        $usaVehiculoPersonal = $request->has('usa_vehiculo_personal')
            ? $request->boolean('usa_vehiculo_personal')
            : (bool) $repartidor->usa_vehiculo_personal;
        $fotosExistentes = is_array($repartidor->vehiculo_fotos) ? $repartidor->vehiculo_fotos : [];
        $fotosNuevas = [];
        $fotosEliminar = [];
        $datosPersonales = [];

        if ($usaVehiculoPersonal) {
            $solicitadasEliminar = $validated['vehiculo_fotos_eliminadas'] ?? [];
            $fotosEliminar = array_values(array_intersect($fotosExistentes, $solicitadasEliminar));
            $fotosRestantes = array_values(array_diff($fotosExistentes, $fotosEliminar));
            $archivosNuevos = $validated['fotos_vehiculo'] ?? [];

            if (count($fotosRestantes) + count($archivosNuevos) > RepartidorVehiclePhotos::MAX) {
                throw ValidationException::withMessages([
                    'fotos_vehiculo' => 'Puedes tener como máximo '.RepartidorVehiclePhotos::MAX.' fotos del vehículo.',
                ]);
            }

            $fotosNuevas = RepartidorVehiclePhotos::store($archivosNuevos, $ownerId);
            $datosPersonales = RepartidorVehicleData::payload($validated);
            $datosPersonales['vehiculo_fotos'] = array_values(array_unique(array_merge($fotosRestantes, $fotosNuevas)));
        } else {
            $fotosEliminar = $fotosExistentes;
            $datosPersonales = array_merge(RepartidorVehicleData::emptyPayload(), ['vehiculo_fotos' => []]);
        }

        $datosGenerales = [
            'estado' => $validated['estado'],
            'radio_km' => $validated['radio_km'],
        ];

        if (array_key_exists('comision_pct', $validated)) {
            $datosGenerales['comision_pct'] = $validated['comision_pct'];
        }

        try {
            DB::transaction(function () use (
                $repartidor,
                $datosGenerales,
                $usaVehiculoPersonal,
                $ownerId,
                $datosPersonales,
                $validated,
            ): void {
                $repartidor->update($datosGenerales);

                app(SyncRepartidorVehiculo::class)->handle(
                    $repartidor,
                    $repartidor->vehiculo_id ? (int) $repartidor->vehiculo_id : null,
                    $usaVehiculoPersonal,
                    $ownerId,
                    $datosPersonales,
                    (int) $validated['capacidad_max'],
                );
            });
        } catch (\Throwable $e) {
            RepartidorVehiclePhotos::delete($fotosNuevas);
            throw $e;
        }

        RepartidorVehiclePhotos::delete($fotosEliminar);

        return back()->with('success', 'Repartidor actualizado correctamente.');
    }
}
