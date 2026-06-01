<?php

declare(strict_types=1);

namespace App\Services\Orchestration;

use App\DataTransferObjects\DeviceContext;
use App\DataTransferObjects\FlowResult;
use App\DataTransferObjects\NextStep;
use App\Enums\AssuranceLevel;
use App\Enums\AuthAction;
use App\Enums\NextStepType;
use App\Exceptions\Auth\AuthFlowException;
use App\Models\AuthFlow;
use App\Models\User;
use App\Models\UserIdentity;
use App\Models\WebauthnCredential;
use App\States\AwaitingCredential;
use App\States\AwaitingIdentitySelection;
use App\States\AwaitingStepUp;
use App\States\Completed;
use App\States\Failed;
use Illuminate\Support\Facades\Log;

/**
 * The heart of GAS: an intent-driven orchestration engine that walks an auth
 * flow through the pipeline described in the project blueprint (risk -> identity
 * resolution -> credential selection -> verification -> identity selection ->
 * final assurance -> token issuance).
 */
final class OrchestrationEngine
{
    public function __construct(
        private readonly FlowRepository $flows,
        private readonly RiskEngine $risk,
        private readonly CredentialVerifier $credentials,
        private readonly IdentitySelector $identities,
        private readonly TokenIssuer $tokens,
    ) {
    }

    private function blockThreshold(): int
    {
        $value = config('gas.risk_block_threshold', 80);

        return is_numeric($value) ? (int) $value : 80;
    }

    private function stepUpThreshold(): int
    {
        $value = config('gas.risk_stepup_threshold', 50);

        return is_numeric($value) ? (int) $value : 50;
    }

    /**
     * Stage 1-3: begin a new flow.
     */
    public function initiate(
        AuthAction $action,
        DeviceContext $context,
        ?string $userHint,
        ?string $clientId,
    ): FlowResult {
        // Stage 1: pre-authentication risk assessment.
        $assessment = $this->risk->assessPreAuth($context);
        if ($assessment->shouldBlock($this->blockThreshold())) {
            throw AuthFlowException::blocked('Request blocked by risk policy.');
        }

        $resolvedClientId = $clientId ?? $this->risk->clientHash($context);

        $flow = $this->flows->create(
            action: $action->value,
            requiredAssuranceLevel: $action->requiredAssuranceLevel()->value,
            clientId: $resolvedClientId,
            context: array_merge($context->toArray(), [
                'risk' => $assessment->toArray(),
                'recaptcha_required' => $assessment->requiresStepUp($this->stepUpThreshold()),
            ]),
        );

        // Stage 2: identity resolution from the optional hint.
        $user = $userHint !== null ? $this->resolveUserFromHint($userHint) : null;
        if ($user !== null) {
            $flow->user_id = $user->id;
        }

        // Stage 3: credential selection policy.
        $next = $this->selectCredentialChallenge($flow, $user, $context);

        $flow->state->transitionTo(AwaitingCredential::class);
        $this->flows->save($flow);

        return FlowResult::more($flow->flow_id, $next);
    }

    /**
     * Stage 4-8: continue an existing flow with a client response.
     *
     * @param  array<string, mixed>  $response
     */
    public function continue(string $flowId, array $response, DeviceContext $context): FlowResult
    {
        $flow = $this->flows->find($flowId);

        $state = $flow->state;

        return match (true) {
            $state instanceof AwaitingCredential => $this->handleCredential($flow, $response, $context),
            $state instanceof AwaitingIdentitySelection => $this->handleIdentitySelection($flow, $response, $context),
            $state instanceof AwaitingStepUp => $this->handleStepUp($flow, $response, $context),
            default => throw AuthFlowException::invalidState(
                'Flow is not awaiting a client response.'
            ),
        };
    }

    /**
     * Stage 4: verify the submitted credential and move forward.
     *
     * @param  array<string, mixed>  $response
     */
    private function handleCredential(AuthFlow $flow, array $response, DeviceContext $context): FlowResult
    {
        $method = $flow->context('credential_method');
        $user = $this->flowUser($flow);

        $verified = match ($method) {
            NextStepType::WebauthnGet->value => $this->verifyWebauthn($flow, $response),
            NextStepType::Otp->value => $user !== null
                && $this->credentials->verifyCode($flow, 'otp', $this->stringField($response, 'code')),
            NextStepType::MagicLink->value => $user !== null
                && $this->credentials->verifyCode($flow, 'magic_link', $this->stringField($response, 'token')),
            default => false,
        };

        if (! $verified) {
            $this->fail($flow);
            throw AuthFlowException::invalidCredential();
        }

        $user = $this->flowUser($flow);
        if ($user === null) {
            $this->fail($flow);
            throw AuthFlowException::invalidCredential('Unable to identify user.');
        }

        // Credential proves AL based on the method used.
        $flow->assurance_level = $this->assuranceForMethod($method)->value;

        return $this->proceedAfterIdentified($flow, $user, $context);
    }

