<?php

declare(strict_types=1);

namespace App\Services\Orchestration;

use App\DataTransferObjects\SelectedIdentity;
use App\DataTransferObjects\SessionTokens;
use App\Enums\AssuranceLevel;
use App\Models\User;
use App\Models\UserIdentity;
use Illuminate\Support\Str;

/**
 * Issues Passport access tokens carrying GAS-specific claims.
 */
final class TokenIssuer
{
    /**
     * Default access-token lifetime in seconds.
     */
    private const int DEFAULT_TTL = 3600;

    public function issue(
        User $user,
        UserIdentity $identity,
        AssuranceLevel $assuranceLevel,
    ): SessionTokens {
        $sessionId = (string) Str::uuid();

        // GAS-specific claims (selected identity, assurance level, session id)
        // travel inside the token *name* as a compact JSON document. Passport
        // scopes are reserved for OAuth scope semantics, so we avoid abusing
        // them for per-session metadata.
        $name = (string) json_encode([
            'idp' => $identity->id,
            'al' => $assuranceLevel->value,
            'sid' => $sessionId,
        ]);

        $result = $user->createToken($name);

        return new SessionTokens(
            accessToken: $result->accessToken,
            refreshToken: null,
            tokenType: 'Bearer',
            expiresIn: self::DEFAULT_TTL,
            identity: SelectedIdentity::fromModel($identity),
            assuranceLevel: $assuranceLevel,
            sessionId: $sessionId,
        );
    }
}
