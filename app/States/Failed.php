<?php

declare(strict_types=1);

namespace App\States;

/**
 * Terminal failure state: the flow was blocked or could not complete.
 */
final class Failed extends FlowState
{
    /** @var string */
    public static $name = 'failed';

    public function name(): string
    {
        return self::$name;
    }
}
