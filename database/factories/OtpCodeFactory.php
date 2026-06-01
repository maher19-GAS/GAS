<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\OtpCode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<OtpCode>
 */
class OtpCodeFactory extends Factory
{
    /**
     * @var class-string<OtpCode>
     */
    protected $model = OtpCode::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'flow_id' => (string) Str::uuid(),
            'channel' => OtpCode::CHANNEL_OTP,
            'code_hash' => Hash::make('123456'),
            'attempts' => 0,
            'expires_at' => CarbonImmutable::now()->addMinutes(5),
            'consumed_at' => null,
        ];
    }
}
