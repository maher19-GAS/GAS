<?php

declare(strict_types=1);

namespace App\DataTransferObjects;

/**
 * Result of the pre-authentication / final risk assessment.
 */
final class RiskAssessment
{
    /**
     * @param  int  $score  0 (no risk) .. 100 (critical)
     * @param  list<string>  $reasons
     */
    public function __construct(
        public readonly int $score,
        public readonly array $reasons,
    ) {
    }

    public function shouldBlock(int $threshold): bool
    {
        return $this->score >= $threshold;
    }

    public function requiresStepUp(int $threshold): bool
    {
        return $this->score >= $threshold;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'score' => $this->score,
            'reasons' => $this->reasons,
        ];
    }
}