    /**
     * Stage 5: handle the identity selection response.
     *
     * @param  array<string, mixed>  $response
     */
    private function handleIdentitySelection(AuthFlow $flow, array $response, DeviceContext $context): FlowResult
    {
        $user = $this->flowUser($flow);
        if ($user === null) {
            throw AuthFlowException::invalidState('No user associated with flow.');
        }

        $identityId = $response['identity_id'] ?? null;
        if (! is_numeric($identityId)) {
            throw AuthFlowException::invalidCredential('An identity selection is required.');
        }

        $identity = $this->identities->resolveSelection($user, (int) $identityId);
        if (! $identity instanceof UserIdentity) {
            throw AuthFlowException::invalidCredential('Selected identity is not valid.');
        }

        return $this->finalise($flow, $user, $identity, $context);
    }

    /**
     * Stage 6: handle a step-up challenge response.
     *
     * @param  array<string, mixed>  $response
     */
    private function handleStepUp(AuthFlow $flow, array $response, DeviceContext $context): FlowResult
    {
        $user = $this->flowUser($flow);
        if ($user === null) {
            throw AuthFlowException::invalidState('No user associated with flow.');
        }

        if (! $this->verifyWebauthn($flow, $response)) {
            $this->fail($flow);
            throw AuthFlowException::invalidCredential('Step-up verification failed.');
        }

        $flow->assurance_level = AssuranceLevel::High->value;

        $identityId = $flow->context('pending_identity_id');
        $identity = is_numeric($identityId)
            ? $this->identities->resolveSelection($user, (int) $identityId)
            : null;

        if (! $identity instanceof UserIdentity) {
            // Fall back to identity selection if step-up happened pre-selection.
            return $this->proceedAfterIdentified($flow, $user, $context);
        }

        return $this->finalise($flow, $user, $identity, $context);
    }

    /**
     * Stage 5 entry: once identified, decide identity selection vs completion.
     */
    private function proceedAfterIdentified(AuthFlow $flow, User $user, DeviceContext $context): FlowResult
    {
        $identities = $this->identities->verifiedIdentities($user);

        if ($identities->isEmpty()) {
            $this->fail($flow);
            throw AuthFlowException::invalidState('User has no verified identities.');
        }

        if ($identities->count() === 1) {
            $only = $identities->firstOrFail();

            return $this->finalise($flow, $user, $only, $context);
        }

        // Multiple identities: prepare a select-identity step, highlighting the
        // last-used identity for this client where known.
        $clientId = $flow->client_id ?? $this->risk->clientHash($context);
        $lastUsed = $this->identities->lastUsedIdentity($user, $clientId);

        $options = [
            'identities' => $identities->map(static fn (UserIdentity $identity): array => [
                'identity_id' => $identity->id,
                'type' => $identity->type,
                'value' => $identity->value,
                'is_primary' => $identity->is_primary,
                'is_last_used' => $lastUsed !== null && $lastUsed->id === $identity->id,
            ])->all(),
        ];

        $flow->state->transitionTo(AwaitingIdentitySelection::class);
        $this->flows->save($flow);

        return FlowResult::more(
            $flow->flow_id,
            new NextStep(NextStepType::SelectIdentity, $options),
        );
    }

    /**
     * Stage 6-8: final assurance check, token issuance, post-auth actions.
     */
    private function finalise(AuthFlow $flow, User $user, UserIdentity $identity, DeviceContext $context): FlowResult
    {
        $required = AssuranceLevel::from($flow->required_assurance_level);
        $achieved = AssuranceLevel::from($flow->assurance_level);

        // Stage 6: final risk assessment may force a step-up.
        $finalRisk = $this->risk->assessFinal($context, $user);
        $needsStepUp = ! $achieved->satisfies($required)
            || $finalRisk->requiresStepUp($this->stepUpThreshold());

        if ($needsStepUp && ! $achieved->satisfies(AssuranceLevel::High)) {
            $flow->mergeContext([
                'pending_identity_id' => $identity->id,
                'final_risk' => $finalRisk->toArray(),
            ]);
            $flow->state->transitionTo(AwaitingStepUp::class);
            $this->flows->save($flow);

            return FlowResult::more(
                $flow->flow_id,
                new NextStep(NextStepType::WebauthnGet, [
                    'reason' => 'step_up_required',
                    'allow_credentials' => $this->allowedCredentials($user),
                ]),
            );
        }

        // Stage 7: token issuance.
        $tokens = $this->tokens->issue($user, $identity, $achieved);

        // Stage 8: post-authentication actions.
        $clientId = $flow->client_id ?? $this->risk->clientHash($context);
        $this->identities->remember($user, $clientId, $identity);

        activity('gas-auth')
            ->causedBy($user)
            ->withProperties([
                'flow_id' => $flow->flow_id,
                'identity_id' => $identity->id,
                'assurance_level' => $achieved->value,
                'session_id' => $tokens->sessionId,
            ])
            ->log('session_established');

        $flow->mergeContext(['session_id' => $tokens->sessionId]);
        $flow->state->transitionTo(Completed::class);
        $this->flows->save($flow);
        $this->flows->forget($flow);

        return FlowResult::completed($flow->flow_id, $tokens);
    }

