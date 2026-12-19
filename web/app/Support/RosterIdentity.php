<?php

namespace App\Support;

use Normalizer;

final class RosterIdentity
{
    public static function key(array $identity): string
    {
        return self::columns($identity)['identity_key'];
    }

    public static function columns(array $identity): array
    {
        $names = [];
        foreach (['first_name', 'middle_name', 'last_name', 'suffix'] as $field) {
            $value = Normalizer::normalize($identity[$field] ?? '', Normalizer::FORM_KC);
            $value = Normalizer::normalize(mb_strtolower($value ?: '', 'UTF-8'), Normalizer::FORM_D);
            $value = preg_replace('/[\p{M}\p{P}]/u', '', $value ?: '');
            $names[$field] = trim(preg_replace('/\s+/u', ' ', $value));
        }

        $canonical = json_encode($names, JSON_THROW_ON_ERROR);

        return ['canonical_identity' => $canonical, 'identity_key' => hash('sha256', $canonical)];
    }
}
