<?php

declare(strict_types=1);

namespace App\Services\Orchestration;

use App\Exceptions\Auth\AuthFlowException;
use App\Models\AuthFlow;
use Illuminate\Support\Carbon;
use Illuminate\Contracts\Cache\Repository as CacheRepository;

/**
 * Persists ephemeral auth flow state. The authoritative copy lives in the
 * database (for resilience and audit); a cached mirror in Redis provides fast
 * lookups and enforces the 5 minute TTL.
 */
final class FlowRepository
{
    public function __construct(
        private readonly CacheRepository $cache,
    ) {
    }

    private function ttlSeconds(): int
    {
        $ttl = config('gas.flow_ttl', 300);

        return is_numeric($ttl) ? (int) $ttl : 300;
    }

    private function cacheKey(string $flowId): string
    {
        return "gas:flow:{$flowId}";
    }

    /**
     * Create and persist a brand new flow.
     *
     * @param  array<string, mixed>  $context
     */
    public function create(
        string $action,
        int $requiredAssuranceLevel,
        ?string $clientId,
        array $context,
    ): AuthFlow {
        $flow = new AuthFlow();
        $flow->action = $action;
        $flow->client_id = $clientId;
        $flow->required_assurance_level = $requiredAssuranceLevel;
        $flow->assurance_level = 0;
        $flow->context = $context;
        $flow->expires_at = Carbon::now()->addSeconds($this->ttlSeconds());
        $flow->save();

        $this->touchCache($flow);

        return $flow;
    }

    /**
     * Resolve a flow by id, validating that it exists and has not expired.
     *
     * @throws AuthFlowException
     */
    public function find(string $flowId): AuthFlow
    {
        $cached = $this->cache->get($this->cacheKey($flowId));

        $flow = $cached instanceof AuthFlow
            ? $cached
            : AuthFlow::query()->find($flowId);

        if (! $flow instanceof AuthFlow) {
            throw AuthFlowException::notFound();
        }

        if ($flow->isExpired()) {
            throw AuthFlowException::expired();
        }

        return $flow;
    }

    /**
     * Persist mutations to a flow and refresh the cache mirror.
     */
    public function save(AuthFlow $flow): void
    {
        $flow->save();
        $this->touchCache($flow);
    }

    /**
     * Remove a flow from the cache (e.g. once completed or failed).
     */
    public function forget(AuthFlow $flow): void
    {
        $this->cache->forget($this->cacheKey($flow->flow_id));
    }

    private function touchCache(AuthFlow $flow): void
    {
        $this->cache->put($this->cacheKey($flow->flow_id), $flow, $this->ttlSeconds());
    }
}
