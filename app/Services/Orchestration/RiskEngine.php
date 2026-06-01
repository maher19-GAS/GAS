<?php

declare(strict_types=1);

namespace App\Services\Orchestration;

use App\DataTransferObjects\DeviceContext;
use App\DataTransferObjects\RiskAssessment;
use App\Models\User;

/**
 * Computes a coarse risk score from device, network and behavioural signals.
 *
 * The scoring is intentionally deterministic and side-effect free so it can be
 * unit tested and statically analysed at Larastan level 9.
 */
final class RiskEngine
{
    /**
     * Pre-authentication assessment, run before the user is known.
     */
    public function assessPreAuth(DeviceContext $context): RiskAssessment
    {
        $score = 0;
        $reasons = [];

        if ($context->fingerprint === null || $context->fingerprint === '') {
            $score += 30;
            $reasons[] = 'missing_device_fingerprint';
        }

        if ($this->isPrivateOrEmptyIp($context->ip)) {
            $score += 10;
            $reasons[] = 'unresolved_ip';
        }

        // reCAPTCHA v3 score is a probability that the request is human.
        if ($context->recaptchaScore !== null && $context->recaptchaScore < 0.5) {
            $score += 40;
            $reasons[] = 'low_recaptcha_score';
        }

        $platform = $context->deviceInfo['platform'] ?? null;
        if (is_string($platform) && str_contains(strtolower($platform), 'bot')) {
            $score += 50;
            $reasons[] = 'suspected_bot_platform';
        }

        return new RiskAssessment(min($score, 100), $reasons);
    }

    /**
     * Final assessment, run once the user history is known.
     */
    public function assessFinal(DeviceContext $context, User $user): RiskAssessment
    {
        $base = $this->assessPreAuth($context);
        $score = $base->score;
        $reasons = $base->reasons;

        // A brand new device for an existing account is mildly risky.
        $knownClient = $user->clientPreferences()
            ->where('client_id', $this->clientHash($context))
            ->exists();

        if (! $knownClient) {
            $score += 15;
            $reasons[] = 'new_device_for_account';
        }

        return new RiskAssessment(min($score, 100), $reasons);
    }

    /**
     * Derive a stable client id from fingerprint + ip surrogate.
     */
    public function clientHash(DeviceContext $context): string
    {
        $seed = ($context->fingerprint ?? 'anon').'|'.$context->ip;

        return hash('sha256', $seed);
    }

    private function isPrivateOrEmptyIp(string $ip): bool
    {
        if ($ip === '' || $ip === '0.0.0.0') {
            return true;
        }

        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) === false;
    }
}
