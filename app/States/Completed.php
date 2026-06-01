<?php

declare(strict_types=1);

namespace App\States;

/**
 * Terminal success state: a token set has been issued.
 */
final class Completed extends FlowState
{
    /** @var string */
    public static $name = 'completed';

    public function name(): string
    {
        return self::$name;
    }
}
