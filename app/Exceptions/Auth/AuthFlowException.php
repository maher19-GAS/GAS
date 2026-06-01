<?php

declare(strict_types=1);

namespace App\Exceptions\Auth;

use RuntimeException;

/**
 * Raised when an authentication flow cannot proceed (blocked by risk,
 * invalid credential, expired flow, invalid transition, etc.).
 */
final class AuthFlowException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $status = 422,
        public readonly string $errorCode = 'auth_flow_error',
    ) {
        parent::__construct($message);
    }

    public static function blocked(string $reason): self
    {
        return new self($reason, 403, 'risk_blocked');
    }

    public static function notFound(): self
    {
        return new self('Authentication flow not found or expired.', 404, 'flow_not_found');
    }

    public static function expired(): self
    {
        return new self('Authentication flow has expired.', 410, 'flow_expired');
    }

    public static function invalidCredential(string $message = 'Invalid credential provided.'): self
    {
        return new self($message, 422, 'invalid_credential');
    }

    public static function invalidState(string $message): self
    {
        return new self($message, 409, 'invalid_state');
    }
}
