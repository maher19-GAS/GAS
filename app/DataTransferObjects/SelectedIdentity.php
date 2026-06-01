<?php

declare(strict_types=1);

namespace App\DataTransferObjects;

use App\Models\UserIdentity;

/**
 * The identity chosen for the established session.
 */
final class SelectedIdentity
{
    public function __construct(
        public readonly int $identityId,
        public readonly string $type,
        public readonly string $value,
    ) {
    }

    public static function fromModel(UserIdentity $identity): self
    {
        return new self(
            identityId: $identity->id,
            type: $identity->type,
            value: $identity->value,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'identity_id' => $this->identityId,
            'type' => $this->type,
            'email' => $this->type === UserIdentity::TYPE_EMAIL ? $this->value : null,
            'value' => $this->value,
        ];
    }
}
