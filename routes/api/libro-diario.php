<?php

use App\Http\Controllers\Api\LibroDiario\AporteMetaController;
use App\Http\Controllers\Api\LibroDiario\ConsejoController;
use App\Http\Controllers\Api\LibroDiario\GraficoController;
use App\Http\Controllers\Api\LibroDiario\MetaFinancieraController;
use App\Http\Controllers\Api\LibroDiario\MovimientoFinancieroController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/libro-diario')
    ->name('api.v1.libro-diario.')
    ->middleware(['api-token', 'throttle:api'])
    ->group(function (): void {
        Route::get('movimientos', [MovimientoFinancieroController::class, 'index'])
            ->middleware('api-permission:libro-diario.movimientos.viewAny')
            ->name('movimientos.index');
        Route::post('movimientos', [MovimientoFinancieroController::class, 'store'])
            ->middleware('api-permission:libro-diario.movimientos.create')
            ->name('movimientos.store');
        Route::get('movimientos/{movimiento}', [MovimientoFinancieroController::class, 'show'])
            ->middleware('api-permission:libro-diario.movimientos.view')
            ->name('movimientos.show');
        Route::match(['put', 'patch'], 'movimientos/{movimiento}', [MovimientoFinancieroController::class, 'update'])
            ->middleware('api-permission:libro-diario.movimientos.edit')
            ->name('movimientos.update');
        Route::delete('movimientos/{movimiento}', [MovimientoFinancieroController::class, 'destroy'])
            ->middleware('api-permission:libro-diario.movimientos.delete')
            ->name('movimientos.destroy');

        Route::get('metas', [MetaFinancieraController::class, 'index'])
            ->middleware('api-permission:libro-diario.metas.viewAny')
            ->name('metas.index');
        Route::post('metas', [MetaFinancieraController::class, 'store'])
            ->middleware('api-permission:libro-diario.metas.create')
            ->name('metas.store');
        Route::get('metas/{meta}/aportes', [AporteMetaController::class, 'index'])
            ->middleware('api-permission:libro-diario.metas.view')
            ->name('metas.aportes.index');
        Route::post('metas/{meta}/aportes', [AporteMetaController::class, 'store'])
            ->middleware('api-permission:libro-diario.aportes.create')
            ->name('metas.aportes.store');
        Route::get('metas/{meta}', [MetaFinancieraController::class, 'show'])
            ->middleware('api-permission:libro-diario.metas.view')
            ->name('metas.show');
        Route::match(['put', 'patch'], 'metas/{meta}', [MetaFinancieraController::class, 'update'])
            ->middleware('api-permission:libro-diario.metas.edit')
            ->name('metas.update');
        Route::delete('metas/{meta}', [MetaFinancieraController::class, 'destroy'])
            ->middleware('api-permission:libro-diario.metas.delete')
            ->name('metas.destroy');

        Route::delete('aportes/{aporte}', [AporteMetaController::class, 'destroy'])
            ->middleware('api-permission:libro-diario.aportes.delete')
            ->name('aportes.destroy');

        Route::get('graficos', GraficoController::class)
            ->middleware('api-permission:libro-diario.reportes.viewAny')
            ->name('graficos.index');

        Route::get('consejos', ConsejoController::class)
            ->middleware('api-permission:libro-diario.consejos.viewAny')
            ->name('consejos.index');
    });
