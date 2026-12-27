<?php

namespace App\Actions\LibroDiario;

use App\Enums\LibroDiario\EstadoMovimiento;
use App\Enums\LibroDiario\TipoMovimiento;
use App\Models\MovimientoFinanciero;
use App\Models\User;

class CrearMovimientoFinanciero
{
    /**
     * @param  array<string, mixed>  $datos
     */
    public function ejecutar(User $actor, array $datos): MovimientoFinanciero
    {
        return MovimientoFinanciero::create([
            'owner_id' => $actor->getOwnerId(),
            'tipo' => $datos['tipo'] instanceof TipoMovimiento
                ? $datos['tipo']
                : TipoMovimiento::from((string) $datos['tipo']),
            'monto' => (int) $datos['monto'],
            'fecha' => (string) $datos['fecha'],
            'categoria' => trim((string) $datos['categoria']),
            'metodo_pago' => $this->textoOpcional($datos['metodo_pago'] ?? null),
            'referencia' => $this->textoOpcional($datos['referencia'] ?? null),
            'nota' => $this->textoOpcional($datos['nota'] ?? null),
            'estado' => $datos['estado'] instanceof EstadoMovimiento
                ? $datos['estado']
                : EstadoMovimiento::from((string) $datos['estado']),
        ]);
    }

    private function textoOpcional(mixed $valor): ?string
    {
        $texto = trim((string) ($valor ?? ''));

        return $texto === '' ? null : $texto;
    }
}
