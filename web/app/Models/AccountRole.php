<?php

namespace App\Models;

enum AccountRole: string
{
    case Admin = 'admin';
    case FieldOfficer = 'field_officer';
    case AssociationMember = 'association_member';

    public function home(): string
    {
        return match ($this) {
            self::Admin => '/admin',
            self::FieldOfficer => '/field',
            self::AssociationMember => '/association',
        };
    }

    public static function fromLegacy(?string $role): self
    {
        return match ($role) {
            'system_admin' => self::Admin,
            'field_officer' => self::FieldOfficer,
            default => self::AssociationMember,
        };
    }

    public function legacy(): ?string
    {
        return match ($this) {
            self::Admin => 'system_admin',
            self::FieldOfficer => self::FieldOfficer->value,
            self::AssociationMember => null,
        };
    }
}
