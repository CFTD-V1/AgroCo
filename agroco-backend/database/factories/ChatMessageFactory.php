<?php

namespace Database\Factories;

use App\Models\ChatMessage;
use App\Models\Membership;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChatMessage>
 */
class ChatMessageFactory extends Factory
{
    protected $model = ChatMessage::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'tenant_id' => fn (array $attributes) => self::tenantOf((int) $attributes['user_id']),
            'role' => $this->faker->randomElement(['user', 'bot']),
            'intent' => $this->faker->randomElement(['greeting', 'fallback', null]),
            'message' => $this->faker->sentence(),
            'meta' => ['sample' => true],
        ];
    }

    /** Empresa del dueño (primera membresía), como cuando el lote se crea desde la API. */
    private static function tenantOf(int $userId): int
    {
        return (int) (Membership::query()->where('user_id', $userId)->orderBy('id')->value('tenant_id')
            ?? Tenant::default()->getKey());
    }
}
