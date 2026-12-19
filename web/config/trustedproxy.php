<?php

$proxies = array_filter(array_map(trim(...), explode(',', (string) env('TRUSTED_PROXIES', ''))), static function (string $entry): bool {
    [$address, $prefix] = array_pad(explode('/', $entry, 2), 2, null);
    if (! filter_var($address, FILTER_VALIDATE_IP)) {
        return false;
    }

    $maxPrefix = str_contains($address, ':') ? 128 : 32;

    return $prefix === null || (ctype_digit($prefix) && (int) $prefix > 0 && (int) $prefix <= $maxPrefix);
});

return [
    'proxies' => array_values($proxies),
    'railway' => filled(env('RAILWAY_ENVIRONMENT_ID')),
];