    /**
     * Stage 3 helper: choose which credential challenge to offer.
     */
    private function selectCredentialChallenge(AuthFlow $flow, ?User $user, DeviceContext $context): NextStep
    {
        // Unknown user: ask them to assert a passkey or use a magic link.
        if ($user === null) {
            $flow->mergeContext(['credential_method' => NextStepType::WebauthnGet->value]);

            return new NextStep(NextStepType::WebauthnGet, [
                'allow_credentials' => [],
                'hint' => 'identifier_first',
            ]);
        }

        // Strong preference order: passkey, then OTP, then magic link.
        if ($user->webauthnCredentials()->exists()) {
            $flow->mergeContext(['credential_method' => NextStepType::WebauthnGet->value]);

            return new NextStep(NextStepType::WebauthnGet, [
                'allow_credentials' => $this->allowedCredentials($user),
            ]);
        }

        $primary = $user->verifiedIdentities()->where('type', UserIdentity::TYPE_EMAIL)->first();
        if ($primary instanceof UserIdentity) {
            $this->credentials->issueOtp($flow, $primary);
            $flow->mergeContext(['credential_method' => NextStepType::Otp->value]);

            return new NextStep(NextStepType::Otp, [
                'channel' => 'email',
                'masked_target' => $this->maskEmail($primary->value),
            ]);
        }

        $flow->mergeContext(['credential_method' => NextStepType::Otp->value]);

        return new NextStep(NextStepType::Otp, ['channel' => 'email']);
    }

    /**
     * @param  array<string, mixed>  $response
     */
    private function verifyWebauthn(AuthFlow $flow, array $response): bool
    {
        $user = $this->flowUser($flow);
        $rawAssertion = $response['assertion'] ?? $response;
        if (! is_array($rawAssertion)) {
            return false;
        }

        /** @var array<string, mixed> $assertion */
        $assertion = $rawAssertion;

        // Identifier-first: an unknown flow can be identified by the credential.
        if ($user === null) {
            $credentialId = $assertion['credential_id'] ?? null;
            if (! is_string($credentialId)) {
                return false;
            }
            $credential = WebauthnCredential::query()
                ->where('credential_id', $credentialId)
                ->first();
            if (! $credential instanceof WebauthnCredential) {
                return false;
            }
            $flow->user_id = $credential->user_id;
            $user = $credential->user;
        }

        return $this->credentials->verifyWebauthnAssertion($user, $assertion);
    }

    private function resolveUserFromHint(string $hint): ?User
    {
        $identity = UserIdentity::query()
            ->where('value', $hint)
            ->where('is_verified', true)
            ->first();

        return $identity instanceof UserIdentity ? $identity->user : null;
    }

    private function flowUser(AuthFlow $flow): ?User
    {
        if ($flow->user_id === null) {
            return null;
        }

        $flow->loadMissing('user');

        return $flow->user;
    }

    private function fail(AuthFlow $flow): void
    {
        try {
            $flow->state->transitionTo(Failed::class);
            $this->flows->save($flow);
        } catch (\Throwable $e) {
            Log::warning('Failed to transition flow to Failed state', [
                'flow_id' => $flow->flow_id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function assuranceForMethod(mixed $method): AssuranceLevel
    {
        return match ($method) {
            NextStepType::WebauthnGet->value, NextStepType::WebauthnCreate->value => AssuranceLevel::High,
            NextStepType::Otp->value => AssuranceLevel::Substantial,
            NextStepType::MagicLink->value => AssuranceLevel::Low,
            default => AssuranceLevel::Low,
        };
    }

    /**
     * @return list<array<string, string>>
     */
    private function allowedCredentials(User $user): array
    {
        $allowed = [];

        foreach ($user->webauthnCredentials()->get() as $credential) {
            $allowed[] = [
                'id' => $credential->credential_id,
                'type' => 'public-key',
            ];
        }

        return $allowed;
    }

    /**
     * @param  array<string, mixed>  $response
     */
    private function stringField(array $response, string $key): string
    {
        $value = $response[$key] ?? null;

        return is_string($value) ? $value : '';
    }

    private function maskEmail(string $email): string
    {
        $parts = explode('@', $email, 2);
        if (count($parts) !== 2) {
            return '***';
        }

        $local = $parts[0];
        $masked = mb_strlen($local) <= 2
            ? str_repeat('*', mb_strlen($local))
            : mb_substr($local, 0, 1).str_repeat('*', max(1, mb_strlen($local) - 2)).mb_substr($local, -1);

        return $masked.'@'.$parts[1];
    }
}
