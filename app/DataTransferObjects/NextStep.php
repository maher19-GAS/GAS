<?php

declare(strict_types=1);

namespace App\DataTransferObjects;

use App\Enums\NextStepType;

/**
 * A single instruction returned to the client telling it what to do next.
 */
final class NextStep
{
    /**
     * @param  array<string, mixed>  $options
     */
    public function __construct(
        public readonly NextStepType $type,
        public readonly array $options = [],
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type->value,
            'options' => $this->options,
        ];
    }
}
