<?php

namespace App\Models;

enum AssociationPosition: string
{
    case President = 'president';
    case VicePresident = 'vice_president';
    case Secretary = 'secretary';
    case Treasurer = 'treasurer';
    case Member = 'member';

    public const OFFICER_CODES = [self::President->value, self::VicePresident->value, self::Secretary->value, self::Treasurer->value];

    public function id(): int
    {
        return match ($this) {
            self::President => 1,
            self::VicePresident => 2,
            self::Secretary => 3,
            self::Treasurer => 4,
            self::Member => 5,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::President => 'President',
            self::VicePresident => 'Vice President',
            self::Secretary => 'Secretary',
            self::Treasurer => 'Treasurer',
            self::Member => 'Member',
        };
    }

    public static function fromCsv(string $value): ?self
    {
        return match (mb_strtolower(trim($value))) {
            '', 'member' => self::Member,
            'president' => self::President,
            'vice president' => self::VicePresident,
            'secretary' => self::Secretary,
            'treasurer' => self::Treasurer,
            default => null,
        };
    }
}
