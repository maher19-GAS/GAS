<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * GAS core user profile.
 *
 * A single profile can own multiple verified identities (emails, phones,
 * social logins). The optional `email`/`password` columns exist purely for
 * Breeze dashboard compatibility.
 *
 * @property int $id
 * @property string $name
 * @property string|null $email
 * @property \Illuminate\Support\Carbon|null $email_verified_at
 * @property string|null $password
 * @property string|null $remember_token
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, UserIdentity> $identities
 * @property-read \Illuminate\Database\Eloquent\Collection<int, WebauthnCredential> $webauthnCredentials
 * @property-read \Illuminate\Database\Eloquent\Collection<int, UserClientPreference> $clientPreferences
 */
class User extends Authenticatable implements MustVerifyEmail, OAuthenticatable
{
    use HasApiTokens;

    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use LogsActivity;
    use Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * All verified and unverified identities owned by this user.
     *
     * @return HasMany<UserIdentity, $this>
     */
    public function identities(): HasMany
    {
        return $this->hasMany(UserIdentity::class);
    }

    /**
     * Only the verified identities, eligible for selection at login.
     *
     * @return HasMany<UserIdentity, $this>
     */
    public function verifiedIdentities(): HasMany
    {
        return $this->hasMany(UserIdentity::class)->where('is_verified', true);
    }

    /**
     * Registered WebAuthn (passkey) credentials.
     *
     * @return HasMany<WebauthnCredential, $this>
     */
    public function webauthnCredentials(): HasMany
    {
        return $this->hasMany(WebauthnCredential::class);
    }

    /**
     * Per-device/app identity selection memory.
     *
     * @return HasMany<UserClientPreference, $this>
     */
    public function clientPreferences(): HasMany
    {
        return $this->hasMany(UserClientPreference::class);
    }

    /**
     * Activity log configuration for auditing.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'email'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }
}
