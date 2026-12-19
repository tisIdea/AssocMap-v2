<?php

// Defines the user record and its relationships.

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUuids, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'first_name',
        'middle_name',
        'last_name',
        'contact_number',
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

    protected $attributes = ['role' => AccountRole::AssociationMember->value, 'status' => AccountStatus::Active->value];

    public function hasVerifiedAssociationIdentity(): bool
    {
        return $this->email_verified_at !== null || $this->roster_identity_verified_at !== null;
    }

    protected function role(): Attribute
    {
        return Attribute::set(function (AccountRole|string $value): array {
            $role = $value instanceof AccountRole ? $value : AccountRole::from($value);

            return ['role' => $role->value, 'staff_role' => $role->legacy()];
        });
    }

    protected function status(): Attribute
    {
        return Attribute::set(function (AccountStatus|string $value): array {
            $status = $value instanceof AccountStatus ? $value : AccountStatus::from($value);

            return ['status' => $status->value, 'is_active' => $status === AccountStatus::Active];
        });
    }

    protected function staffRole(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value, array $attributes) => isset($attributes['role']) ? $this->role->legacy() : $value,
            set: fn (?string $value) => ['staff_role' => $value, 'role' => AccountRole::fromLegacy($value)->value],
        );
    }

    protected function isActive(): Attribute
    {
        return Attribute::make(
            get: fn ($value, array $attributes) => isset($attributes['status']) ? $this->status === AccountStatus::Active : (bool) $value,
            set: fn (bool $value) => ['is_active' => $value, 'status' => ($value ? AccountStatus::Active : AccountStatus::Suspended)->value],
        );
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'roster_identity_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => AccountRole::class,
            'status' => AccountStatus::class,
        ];
    }
}
