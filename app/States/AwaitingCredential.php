<?php

declare(strict_types=1);

namespace App\States;

/**
 * The engine has issued a credential challenge (passkey, OTP, magic link,
 * redirect) and is waiting for the client to respond.
 */
final class AwaitingCredential extends FlowState
{
    /** @var string */
    public static $name = 'awaiting_credential';

    public function name(): string
    {
        return self::$name;
    }
}
