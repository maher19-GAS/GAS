<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Authentication assurance levels (loosely aligned with NIST AAL).
 */
enum AssuranceLevel: int
{
    case None = 0;
    case Low = 1;       // single factor (magic link / password)
    case Substantial = 2; // OTP / TOTP
    case High = 3;      // passkey / hardware key

    /**
     * Human readable label.
     */
    public function label(): string
    {
        return match ($this) {
            self::None => 'None',
            self::Low => 'Low (AL1)',
            self::Substantial => 'Substantial (AL2)',
            self::High => 'High (AL3)',
        };
    }

    /**
     * Whether this level satisfies the required level.
     */
    public function satisfies(self $required): bool
    {
        return $this->value >= $required->value;
    }
}
