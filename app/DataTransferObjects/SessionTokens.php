<?php

declare(strict_types=1);

namespace App\DataTransferObjects;

use App\Enums\AssuranceLevel;

/**
 * The token set issued on a completed flow.
 */
final class SessionTokens
{
    public function __construct(
        public readonly string $accessToken,
        public readonly ?string $refreshToken,
        public readonly string $tokenType,
        public readonly int $expiresIn,
        public readonly SelectedIdentity $identity,
        public readonly AssuranceLevel $assuranceLevel,
        public readonly string $sessionId,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'access_token' => $this->accessToken,
            'refresh_token' => $this->refreshToken,
            'token_type' => $this->tokenType,
            'expires_in' => $this->expiresIn,
            'session_id' => $this->sessionId,
            'assurance_level' => $this->assuranceLevel->value,
            'identity' => $this->identity->toArray(),
        ];
    }
}
