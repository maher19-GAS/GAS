<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\User;
use App\Models\WebauthnCredential;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<WebauthnCredential>
 */
class WebauthnCredentialFactory extends Factory
{
    /**
     * @var class-string<WebauthnCredential>
     */
    protected $model = WebauthnCredential::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => 'Passkey',
            'credential_id' => Str::random(64),
            'public_key' => Str::random(128),
            'counter' => 0,
            'transports' => WebauthnCredential::TRANSPORT_PLATFORM,
            'last_used_at' => null,
        ];
    }
}
