<?php

namespace App\Imports;

use App\Models\PrestamoCuota;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;

class CuotasPendientesImport implements ToCollection, WithHeadingRow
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

                $validated = Validator::make($data, [
                    'cuota_id' => 'required|integer',
                    'fecha_pago' => 'required|date',
                    'monto_pagado' => 'required|numeric|min:0.01',
                    'metodo_pago' => 'required|string|in:efectivo,transferencia,nomina',
                    'referencia_pago' => 'nullable|string|max:255',
                    'notas' => 'nullable|string|max:2000',
                ])->validate();

                $cuota = PrestamoCuota::query()
                    ->where('owner_id', $ownerId)
                    ->whereKey($validated['cuota_id'])
                    ->where('estado', 'pendiente')
                    ->whereHas('prestamo', fn ($query) => $query->where('owner_id', $ownerId))
                    ->lockForUpdate()
                    ->first();

                if (! $cuota) {
                    throw ValidationException::withMessages([
                        'cuota_id' => 'La cuota de la fila '.($index + 2).' no existe, no pertenece a esta cuenta o ya está pagada.',
                    ]);
                }

                if ((float) $validated['monto_pagado'] > (float) $cuota->monto) {
                    throw ValidationException::withMessages([
                        'monto_pagado' => 'El monto de la fila '.($index + 2).' supera el valor de la cuota.',
                    ]);
                }

                $cuota->update([
                    'fecha_pago' => $validated['fecha_pago'],
                    'monto_pagado' => $validated['monto_pagado'],
                    'metodo_pago' => $validated['metodo_pago'],
                    'referencia_pago' => $validated['referencia_pago'] ?? null,
                    'estado' => 'pagada',
                    'notas' => $validated['notas'] ?? null,
                ]);

                $prestamo = $cuota->prestamo()->lockForUpdate()->firstOrFail();
                $cuotasPagadas = $prestamo->cuotas()->where('estado', 'pagada')->count();
                $saldoPendiente = $prestamo->cuotas()->where('estado', '!=', 'pagada')->sum('monto');

                $prestamo->update([
                    'cuotas_pagadas' => $cuotasPagadas,
                    'saldo_pendiente' => $saldoPendiente,
                    'estado' => $saldoPendiente <= 0 ? 'pagado' : 'activo',
                ]);
            }
        });
    }
}
