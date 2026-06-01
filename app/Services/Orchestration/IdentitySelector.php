<?php

declare(strict_types=1);

namespace App\Services\Orchestration;

use App\Models\User;
use App\Models\UserClientPreference;
use App\Models\UserIdentity;
use Illuminate\Support\Collection;

/**
 * Encapsulates history-aware identity selection logic.
 */
final class IdentitySelector
{
    /**
     * All verified identities for a user, ordered with the primary first.
     *
     * @return Collection<int, UserIdentity>
     */
    public function verifiedIdentities(User $user): Collection
    {
        return $user->verifiedIdentities()
            ->orderByDesc('is_primary')
            ->orderBy('id')
            ->get();
    }

    /**
     * Read the last-used identity for this user+client, if still valid.
     */
    public function lastUsedIdentity(User $user, string $clientId): ?UserIdentity
    {
        $preference = UserClientPreference::query()
            ->where('user_id', $user->id)
            ->where('client_id', $clientId)
            ->first();

        if (! $preference instanceof UserClientPreference || $preference->last_identity_id === null) {
            return null;
        }

        $identity = UserIdentity::query()
            ->where('id', $preference->last_identity_id)
            ->where('user_id', $user->id)
            ->where('is_verified', true)
            ->first();

        return $identity instanceof UserIdentity ? $identity : null;
    }

    /**
     * Remember the chosen identity for next time (upsert preference).
     */
    public function remember(User $user, string $clientId, UserIdentity $identity): void
    {
        UserClientPreference::query()->updateOrCreate(
            ['user_id' => $user->id, 'client_id' => $clientId],
            ['last_identity_id' => $identity->id],
        );
    }

    /**
     * Resolve a submitted identity id against the user's verified identities.
     */
    public function resolveSelection(User $user, int $identityId): ?UserIdentity
    {
        $identity = UserIdentity::query()
            ->where('id', $identityId)
            ->where('user_id', $user->id)
            ->where('is_verified', true)
            ->first();

        return $identity instanceof UserIdentity ? $identity : null;
    }
}
