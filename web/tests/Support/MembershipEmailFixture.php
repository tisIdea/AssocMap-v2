<?php

namespace Tests\Support;

use App\Services\MembershipEmailProof;

final class MembershipEmailFixture
{
    public static function application(string $association, string $email): array
    {
        return [MembershipEmailProof::APPLICATION => self::verified($association, $email)];
    }

    public static function replacement(string $email): array
    {
        return [MembershipEmailProof::REPLACEMENT => self::verified(session('membership_activation.request_id'), $email)];
    }

    private static function verified(string $context, string $email): array
    {
        return ['context' => $context, 'email' => $email, 'verified' => true, 'expires' => now()->addMinutes(30)->timestamp];
    }
}
