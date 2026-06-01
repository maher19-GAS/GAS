<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Intent-driven actions a client can request. Each action maps to a required
 * assurance level via {@see self::requiredAssuranceLevel()}.
 */
enum AuthAction: string
{
    case Login = 'login';
    case Payment = 'payment';
    case AdminAccess = 'admin-access';

    /**
     * The minimum assurance level required to complete this action.
     */
    public function requiredAssuranceLevel(): AssuranceLevel
    {
        return match ($this) {
            self::Login => AssuranceLevel::Low,
            self::Payment => AssuranceLevel::Substantial,
            self::AdminAccess => AssuranceLevel::High,
        };
    }

    /**
     * Resolve an action from a raw client string, defaulting to Login.
     */
    public static function fromString(?string $value): self
    {
        return self::tryFrom($value ?? '') ?? self::Login;
    }
}
