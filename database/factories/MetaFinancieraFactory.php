<?php

namespace Database\Factories;

use App\Enums\LibroDiario\PrioridadMeta;
use App\Models\MetaFinanciera;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MetaFinanciera>
 */
class MetaFinancieraFactory extends Factory
{
    protected $model = MetaFinanciera::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'owner_id' => User::factory(),
            'nombre' => fake()->randomElement(['Fondo de emergencia', 'Compra de equipos', 'Capital de trabajo', 'Pago de deuda']),
            'monto_objetivo' => fake()->numberBetween(100_000, 5_000_000),
            'fecha_limite' => now()->addMonths(3)->toDateString(),
            'prioridad' => PrioridadMeta::Media,
            'categoria' => fake()->randomElement(['Ahorro', 'Operaciones', 'Inversión', null]),
        ];
    }

    public function alta(): static
    {
        return $this->state(fn () => ['prioridad' => PrioridadMeta::Alta]);
    }

    public function baja(): static
    {
        return $this->state(fn () => ['prioridad' => PrioridadMeta::Baja]);
    }

    public function delOwner(User $user): static
    {
        return $this->state(fn () => ['owner_id' => $user->getOwnerId()]);
    }
}
