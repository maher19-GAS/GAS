<?php

declare(strict_types=1);

namespace App\DataTransferObjects;

/**
 * Immutable representation of the request context used by the risk engine.
 */
final class DeviceContext
{
    /**
     * @param  array<string, mixed>  $deviceInfo
     */
    public function __construct(
        public readonly string $ip,
        public readonly array $deviceInfo,
        public readonly ?string $sessionId,
        public readonly ?float $recaptchaScore,
        public readonly ?string $fingerprint,
    ) {
    }

    /**
     * Build a context from the raw `context` payload of an initiate request.
     *
     * @param  array<string, mixed>  $context
     */
    public static function fromArray(array $context): self
    {
        $deviceInfo = is_array($context['device_info'] ?? null)
            ? $context['device_info']
            : [];

        $fingerprint = is_string($deviceInfo['fingerprint'] ?? null)
            ? $deviceInfo['fingerprint']
            : null;

        return new self(
            ip: is_string($context['ip'] ?? null) ? $context['ip'] : '0.0.0.0',
            deviceInfo: $deviceInfo,
            sessionId: is_string($context['session_id'] ?? null) ? $context['session_id'] : null,
            recaptchaScore: isset($context['recaptcha_score']) && is_numeric($context['recaptcha_score'])
                ? (float) $context['recaptcha_score']
                : null,
            fingerprint: $fingerprint,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'ip' => $this->ip,
            'device_info' => $this->deviceInfo,
            'session_id' => $this->sessionId,
            'recaptcha_score' => $this->recaptchaScore,
            'fingerprint' => $this->fingerprint,
        ];
    }
}
