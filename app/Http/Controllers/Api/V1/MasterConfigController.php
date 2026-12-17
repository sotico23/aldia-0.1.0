<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\MasterAppConfig;
use App\Models\Pedido;
use App\Models\Repartidor;
use App\Models\RoadReport;
use App\Scopes\OwnerScope;
use App\Support\ApkBranding;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class MasterConfigController extends Controller
{
    /**
     * Retorna el panel de rendimiento y métricas del sistema (Solo Rol Master / Super Admin).
     *
     * GET /api/v1/master/dashboard
     */
    public function dashboard(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user || (! $user->hasRole('Master') && ! $user->hasRole('Super Admin'))) {
            return response()->json([
                'message' => 'Acceso denegado. Se requiere rol Master para acceder al panel de administración global.',
            ], 403);
        }

        $flota = Repartidor::withoutGlobalScope(OwnerScope::class);
        $totalRepartidores = (clone $flota)->count();
        $repartidoresOnline = (clone $flota)->where('is_online', true)->count();
        $repartidoresPendientes = (clone $flota)->where('approval_status', Repartidor::APPROVAL_PENDING)->count();
        $repartidoresAprobados = (clone $flota)->where('approval_status', Repartidor::APPROVAL_APPROVED)->count();

        $pedidos = Pedido::withoutGlobalScope(OwnerScope::class);
        $pedidosActivos = (clone $pedidos)->whereNotNull('repartidor_id')
            ->where('estado', 'enviado')->whereNotNull('hora_recogido')->count();
        $poolPedidos = (clone $pedidos)->disponibleEnPool()->count();
        $inicio = today();
        $totalEntregasHoy = (clone $pedidos)->whereNotNull('repartidor_id')
            ->where('estado', 'entregado')->where('hora_entregado', '>=', $inicio)
            ->where('hora_entregado', '<', $inicio->copy()->addDay())->count();

        // Reportes viales activos en las últimas 6 horas
        $reportesVialesActivos = RoadReport::where('is_active', true)
            ->where('created_at', '>=', now()->subHours(6))
            ->count();

        // Estado del sistema y rendimiento
        $dbConnected = true;
        try {
            DB::connection()->getPdo();
        } catch (\Throwable $e) {
            $dbConnected = false;
        }

        $memoryUsage = function_exists('memory_get_usage')
            ? round(memory_get_usage(true) / 1024 / 1024, 2).' MB'
            : 'N/A';

        return response()->json([
            'metrics' => [
                'repartidores' => [
                    'total' => $totalRepartidores,
                    'online' => $repartidoresOnline,
                    'pendientes' => $repartidoresPendientes,
                    'aprobados' => $repartidoresAprobados,
                ],
                'pedidos' => [
                    'activos' => $pedidosActivos,
                    'pool' => $poolPedidos,
                    'entregas_hoy' => $totalEntregasHoy,
                ],
                'reportes_viales_activos' => $reportesVialesActivos,
                'rendimiento_sistema' => [
                    'database_status' => $dbConnected ? 'online' : 'error',
                    'websocket_reverb' => 'unknown',
                    'memory_usage' => $memoryUsage,
                    'php_version' => PHP_VERSION,
                    'environment' => config('app.env'),
                ],
            ],
            'config' => MasterAppConfig::getConfig(),
        ]);
    }

    /**
     * Retorna la configuración master actual.
     *
     * GET /api/v1/master/config
     */
    public function getConfig(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user || (! $user->hasRole('Master') && ! $user->hasRole('Super Admin'))) {
            return response()->json([
                'message' => 'Acceso denegado. Se requiere rol Master.',
            ], 403);
        }

        return response()->json([
            'config' => MasterAppConfig::getConfig(),
        ]);
    }

    /**
     * Actualiza la configuración master del app y formulario de registro.
     *
     * POST /api/v1/master/config
     */
    public function updateConfig(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user || (! $user->hasRole('Master') && ! $user->hasRole('Super Admin'))) {
            return response()->json([
                'message' => 'Acceso denegado. Se requiere rol Master.',
            ], 403);
        }

        $validated = $request->validate([
            'app_name' => ['nullable', 'string', 'max:100'],
            'require_rut' => ['nullable', 'boolean'],
            'require_vehicle' => ['nullable', 'boolean'],
            'default_coverage_radius_km' => ['nullable', 'numeric', 'min:1', 'max:100'],
            'default_commission_pct' => ['sometimes', 'numeric', 'decimal:0,2', 'min:0', 'max:100'],
            'require_manual_approval' => ['nullable', 'boolean'],
            'registration_success_message' => ['nullable', 'string', 'max:255'],
            'terms_conditions_url' => ['nullable', 'string', 'max:255'],
            'app_icon' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp,svg', 'max:2048'],
            'app_icon_url' => ['nullable', 'string', 'max:255'],
        ]);

        $config = MasterAppConfig::getConfig();

        if ($request->hasFile('app_icon')) {
            $path = $request->file('app_icon')->store('branding', 'public');
            $validated['app_icon_url'] = Storage::disk('public')->url($path);
        }

        DB::transaction(function () use ($config, $validated): void {
            $locked = MasterAppConfig::query()->lockForUpdate()->findOrFail($config->id);
            $locked->update(array_filter($validated, fn ($val) => $val !== null));

            if (isset($validated['default_commission_pct'])) {
                Repartidor::withoutGlobalScope(OwnerScope::class)
                    ->where(function ($query) use ($validated) {
                        $query->whereNull('comision_pct')->orWhere('comision_pct', '!=', $validated['default_commission_pct']);
                    })->update(['comision_pct' => $validated['default_commission_pct']]);
            }
        });

        return response()->json([
            'message' => 'Configuración Master actualizada correctamente',
            'config' => $config->fresh(),
        ]);
    }

    /**
     * Endpoint público / autenticado para consultar la configuración de marca y registro de la app.
     *
     * GET /api/v1/app/config
     */
    public function publicConfig(): JsonResponse
    {
        $config = MasterAppConfig::getConfig();

        return response()->json([
            'app_name' => $config->app_name,
            'apk_branding' => ApkBranding::all(),
            'app_icon_url' => $config->app_icon_url,
            'require_rut' => (bool) $config->require_rut,
            'require_vehicle' => (bool) $config->require_vehicle,
            'default_coverage_radius_km' => (float) $config->default_coverage_radius_km,
            'default_commission_pct' => (float) $config->default_commission_pct,
            'registration_success_message' => $config->registration_success_message,
            'terms_conditions_url' => $config->terms_conditions_url,
        ]);
    }
}
