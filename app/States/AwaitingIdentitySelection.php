<?php

declare(strict_types=1);

namespace App\States;

/**
 * The user is identified and has multiple verified identities; the engine is
 * waiting for them to choose which one to use for the session.
 */
final class AwaitingIdentitySelection extends FlowState
{
    /** @var string */
    public static $name = 'awaiting_identity_selection';

    public function name(): string
    {
        return self::$name;
    }
}
