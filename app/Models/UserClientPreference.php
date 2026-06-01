<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Per-device/app memory of the last identity a user selected.
 *
 * @property int $id
 * @property int $user_id
 * @property string $client_id
 * @property int|null $last_identity_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read User $user
 * @property-read UserIdentity|null $lastIdentity
 */
class UserClientPreference extends Model
{
    /** @use HasFactory<\Database\Factories\UserClientPreferenceFactory> */
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'client_id',
        'last_identity_id',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<UserIdentity, $this>
     */
    public function lastIdentity(): BelongsTo
    {
        return $this->belongsTo(UserIdentity::class, 'last_identity_id');
    }
}
