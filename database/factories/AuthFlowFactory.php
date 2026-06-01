<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\AuthAction;
use App\Models\AuthFlow;
use App\States\Pending;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AuthFlow>
 */
class AuthFlowFactory extends Factory
{
    /**
     * @var class-string<AuthFlow>
     */
    protected $model = AuthFlow::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => null,
            'state' => Pending::class,
            'action' => AuthAction::Login->value,
            'client_id' => hash('sha256', 'test-client'),
            'assurance_level' => 0,
            'required_assurance_level' => 1,
            'context' => [],
            'expires_at' => CarbonImmutable::now()->addMinutes(5),
        ];
    }
}
