<?php

namespace App\Http\Controllers\Backend;

use App\Exports\ConductoresExport;
use App\Helpers\SearchHelper;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Traits\HasBulkOperations;
use App\Imports\ConductoresImport;
use App\Models\Conductor;
use App\Models\Empleado;
use App\Models\Vehiculo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ConductorController extends Controller implements HasMiddleware
{
    use HasBulkOperations;

    public static function middleware(): array
    {
        return [
            new Middleware('permission:flota.conductores.create', only: ['create', 'store']),
            new Middleware('permission:flota.conductores.edit', only: ['edit', 'update']),
            new Middleware('permission:flota.conductores.delete', only: ['destroy']),
            new Middleware('permission:flota.conductores.export', only: ['exportCsv', 'exportExcel']),
            new Middleware('permission:flota.conductores.import', only: ['importCsv', 'importExcel']),
        ];
    }

    public function index(Request $request): Response
    {
        $ownerId = (int) $request->user()->getOwnerId();

        $query = Conductor::query()->with('vehiculo:id,placa,marca,modelo,tipo,estado');

        if ($request->filled('search')) {
            $search = SearchHelper::escapeLike($request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('nombre', 'like', "%{$search}%")
                    ->orWhere('rut', 'like', "%{$search}%")
                    ->orWhere('licencia', 'like', "%{$search}%");
            });
        }

        if ($request->filled('estado')) {
            $query->where(fn ($q) => $q->where('estado', $request->input('estado')));
        }

        $conductores = $query->orderBy('nombre')->paginate(15)->withQueryString();

        $vehiculos = Vehiculo::query()
            ->where('owner_id', $ownerId)
            ->with('conductor:id,nombre,vehiculo_id')
            ->orderBy('placa')
            ->get(['id', 'placa', 'marca', 'modelo', 'tipo', 'estado'])
            ->map(fn (Vehiculo $vehiculo) => [
                'id' => $vehiculo->id,
                'placa' => $vehiculo->placa,
                'marca' => $vehiculo->marca,
                'modelo' => $vehiculo->modelo,
                'tipo' => $vehiculo->tipo,
                'estado' => $vehiculo->estado,
                'asignado_a' => $vehiculo->conductor?->nombre,
            ])
            ->values();

        return Inertia::render('Backend/Conductores/Index', [
            'conductores' => $conductores,
            'empleados' => Empleado::orderBy('nombre')->get(['id', 'nombre', 'apellido', 'rut', 'email', 'telefono']),
            'vehiculos' => $vehiculos,
            'filters' => $request->only(['search', 'estado']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $ownerId = (int) $request->user()->getOwnerId();

        if ($request->has('rut') && $request->rut) {
            $request->merge(['rut' => strtoupper(trim($request->rut))]);
        }

        $vehiculosDisponibles = Vehiculo::query()
            ->where('owner_id', $ownerId)
            ->where('estado', 'disponible')
            ->pluck('id')
            ->all();

        $validated = $request->validate([
            'empleado_id' => 'nullable|exists:empleados,id',
            'vehiculo_id' => ['nullable', 'integer', Rule::in($vehiculosDisponibles)],
            'nombre' => 'required|string|max:255',
            'rut' => 'nullable|string|max:20|unique:conductores,rut',
            'licencia' => 'nullable|string|max:50',
            'telefono' => 'nullable|string|max:50',
            'email' => 'nullable|email',
            'estado' => 'required|string|max:50',
            'notas' => 'nullable|string',
        ], [
            'vehiculo_id.in' => 'El vehículo seleccionado no está disponible o no pertenece a tu empresa.',
        ]);

        try {
            DB::transaction(function () use ($validated, $ownerId) {
                Conductor::create($validated);

                if (! empty($validated['vehiculo_id'])) {
                    Vehiculo::query()
                        ->where('owner_id', $ownerId)
                        ->where('id', $validated['vehiculo_id'])
                        ->update(['estado' => 'en_ruta']);
                }
            });

            return redirect()->route('conductores.index')->with('success', 'Conductor registrado exitosamente.');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Error al registrar el conductor: '.$e->getMessage());
        }
    }

    public function update(Request $request, Conductor $conductore): RedirectResponse
    {
        $ownerId = (int) $request->user()->getOwnerId();

        if ($request->filled('rut')) {
            $request->merge(['rut' => strtoupper(trim($request->rut))]);
        }

        $vehiculosDisponibles = Vehiculo::query()
            ->where('owner_id', $ownerId)
            ->where('estado', 'disponible')
            ->pluck('id')
            ->all();

        if ($conductore->vehiculo_id) {
            $vehiculosDisponibles[] = (int) $conductore->vehiculo_id;
        }

        $rules = [
            'empleado_id' => 'sometimes|nullable|exists:empleados,id',
            'vehiculo_id' => ['sometimes', 'nullable', 'integer', Rule::in($vehiculosDisponibles)],
            'nombre' => 'sometimes|string|max:255',
            'rut' => 'sometimes|nullable|string|max:20|unique:conductores,rut,'.$conductore->id,
            'licencia' => 'sometimes|nullable|string|max:50',
            'telefono' => 'sometimes|nullable|string|max:50',
            'email' => 'sometimes|nullable|email',
            'estado' => 'sometimes|nullable|string|in:activo,inactivo,licencia_vencida',
            'notas' => 'sometimes|nullable|string',
        ];

        $validated = $request->validate($rules, [
            'vehiculo_id.in' => 'El vehículo seleccionado no está disponible o no pertenece a tu empresa.',
        ]);

        $cambiaVehiculo = $request->has('vehiculo_id');
        $nuevoVehiculoId = isset($validated['vehiculo_id']) && $validated['vehiculo_id'] !== null
            ? (int) $validated['vehiculo_id']
            : null;
        unset($validated['vehiculo_id']);

        $toSave = array_map(fn ($v) => $v === '' ? null : $v, $validated);
        $toSave = array_filter($toSave, fn ($v) => $v !== null);

        try {
            DB::transaction(function () use ($conductore, $toSave, $cambiaVehiculo, $nuevoVehiculoId, $ownerId) {
                if (! empty($toSave)) {
                    $conductore->update($toSave);
                }

                if ($cambiaVehiculo) {
                    $this->sincronizarVehiculo($conductore, $nuevoVehiculoId, $ownerId);
                }
            });

            return redirect()->route('conductores.index')->with('success', 'Conductor actualizado exitosamente.');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'Error al actualizar el conductor: '.$e->getMessage());
        }
    }

    public function destroy(Conductor $conductore): RedirectResponse
    {
        try {
            DB::transaction(function () use ($conductore) {
                if ($conductore->vehiculo_id) {
                    Vehiculo::query()
                        ->where('owner_id', $conductore->owner_id)
                        ->where('id', $conductore->vehiculo_id)
                        ->update(['estado' => 'disponible']);
                }

                $conductore->delete();
            });

            return redirect()->route('conductores.index')->with('success', 'Conductor eliminado correctamente.');
        } catch (\Exception $e) {
            return redirect()->back()->with('error', 'No se pudo eliminar el conductor: '.$e->getMessage());
        }
    }

    /**
     * Sincroniza el vehículo asignado al conductor y su disponibilidad.
     */
    private function sincronizarVehiculo(Conductor $conductor, ?int $nuevoVehiculoId, int $ownerId): void
    {
        $anteriorId = $conductor->vehiculo_id ? (int) $conductor->vehiculo_id : null;

        if ($anteriorId === $nuevoVehiculoId) {
            return;
        }

        if ($anteriorId !== null) {
            Vehiculo::query()
                ->where('owner_id', $ownerId)
                ->where('id', $anteriorId)
                ->update(['estado' => 'disponible']);
        }

        if ($nuevoVehiculoId !== null) {
            Vehiculo::query()
                ->where('owner_id', $ownerId)
                ->where('id', $nuevoVehiculoId)
                ->update(['estado' => 'en_ruta']);
        }

        $conductor->vehiculo_id = $nuevoVehiculoId;
        $conductor->save();
    }

    public function simularTracking(Conductor $conductor): RedirectResponse
    {
        $latitud = -33.4489 + (rand(-100, 100) / 1000);
        $longitud = -70.6693 + (rand(-100, 100) / 1000);

        $conductor->update([
            'lat' => $latitud,
            'lng' => $longitud,
            'ultima_actualizacion' => now(),
        ]);

        return redirect()->back()->with('success', 'Ubicacion simulate');
    }

    public function limpiarTracking(Conductor $conductor): RedirectResponse
    {
        $conductor->update([
            'lat' => null,
            'lng' => null,
            'ultima_actualizacion' => null,
        ]);

        return redirect()->back()->with('success', 'Ubicacion limpiada');
    }

    protected function getExportClass(array $filters): object
    {
        return new ConductoresExport($filters);
    }

    protected function getImportClass(): object
    {
        return new ConductoresImport;
    }
}
