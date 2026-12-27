<?php

namespace App\Actions\LibroDiario;

use App\Enums\LibroDiario\EstadoMovimiento;
use App\Enums\LibroDiario\TipoMovimiento;
use App\Models\AporteMeta;
use App\Models\MovimientoFinanciero;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ActualizarMovimientoFinanciero
{
    /**
     * @param  array<string, mixed>  $datos
     */
    public function ejecutar(User $actor, MovimientoFinanciero $movimiento, array $datos): MovimientoFinanciero
    {
        $ownerId = $actor->getOwnerId();

        return DB::transaction(function () use ($ownerId, $movimiento, $datos): MovimientoFinanciero {
            $registro = MovimientoFinanciero::query()
                ->where('owner_id', $ownerId)
                ->whereKey($movimiento->getKey())
                ->firstOrFail();

            $permitidos = ['tipo', 'monto', 'fecha', 'categoria', 'metodo_pago', 'referencia', 'nota', 'estado'];
            $cambios = array_intersect_key($datos, array_flip($permitidos));

            if (array_key_exists('tipo', $cambios) && ! $cambios['tipo'] instanceof TipoMovimiento) {
                $cambios['tipo'] = TipoMovimiento::from((string) $cambios['tipo']);
            }

            if (array_key_exists('estado', $cambios) && ! $cambios['estado'] instanceof EstadoMovimiento) {
                $cambios['estado'] = EstadoMovimiento::from((string) $cambios['estado']);
            }

            if (array_key_exists('monto', $cambios)) {
                $cambios['monto'] = (int) $cambios['monto'];
            }

            foreach (['categoria', 'metodo_pago', 'referencia', 'nota'] as $campo) {
                if (array_key_exists($campo, $cambios)) {
                    $texto = trim((string) ($cambios[$campo] ?? ''));
                    $cambios[$campo] = $campo === 'categoria'
                        ? $texto
                        : ($texto === '' ? null : $texto);
                }
            }

            $registro->update($cambios);
            $registro->refresh();

            $aporte = AporteMeta::query()
                ->where('owner_id', $ownerId)
                ->where('movimiento_id', $registro->id)
                ->first();

            if ($aporte) {
                $sigueSiendoAporteValido = $registro->tipo === TipoMovimiento::Ingreso
                    && $registro->estado === EstadoMovimiento::Confirmado;

                $aporte->update($sigueSiendoAporteValido
                    ? [
                        'monto' => $registro->monto,
                        'fecha' => $registro->fecha->toDateString(),
                    ]
                    : ['movimiento_id' => null]);
            }

            return $registro;
        });
    }
}
