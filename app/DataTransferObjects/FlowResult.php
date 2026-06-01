<?php

declare(strict_types=1);

namespace App\DataTransferObjects;

/**
 * Unified result of an orchestration step, returned by both `initiate` and
 * `continue`. Either carries a {@see NextStep} (status "more") or a
 * {@see SessionTokens} (status "completed").
 */
final class FlowResult
{
    public const string STATUS_MORE = 'more';

    public const string STATUS_COMPLETED = 'completed';

    private function __construct(
        public readonly string $flowId,
        public readonly string $status,
        public readonly ?NextStep $next,
        public readonly ?SessionTokens $session,
    ) {
    }

    public static function more(string $flowId, NextStep $next): self
    {
        return new self($flowId, self::STATUS_MORE, $next, null);
    }

    public static function completed(string $flowId, SessionTokens $session): self
    {
        return new self($flowId, self::STATUS_COMPLETED, null, $session);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $payload = [
            'flow_id' => $this->flowId,
            'status' => $this->status,
        ];

        if ($this->next !== null) {
            $payload['next'] = $this->next->toArray();
        }

        if ($this->session !== null) {
            $payload['session'] = $this->session->toArray();
        }

        return $payload;
    }
}
