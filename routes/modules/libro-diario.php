<?php

use App\Http\Controllers\Backend\LibroDiario\ConsejoController;
use App\Http\Controllers\Backend\LibroDiario\GraficoController;
use App\Http\Controllers\Backend\LibroDiario\MetaFinancieraController;
use App\Http\Controllers\Backend\LibroDiario\MovimientoFinancieroController;
use Illuminate\Support\Facades\Route;

Route::prefix('libro-diario')->name('libro-diario.')->middleware('trial')->group(function (): void {
    Route::get('movimientos/export', [MovimientoFinancieroController::class, 'exportCsv'])
        ->middleware('trial:always')
        ->name('movimientos.export');
    Route::get('movimientos/export-excel', [MovimientoFinancieroController::class, 'exportExcel'])
        ->middleware('trial:always')
        ->name('movimientos.exportExcel');
    Route::get('movimientos', [MovimientoFinancieroController::class, 'index'])
        ->name('movimientos.index');

    Route::get('metas', [MetaFinancieraController::class, 'index'])
        ->name('metas.index');

    Route::get('graficos', [GraficoController::class, 'index'])
        ->name('graficos.index');

    Route::get('consejos', [ConsejoController::class, 'index'])
        ->name('consejos.index');
});
