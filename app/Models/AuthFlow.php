<?php

declare(strict_types=1);

namespace App\Models;

use App\States\FlowState;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\ModelStates\HasStates;

/**
 * Ephemeral authentication flow state object driven by a state machine.
 *
 * @property string $flow_id
 * @property int|null $user_id
 * @property \App\States\FlowState $state
 * @property string $action
 * @property string|null $client_id
 * @property int $assurance_level
 * @property int $required_assurance_level
 * @property array<string, mixed>|null $context
 * @property \Illuminate\Support\Carbon|null $expires_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read User|null $user
 */
class AuthFlow extends Model
{
    /** @use HasFactory<\Database\Factories\AuthFlowFactory> */
    use HasFactory;

    use HasStates;
    use HasUuids;

    /**
     * @var string
     */
    protected $primaryKey = 'flow_id';

    /**
     * @var string
     */
    protected $keyType = 'string';

    /**
     * @var bool
     */
    public $incrementing = false;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'flow_id',
        'user_id',
        'state',
        'action',
        'client_id',
        'assurance_level',
        'required_assurance_level',
        'context',
        'expires_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'state' => FlowState::class,
            'assurance_level' => 'integer',
            'required_assurance_level' => 'integer',
            'context' => 'array',
            'expires_at' => 'datetime',
        ];
    }

    /**
     * Columns eligible for the HasUuids generator.
     *
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['flow_id'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Read a value from the JSON context bag.
     */
    public function context(string $key, mixed $default = null): mixed
    {
        $context = $this->context ?? [];

        return $context[$key] ?? $default;
    }

    /**
     * Merge values into the JSON context bag (does not persist).
     *
     * @param  array<string, mixed>  $values
     */
    public function mergeContext(array $values): void
    {
        $this->context = array_merge($this->context ?? [], $values);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }
}
