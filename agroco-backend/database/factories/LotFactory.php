<?php

namespace Database\Factories;

use App\Models\Lot;
use App\Models\Membership;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Lot>
 */
class LotFactory extends Factory
{
    protected $model = Lot::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'tenant_id' => fn (array $attributes) => self::tenantOf((int) $attributes['user_id']),
            'name' => $this->faker->unique()->words(2, true),
            'area_ha' => $this->faker->randomFloat(2, 1, 50),
            'crop' => 'arroz',
            'location' => [
                'departamento' => $this->faker->randomElement(['Huila', 'Tolima', 'Meta', 'Casanare']),
                'municipio' => $this->faker->city(),
            ],
            'sowing_date' => $this->faker->dateTimeBetween('-6 months', 'now')->format('Y-m-d'),
        ];
    }

    /** Empresa del dueño (primera membresía), como cuando el lote se crea desde la API. */
    private static function tenantOf(int $userId): int
    {
        return (int) (Membership::query()->where('user_id', $userId)->orderBy('id')->value('tenant_id')
            ?? Tenant::default()->getKey());
    }
}
