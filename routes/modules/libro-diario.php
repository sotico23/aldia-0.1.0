<?php

use App\Http\Controllers\Backend\LibroDiario\ConsejoController;
use App\Http\Controllers\Backend\LibroDiario\GraficoController;
use App\Http\Controllers\Backend\LibroDiario\MetaFinancieraController;
use App\Http\Controllers\Backend\LibroDiario\MovimientoFinancieroController;
use Illuminate\Support\Facades\Route;

Route::prefix('libro-diario')->name('libro-diario.')->group(function (): void {
    Route::middleware('permission:libro-diario.movimientos.viewAny')->group(function (): void {
        Route::get('movimientos/export', [MovimientoFinancieroController::class, 'exportCsv'])
            ->middleware('permission:libro-diario.movimientos.export')
            ->name('movimientos.export');
        Route::get('movimientos/export-excel', [MovimientoFinancieroController::class, 'exportExcel'])
            ->middleware('permission:libro-diario.movimientos.export')
            ->name('movimientos.exportExcel');
        Route::get('movimientos', [MovimientoFinancieroController::class, 'index'])
            ->name('movimientos.index');
    });

    Route::middleware('permission:libro-diario.metas.viewAny')->group(function (): void {
        Route::get('metas', [MetaFinancieraController::class, 'index'])
            ->name('metas.index');
    });

    Route::middleware('permission:libro-diario.reportes.viewAny')->group(function (): void {
        Route::get('graficos', [GraficoController::class, 'index'])
            ->name('graficos.index');
    });

    Route::middleware('permission:libro-diario.consejos.viewAny')->group(function (): void {
        Route::get('consejos', [ConsejoController::class, 'index'])
            ->name('consejos.index');
    });
});
