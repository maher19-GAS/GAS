<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\OtpCode;
use App\Models\User;
use App\Models\UserIdentity;
use App\Models\WebauthnCredential;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Passport\ClientRepository;
use Tests\TestCase;

final class GasAuthFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Passport needs a personal access client to issue tokens.
        app(ClientRepository::class)->createPersonalAccessGrantClient('GAS Test');
    }

    public function test_initiate_returns_a_flow_with_a_next_step(): void
    {
        $user = User::factory()->create();
        $identity = UserIdentity::factory()->for($user)->primary()->create();

        $response = $this->postJson('/api/auth/v2/initiate', [
            'action' => 'login',
            'user_hint' => $identity->value,
            'context' => [
                'ip' => '8.8.8.8',
                'device_info' => ['fingerprint' => 'fp-123', 'platform' => 'macOS'],
            ],
        ], ['X-Client-ID' => 'app-1']);

        $response->assertOk()
            ->assertJsonStructure(['flow_id', 'status', 'next' => ['type', 'options']])
            ->assertJsonPath('status', 'more');
    }

    public function test_single_identity_user_completes_with_otp(): void
    {
        $user = User::factory()->create();
        UserIdentity::factory()->for($user)->primary()->create([
            'value' => 'solo@example.com',
        ]);

        $initiate = $this->postJson('/api/auth/v2/initiate', [
            'action' => 'login',
            'user_hint' => 'solo@example.com',
            'context' => ['ip' => '8.8.8.8', 'device_info' => ['fingerprint' => 'fp-1']],
        ], ['X-Client-ID' => 'app-1'])->assertOk();

        $flowId = $initiate->json('flow_id');
        $this->assertIsString($flowId);
        $initiate->assertJsonPath('next.type', 'otp');

        // The OTP was hashed and stored; overwrite with a known value to verify.
        $otp = OtpCode::query()->where('flow_id', $flowId)->firstOrFail();
        $otp->code_hash = Hash::make('654321');
        $otp->save();

        $continue = $this->postJson('/api/auth/v2/continue', [
            'flow_id' => $flowId,
            'response' => ['code' => '654321'],
            'context' => ['ip' => '8.8.8.8', 'device_info' => ['fingerprint' => 'fp-1']],
        ], ['X-Client-ID' => 'app-1']);

        $continue->assertOk()
            ->assertJsonPath('status', 'completed')
            ->assertJsonStructure(['session' => ['access_token', 'token_type', 'identity' => ['identity_id', 'email']]]);
    }

    public function test_multi_identity_user_must_select_identity(): void
    {
        $user = User::factory()->create();
        UserIdentity::factory()->for($user)->primary()->create(['value' => 'primary@example.com']);
        $second = UserIdentity::factory()->for($user)->create(['value' => 'work@example.com']);

        $initiate = $this->postJson('/api/auth/v2/initiate', [
            'action' => 'login',
            'user_hint' => 'primary@example.com',
            'context' => ['ip' => '8.8.8.8', 'device_info' => ['fingerprint' => 'fp-2']],
        ], ['X-Client-ID' => 'app-1'])->assertOk();

        $flowId = $initiate->json('flow_id');
        $this->assertIsString($flowId);

        $otp = OtpCode::query()->where('flow_id', $flowId)->firstOrFail();
        $otp->code_hash = Hash::make('111111');
        $otp->save();

        $afterCredential = $this->postJson('/api/auth/v2/continue', [
            'flow_id' => $flowId,
            'response' => ['code' => '111111'],
            'context' => ['ip' => '8.8.8.8', 'device_info' => ['fingerprint' => 'fp-2']],
        ], ['X-Client-ID' => 'app-1'])->assertOk();

        $afterCredential->assertJsonPath('status', 'more')
            ->assertJsonPath('next.type', 'select-identity');

        $completed = $this->postJson('/api/auth/v2/continue', [
            'flow_id' => $flowId,
            'response' => ['identity_id' => $second->id],
            'context' => ['ip' => '8.8.8.8', 'device_info' => ['fingerprint' => 'fp-2']],
        ], ['X-Client-ID' => 'app-1'])->assertOk();

        $completed->assertJsonPath('status', 'completed')
            ->assertJsonPath('session.identity.identity_id', $second->id);
    }

    public function test_invalid_otp_is_rejected(): void
    {
        $user = User::factory()->create();
        UserIdentity::factory()->for($user)->primary()->create(['value' => 'wrong@example.com']);

        $initiate = $this->postJson('/api/auth/v2/initiate', [
            'action' => 'login',
            'user_hint' => 'wrong@example.com',
            'context' => ['ip' => '8.8.8.8', 'device_info' => ['fingerprint' => 'fp-3']],
        ], ['X-Client-ID' => 'app-1'])->assertOk();

        $flowId = $initiate->json('flow_id');

        $this->postJson('/api/auth/v2/continue', [
            'flow_id' => $flowId,
            'response' => ['code' => '000000'],
            'context' => ['ip' => '8.8.8.8', 'device_info' => ['fingerprint' => 'fp-3']],
        ], ['X-Client-ID' => 'app-1'])
            ->assertStatus(422)
            ->assertJsonPath('error', 'invalid_credential');
    }

    public function test_high_risk_request_is_blocked(): void
    {
        $response = $this->postJson('/api/auth/v2/initiate', [
            'action' => 'login',
            'context' => [
                'ip' => '8.8.8.8',
                'device_info' => ['platform' => 'evil-bot'],
                'recaptcha_score' => 0.1,
            ],
        ], ['X-Client-ID' => 'app-1']);

        $response->assertStatus(403)->assertJsonPath('error', 'risk_blocked');
    }

    public function test_passkey_user_authenticates_with_assertion(): void
    {
        $user = User::factory()->create();
        UserIdentity::factory()->for($user)->primary()->create(['value' => 'passkey@example.com']);
        $credential = WebauthnCredential::factory()->for($user)->create([
            'credential_id' => 'cred-abc',
            'counter' => 1,
        ]);

        $initiate = $this->postJson('/api/auth/v2/initiate', [
            'action' => 'login',
            'user_hint' => 'passkey@example.com',
            'context' => ['ip' => '8.8.8.8', 'device_info' => ['fingerprint' => 'fp-pk']],
        ], ['X-Client-ID' => 'app-1'])->assertOk();

        $initiate->assertJsonPath('next.type', 'webauthn.get');
        $flowId = $initiate->json('flow_id');

        $continue = $this->postJson('/api/auth/v2/continue', [
            'flow_id' => $flowId,
            'response' => ['assertion' => ['credential_id' => $credential->credential_id, 'counter' => 5]],
            'context' => ['ip' => '8.8.8.8', 'device_info' => ['fingerprint' => 'fp-pk']],
        ], ['X-Client-ID' => 'app-1'])->assertOk();

        $continue->assertJsonPath('status', 'completed')
            ->assertJsonPath('session.assurance_level', 3);
    }

    public function test_unknown_flow_returns_not_found(): void
    {
        $this->postJson('/api/auth/v2/continue', [
            'flow_id' => '00000000-0000-0000-0000-000000000000',
            'response' => ['code' => '123456'],
        ], ['X-Client-ID' => 'app-1'])
            ->assertStatus(404)
            ->assertJsonPath('error', 'flow_not_found');
    }
}
