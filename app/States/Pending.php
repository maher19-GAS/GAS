<?php

declare(strict_types=1);

namespace App\States;

/**
 * Initial state: a flow has been initiated but no credential proven yet.
 */
final class Pending extends FlowState
{
    /** @var string */
    public static $name = 'pending';

    public function name(): string
    {
        return self::$name;
    }
}
