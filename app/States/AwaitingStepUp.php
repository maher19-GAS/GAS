<?php

declare(strict_types=1);

namespace App\States;

/**
 * The action requires a higher assurance level than achieved; the engine has
 * issued an inline step-up challenge.
 */
final class AwaitingStepUp extends FlowState
{
    /** @var string */
    public static $name = 'awaiting_step_up';

    public function name(): string
    {
        return self::$name;
    }
}
