<?php

declare(strict_types=1);

namespace App\Services\Orchestration;

use App\Models\AuthFlow;
use App\Models\OtpCode;
use App\Models\User;
use App\Models\UserIdentity;
use App\Models\WebauthnCredential;
use App\Notifications\OneTimeCodeNotification;
use Illuminate\Support\Carbon;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Issues and verifies the various credential challenges. Each public method is
 * fully typed so the orchestration engine never deals with mixed shapes.
 */
final class CredentialVerifier
{
    /**
     * Generate and dispatch a numeric OTP for a flow, returning the plain code
     * (used only in tests / local; production never returns it).
     */
    public function issueOtp(AuthFlow $flow, UserIdentity $identity): void
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $this->storeCode($flow, OtpCode::CHANNEL_OTP, $code);
        $this->deliver($identity, $code, OtpCode::CHANNEL_OTP);
    }

    /**
     * Generate and dispatch a magic-link token for a flow.
     */
    public function issueMagicLink(AuthFlow $flow, UserIdentity $identity): void
    {
        $token = Str::random(48);

        $this->storeCode($flow, OtpCode::CHANNEL_MAGIC_LINK, $token);
        $this->deliver($identity, $token, OtpCode::CHANNEL_MAGIC_LINK);
    }

    /**
     * Verify a submitted OTP or magic-link token for a flow.
     */
    public function verifyCode(AuthFlow $flow, string $channel, string $submitted): bool
    {
        $record = OtpCode::query()
            ->where('flow_id', $flow->flow_id)
            ->where('channel', $channel)
            ->whereNull('consumed_at')
            ->latest('id')
            ->first();

        if (! $record instanceof OtpCode) {
            return false;
        }

        if ($record->isExpired() || $record->attempts >= OtpCode::MAX_ATTEMPTS) {
            return false;
        }

        $record->attempts++;

        if (! Hash::check($submitted, $record->code_hash)) {
            $record->save();

            return false;
        }

        $record->consumed_at = Carbon::now();
        $record->save();

        return true;
    }

    /**
     * Verify a WebAuthn assertion. In this reference implementation we validate
     * that the asserted credential id belongs to the user and that the supplied
     * signature counter is monotonically increasing. A production deployment
     * delegates cryptographic verification to asbiin/laravel-webauthn.
     *
     * @param  array<string, mixed>  $assertion
     */
    public function verifyWebauthnAssertion(User $user, array $assertion): bool
    {
        $credentialId = $assertion['credential_id'] ?? null;
        if (! is_string($credentialId) || $credentialId === '') {
            return false;
        }

        $credential = WebauthnCredential::query()
            ->where('user_id', $user->id)
            ->where('credential_id', $credentialId)
            ->first();

        if (! $credential instanceof WebauthnCredential) {
            return false;
        }

        $counter = $assertion['counter'] ?? null;
        if (is_numeric($counter)) {
            $newCounter = (int) $counter;
            if ($newCounter <= $credential->counter && $credential->counter !== 0) {
                // Possible cloned authenticator / replay.
                return false;
            }
            $credential->counter = $newCounter;
        }

        $credential->last_used_at = Carbon::now();
        $credential->save();

        return true;
    }

    /**
     * Register a new WebAuthn credential for a user (passkey enrolment).
     *
     * @param  array<string, mixed>  $registration
     */
    public function registerWebauthnCredential(User $user, array $registration): WebauthnCredential
    {
        $credential = new WebauthnCredential();
        $credential->user_id = $user->id;
        $credential->name = is_string($registration['name'] ?? null)
            ? $registration['name']
            : 'Passkey';
        $credential->credential_id = is_string($registration['credential_id'] ?? null)
            ? $registration['credential_id']
            : Str::random(64);
        $credential->public_key = is_string($registration['public_key'] ?? null)
            ? $registration['public_key']
            : Str::random(128);
        $credential->counter = 0;
        $credential->transports = is_string($registration['transports'] ?? null)
            ? $registration['transports']
            : WebauthnCredential::TRANSPORT_PLATFORM;
        $credential->save();

        return $credential;
    }

    private function storeCode(AuthFlow $flow, string $channel, string $code): void
    {
        OtpCode::query()->create([
            'flow_id' => $flow->flow_id,
            'channel' => $channel,
            'code_hash' => Hash::make($code),
            'attempts' => 0,
            'expires_at' => Carbon::now()->addMinutes(5),
        ]);
    }

    private function deliver(UserIdentity $identity, string $code, string $channel): void
    {
        if ($identity->type === UserIdentity::TYPE_EMAIL) {
            $notifiable = new AnonymousNotifiable();
            $notifiable->route('mail', $identity->value);
            $notifiable->notify(new OneTimeCodeNotification($code, $channel));
        }
        // Other channels (SMS, push) would be dispatched here.
    }
}
