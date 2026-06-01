<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A verified (or pending) way for a user to authenticate.
 *
 * @property int $id
 * @property int $user_id
 * @property string $type
 * @property string $value
 * @property bool $is_verified
 * @property bool $is_primary
 * @property array<string, mixed>|null $metadata
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read User $user
 */
class UserIdentity extends Model
{
    /** @use HasFactory<\Database\Factories\UserIdentityFactory> */
    use HasFactory;

    public const string TYPE_EMAIL = 'email';

    public const string TYPE_PHONE = 'phone';

    public const string TYPE_GOOGLE = 'google';

    public const string TYPE_APPLE = 'apple';

    public const string TYPE_FACEBOOK = 'facebook';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'type',
        'value',
        'is_verified',
        'is_primary',
        'metadata',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_verified' => 'boolean',
            'is_primary' => 'boolean',
            'metadata' => 'array',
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
