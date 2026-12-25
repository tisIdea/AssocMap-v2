<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;

class MembershipDemographics
{
    public const COLUMNS = ['birth_date' => 'Birth Date', 'sex' => 'Sex'];

    public const SEX_OPTIONS = ['male' => 'Male', 'female' => 'Female'];

    public const APPLICATION_AGE_MESSAGE = 'You must be at least 18 on the day you apply (Philippine time).';

    public const APPROVAL_MESSAGES = [
        'birth_date.required' => 'Enter the member?s birthdate in YYYY-MM-DD format.',
        'birth_date.date_format' => 'Enter a valid birthdate in YYYY-MM-DD format.',
        'birth_date.before_or_equal' => 'The birth date must show the member is at least 18 on the approval date and cannot be in the future.',
    ];

    public static function profileRules(): array
    {
        return [
            'birth_date' => self::birthDateRules('nullable', now('Asia/Manila')->toDateString()),
            'sex' => self::sexRules(),
        ];
    }

    public static function approvalRules(string $approvalDate): array
    {
        return [
            'birth_date' => self::adultBirthDateRules($approvalDate),
            'sex' => self::sexRules(),
        ];
    }

    public static function adultBirthDateRules(string $date): array
    {
        return self::birthDateRules('required', self::latestAdultBirthDate($date));
    }

    public static function latestAdultBirthDate(string $date): string
    {
        return CarbonImmutable::parse($date, 'Asia/Manila')->subYearsNoOverflow(18)->toDateString();
    }

    private static function birthDateRules(string $presence, string $latestBirthDate): array
    {
        return ['bail', $presence, 'string', 'date_format:Y-m-d', 'after_or_equal:0001-01-01', 'before_or_equal:'.$latestBirthDate];
    }

    private static function sexRules(): array
    {
        return ['nullable', 'string', Rule::in(array_keys(self::SEX_OPTIONS))];
    }
}
