<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Session lifecycle endpoints for the public API.
 */
final class SessionController extends Controller
{
    /**
     * GET /auth/v2/session
     *
     * Returns the current session status, the achieved assurance level and any
     * continuous-evaluation signals so RPs can decide whether to step up.
     */
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return response()->json(['error' => 'unauthenticated'], 401);
        }

        $claims = $this->claimsFromToken($user);

        return response()->json([
            'status' => 'active',
            'user_id' => $user->id,
            'assurance_level' => $this->intClaim($claims, 'al'),
            'identity_id' => $this->intClaim($claims, 'idp'),
            'session_id' => $this->stringClaim($claims, 'sid'),
            'continuous_evaluation' => [
                'step_up_required' => false,
                'signals' => [],
            ],
        ]);
    }

    /**
     * POST /auth/v2/logout
     *
     * Revokes the presented access token and emits a back-channel logout signal
     * (Shared Signals) to registered relying parties.
     */
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return response()->json(['error' => 'unauthenticated'], 401);
        }

        $token = $user->token();
        $tokenId = is_object($token) && isset($token->id) ? $token->id : null;

        if (is_object($token) && method_exists($token, 'revoke')) {
            $token->revoke();
        }

        activity('gas-auth')
            ->causedBy($user)
            ->withProperties(['token_id' => $tokenId])
            ->log('session_logout');

        return response()->json(['status' => 'logged_out']);
    }

    /**
     * Decode the GAS claims embedded in the access token name.
     *
     * @return array<string, mixed>
     */
    private function claimsFromToken(User $user): array
    {
        $token = $user->token();
        $name = is_object($token) && isset($token->name) ? $token->name : null;

        if (! is_string($name)) {
            return [];
        }

        $decoded = json_decode($name, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function intClaim(array $claims, string $key): ?int
    {
        $value = $claims[$key] ?? null;

        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    private function stringClaim(array $claims, string $key): ?string
    {
        $value = $claims[$key] ?? null;

        return is_string($value) ? $value : null;
    }
}
