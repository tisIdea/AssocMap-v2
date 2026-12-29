<?php

// Defines the user record and its relationships.

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    // Empty models also need the schema type: eager loads build their key query before hydration.
    public function getKeyType()
    {
        $key = $this->attributes[$this->getKeyName()] ?? null;

        if (is_string($key) && Str::isUuid($key)) {
            return 'string';
        }

        if ($key === null && $this->usesUuidKey()) {
            return 'string';
        }

        return parent::getKeyType();
    }

    protected static function booted(): void
    {
        static::creating(function (User $user): void {
            // The final database requires UUIDs, while legacy installations use numeric IDs.
            if ($user->usesUuidKey()) {
                $user->setIncrementing(false);
                $user->{$user->getKeyName()} ??= (string) Str::uuid7();
            }
        });
    }

    private function usesUuidKey(): bool
    {
        $connection = $this->getConnection();

        return $connection->getDriverName() === 'pgsql'
            && $connection->getSchemaBuilder()->getColumnType($this->getTable(), $this->getKeyName()) === 'uuid';
    }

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
            'is_active' => 'boolean',
        ];
    }
}
