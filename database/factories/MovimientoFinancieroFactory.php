<?php

namespace Database\Factories;

use App\Enums\LibroDiario\EstadoMovimiento;
use App\Enums\LibroDiario\TipoMovimiento;
use App\Models\MovimientoFinanciero;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MovimientoFinanciero>
 */
class MovimientoFinancieroFactory extends Factory
{
    protected $model = MovimientoFinanciero::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'owner_id' => User::factory(),
            'tipo' => TipoMovimiento::Ingreso,
            'monto' => fake()->numberBetween(5_000, 500_000),
            'fecha' => now()->toDateString(),
            'categoria' => fake()->randomElement(['Ventas', 'Servicios', 'Arriendo', 'Insumos', 'Marketing']),
            'metodo_pago' => fake()->randomElement(['Efectivo', 'Transferencia', 'Tarjeta', 'Cheque']),
            'referencia' => null,
            'nota' => null,
            'estado' => EstadoMovimiento::Confirmado,
        ];
    }

    public function ingreso(): static
    {
        return $this->state(fn () => ['tipo' => TipoMovimiento::Ingreso]);
    }

    public function egreso(): static
    {
        return $this->state(fn () => ['tipo' => TipoMovimiento::Egreso]);
    }

    public function gasto(): static
    {
        return $this->state(fn () => ['tipo' => TipoMovimiento::Gasto]);
    }

    public function pago(): static
    {
        return $this->state(fn () => ['tipo' => TipoMovimiento::Pago]);
    }

    public function pendiente(): static
    {
        return $this->state(fn () => ['estado' => EstadoMovimiento::Pendiente]);
    }

    public function anulado(): static
    {
        return $this->state(fn () => ['estado' => EstadoMovimiento::Anulado]);
    }

    public function delOwner(User $user): static
    {
        return $this->state(fn () => ['owner_id' => $user->getOwnerId()]);
    }
}
