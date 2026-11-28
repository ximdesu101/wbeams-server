<?php

namespace App\Models\Recipient;

use App\Models\Operator\AlertRecipientRead;
use App\Support\ProfilePhoto;
use Database\Factories\RecipientFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;

/**
 * @property string $role
 * @property Carbon|null $email_verified_at
 * @property Carbon|null $phone_verified_at
 * @property bool $phone_verified
 *
 * @method \Laravel\Sanctum\PersonalAccessToken|null currentAccessToken()
 * @method \Illuminate\Database\Eloquent\Relations\MorphMany<\Laravel\Sanctum\PersonalAccessToken, $this> tokens()
 */
class Recipient extends Authenticatable
{
    /** @use HasFactory<RecipientFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected static function newFactory(): RecipientFactory
    {
        return RecipientFactory::new();
    }

    protected $table = 'recipients';

    protected $fillable = [
        'id_number',
        'first_name',
        'middle_name',
        'last_name',
        'photo',
        'role',
        'student_program',
        'student_year',
        'contact_number',
        'phone_verified_at',
        'email',
        'email_verified_at',
        'password',
        'status',
        'address',
    ];

    protected $hidden = [
        'password',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'address' => 'array',
            'phone_verified_at' => 'datetime',
            'email_verified_at' => 'datetime',
        ];
    }

    /**
     * @return Attribute<string|null, never>
     */
    protected function photoUrl(): Attribute
    {
        return Attribute::make(
            get: fn () => ProfilePhoto::url($this->photo),
        );
    }

    /**
     * @return Attribute<bool, never>
     */
    protected function phoneVerified(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->hasVerifiedPhone(),
        );
    }

    /** @return HasMany<AlertRecipientRead, $this> */
    public function reads(): HasMany
    {
        return $this->hasMany(AlertRecipientRead::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isDeactivated(): bool
    {
        return $this->status === 'deactivated';
    }

    public function hasVerifiedPhone(): bool
    {
        return $this->phone_verified_at !== null;
    }

    public function hasVerifiedEmail(): bool
    {
        return $this->email_verified_at !== null;
    }

    /** @return HasMany<AlertFeedback, $this> */
    public function alertFeedback(): HasMany
    {
        return $this->hasMany(AlertFeedback::class);
    }

    /** @return HasMany<OperatorFeedback, $this> */
    public function operatorFeedback(): HasMany
    {
        return $this->hasMany(OperatorFeedback::class);
    }

    /** @return HasMany<SystemFeedback, $this> */
    public function systemFeedback(): HasMany
    {
        return $this->hasMany(SystemFeedback::class);
    }
}
