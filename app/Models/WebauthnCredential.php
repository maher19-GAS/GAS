<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A FIDO2 / WebAuthn passkey credential belonging to a user.
 *
 * @property int $id
 * @property int $user_id
 * @property string|null $name
 * @property string $credential_id
 * @property string $public_key
 * @property int $counter
 * @property string|null $transports
 * @property \Illuminate\Support\Carbon|null $last_used_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read User $user
 */
class WebauthnCredential extends Model
{
    /** @use HasFactory<\Database\Factories\WebauthnCredentialFactory> */
    use HasFactory;

    public const string TRANSPORT_PLATFORM = 'platform';

    public const string TRANSPORT_CROSS_PLATFORM = 'cross-platform';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'name',
        'credential_id',
        'public_key',
        'counter',
        'transports',
        'last_used_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'counter' => 'integer',
            'last_used_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
