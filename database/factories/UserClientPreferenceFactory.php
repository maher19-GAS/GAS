<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\User;
use App\Models\UserClientPreference;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<UserClientPreference>
 */
class UserClientPreferenceFactory extends Factory
{
    /**
     * @var class-string<UserClientPreference>
     */
    protected $model = UserClientPreference::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'client_id' => hash('sha256', Str::random(16)),
            'last_identity_id' => null,
        ];
    }
}
