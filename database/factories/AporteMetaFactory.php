<?php

namespace Database\Factories;

use App\Models\AporteMeta;
use App\Models\MetaFinanciera;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AporteMeta>
 */
class AporteMetaFactory extends Factory
{
    protected $model = AporteMeta::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'owner_id' => User::factory(),
            'meta_id' => MetaFinanciera::factory(),
            'movimiento_id' => null,
            'monto' => fake()->numberBetween(10_000, 300_000),
            'fecha' => now()->toDateString(),
            'nota' => null,
        ];
    }

    public function delOwner(User $user): static
    {
        return $this->state(fn () => ['owner_id' => $user->getOwnerId()]);
    }
}
