<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\User;
use App\Models\UserIdentity;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserIdentity>
 */
class UserIdentityFactory extends Factory
{
    /**
     * @var class-string<UserIdentity>
     */
    protected $model = UserIdentity::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => UserIdentity::TYPE_EMAIL,
            'value' => fake()->unique()->safeEmail(),
            'is_verified' => true,
            'is_primary' => false,
            'metadata' => null,
        ];
    }

    public function primary(): static
    {
        return $this->state(fn (array $attributes): array => ['is_primary' => true]);
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes): array => ['is_verified' => false]);
    }
}
