<?php

use App\Http\Controllers\Api\LibroDiario\AporteMetaController;
use App\Http\Controllers\Api\LibroDiario\ConsejoController;
use App\Http\Controllers\Api\LibroDiario\GraficoController;
use App\Http\Controllers\Api\LibroDiario\MetaFinancieraController;
use App\Http\Controllers\Api\LibroDiario\MovimientoFinancieroController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/libro-diario')
    ->name('api.v1.libro-diario.')
    ->middleware(['api-token', 'throttle:api', 'trial'])
    ->group(function (): void {
        Route::get('movimientos', [MovimientoFinancieroController::class, 'index'])
            ->name('movimientos.index');
        Route::post('movimientos', [MovimientoFinancieroController::class, 'store'])
            ->name('movimientos.store');
        Route::get('movimientos/{movimiento}', [MovimientoFinancieroController::class, 'show'])
            ->name('movimientos.show');
        Route::match(['put', 'patch'], 'movimientos/{movimiento}', [MovimientoFinancieroController::class, 'update'])
            ->name('movimientos.update');
        Route::delete('movimientos/{movimiento}', [MovimientoFinancieroController::class, 'destroy'])
            ->name('movimientos.destroy');

        Route::get('metas', [MetaFinancieraController::class, 'index'])
            ->name('metas.index');
        Route::post('metas', [MetaFinancieraController::class, 'store'])
            ->name('metas.store');
        Route::get('metas/{meta}/aportes', [AporteMetaController::class, 'index'])
            ->name('metas.aportes.index');
        Route::post('metas/{meta}/aportes', [AporteMetaController::class, 'store'])
            ->name('metas.aportes.store');
        Route::get('metas/{meta}', [MetaFinancieraController::class, 'show'])
            ->name('metas.show');
        Route::match(['put', 'patch'], 'metas/{meta}', [MetaFinancieraController::class, 'update'])
            ->name('metas.update');
        Route::delete('metas/{meta}', [MetaFinancieraController::class, 'destroy'])
            ->name('metas.destroy');

        Route::delete('aportes/{aporte}', [AporteMetaController::class, 'destroy'])
            ->name('aportes.destroy');

        Route::get('graficos', GraficoController::class)
            ->name('graficos.index');

        Route::get('consejos', ConsejoController::class)
            ->name('consejos.index');
    });
