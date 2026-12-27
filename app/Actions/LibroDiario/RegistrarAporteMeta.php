<?php

namespace App\Actions\LibroDiario;

use App\Enums\LibroDiario\EstadoMovimiento;
use App\Enums\LibroDiario\TipoMovimiento;
use App\Models\AporteMeta;
use App\Models\MetaFinanciera;
use App\Models\MovimientoFinanciero;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RegistrarAporteMeta
{
    /**
     * @param  array<string, mixed>  $datos
     */
    public function ejecutar(User $actor, MetaFinanciera $meta, array $datos): AporteMeta
    {
        $ownerId = $actor->getOwnerId();

        return DB::transaction(function () use ($ownerId, $meta, $datos): AporteMeta {
            $metaRegistrada = MetaFinanciera::query()
                ->where('owner_id', $ownerId)
                ->whereKey($meta->getKey())
                ->firstOrFail();

            $movimientoId = isset($datos['movimiento_id']) && $datos['movimiento_id'] !== null && $datos['movimiento_id'] !== ''
                ? (int) $datos['movimiento_id']
                : null;

            if ($movimientoId !== null) {
                $movimiento = MovimientoFinanciero::query()
                    ->where('owner_id', $ownerId)
                    ->whereKey($movimientoId)
                    ->first();

                if (! $movimiento) {
                    throw ValidationException::withMessages([
                        'movimiento_id' => 'El movimiento seleccionado no existe o no pertenece a tu empresa.',
                    ]);
                }

                if ($movimiento->tipo !== TipoMovimiento::Ingreso) {
                    throw ValidationException::withMessages([
                        'movimiento_id' => 'Solo se pueden vincular movimientos de tipo ingreso.',
                    ]);
                }

                if ($movimiento->estado !== EstadoMovimiento::Confirmado) {
                    throw ValidationException::withMessages([
                        'movimiento_id' => 'Solo se pueden vincular movimientos confirmados.',
                    ]);
                }

                $yaVinculado = AporteMeta::query()
                    ->where('owner_id', $ownerId)
                    ->where('movimiento_id', $movimiento->id)
                    ->exists();

                if ($yaVinculado) {
                    throw ValidationException::withMessages([
                        'movimiento_id' => 'El movimiento ya está vinculado a una meta financiera.',
                    ]);
                }

                $monto = $movimiento->monto;
                $fecha = $movimiento->fecha->toDateString();
            } else {
                if (! isset($datos['monto']) || (int) $datos['monto'] < 1) {
                    throw ValidationException::withMessages([
                        'monto' => 'El monto del aporte es obligatorio y debe ser mayor a cero.',
                    ]);
                }

                if (empty($datos['fecha'])) {
                    throw ValidationException::withMessages([
                        'fecha' => 'La fecha del aporte es obligatoria.',
                    ]);
                }

                $monto = (int) $datos['monto'];
                $fecha = (string) $datos['fecha'];
            }

            $nota = trim((string) ($datos['nota'] ?? ''));

            return AporteMeta::create([
                'owner_id' => $ownerId,
                'meta_id' => $metaRegistrada->id,
                'movimiento_id' => $movimientoId,
                'monto' => $monto,
                'fecha' => $fecha,
                'nota' => $nota === '' ? null : $nota,
            ]);
        });
    }
}
