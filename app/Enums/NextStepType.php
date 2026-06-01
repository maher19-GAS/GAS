<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The type of next instruction returned to the client during a flow.
 */
enum NextStepType: string
{
    case WebauthnGet = 'webauthn.get';
    case WebauthnCreate = 'webauthn.create';
    case Otp = 'otp';
    case MagicLink = 'magic_link';
    case Redirect = 'redirect';
    case SelectIdentity = 'select-identity';
}
