<?php

namespace App\Imports;

use App\Models\Empleado;
use App\Models\Prestamo;
use App\Models\PrestamoCuota;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class PrestamosImport implements ToCollection, WithHeadingRow
{
    public function collection(Collection $rows): void
    {
        $ownerId = Auth::user()->getOwnerId();

        DB::transaction(function () use ($rows, $ownerId): void {
            foreach ($rows as $index => $row) {
                $data = $row->toArray();
                if (collect($data)->filter(fn ($value) => $value !== null && $value !== '')->isEmpty()) {
                    continue;
                }

                $validator = Validator::make($data, [
                    'empleado_id' => 'nullable|integer',
                    'rut_empleado' => 'nullable|string|max:20',
                    'tipo' => 'required|string|in:prestamo,adelanto',
                    'monto_total' => 'required|numeric|min:1',
                    'numero_cuotas' => 'required|integer|min:1|max:240',
                    'frecuencia' => 'required|string|in:semanal,quincenal,mensual',
                    'fecha_inicio' => 'required|date',
                    'motivo' => 'nullable|string|max:1000',
                    'notas' => 'nullable|string|max:2000',
                ]);

                $validator->after(function ($validator) use ($data): void {
                    if (empty($data['empleado_id']) && empty($data['rut_empleado'])) {
                        $validator->errors()->add('empleado_id', 'Indica empleado_id o rut_empleado.');
                    }
                });

                $validated = $validator->validate();
                $empleadoQuery = Empleado::query()->where('owner_id', $ownerId);
                $empleado = ! empty($validated['empleado_id'])
                    ? $empleadoQuery->whereKey($validated['empleado_id'])->first()
                    : $empleadoQuery->where('rut', $validated['rut_empleado'])->first();

                if (! $empleado) {
                    throw ValidationException::withMessages([
                        'empleado_id' => 'No se encontró el empleado en esta cuenta (fila '.($index + 2).').',
                    ]);
                }

                $fechaInicio = Carbon::parse($validated['fecha_inicio']);
                $montoCuota = round((float) $validated['monto_total'] / (int) $validated['numero_cuotas'], 2);
                $numeroCuotas = (int) $validated['numero_cuotas'];
                $ultimaCuota = (float) $validated['monto_total'] - ($montoCuota * ($numeroCuotas - 1));
                $frecuencia = $validated['frecuencia'];

                $fechaFin = match ($frecuencia) {
                    'semanal' => $fechaInicio->copy()->addWeeks($numeroCuotas),
                    'quincenal' => $fechaInicio->copy()->addWeeks($numeroCuotas * 2),
                    default => $fechaInicio->copy()->addMonths($numeroCuotas),
                };

                $prestamo = Prestamo::create([
                    'owner_id' => $ownerId,
                    'empleado_id' => $empleado->id,
                    'tipo' => $validated['tipo'],
                    'monto_total' => $validated['monto_total'],
                    'monto_cuota' => $montoCuota,
                    'numero_cuotas' => $numeroCuotas,
                    'cuotas_pagadas' => 0,
                    'saldo_pendiente' => $validated['monto_total'],
                    'fecha_inicio' => $fechaInicio->toDateString(),
                    'fecha_fin' => $fechaFin->toDateString(),
                    'frecuencia' => $frecuencia,
                    'estado' => 'activo',
                    'motivo' => $validated['motivo'] ?? null,
                    'notas' => $validated['notas'] ?? null,
                ]);

                for ($numeroCuota = 1; $numeroCuota <= $numeroCuotas; $numeroCuota++) {
                    $fechaVencimiento = match ($frecuencia) {
                        'semanal' => $fechaInicio->copy()->addWeeks($numeroCuota - 1),
                        'quincenal' => $fechaInicio->copy()->addWeeks(($numeroCuota - 1) * 2),
                        default => $fechaInicio->copy()->addMonths($numeroCuota - 1),
                    };

                    PrestamoCuota::create([
                        'owner_id' => $ownerId,
                        'prestamo_id' => $prestamo->id,
                        'numero_cuota' => $numeroCuota,
                        'monto' => $numeroCuota === $numeroCuotas ? $ultimaCuota : $montoCuota,
                        'fecha_vencimiento' => $fechaVencimiento->toDateString(),
                        'estado' => 'pendiente',
                    ]);
                }
            }
        });
    }
}
