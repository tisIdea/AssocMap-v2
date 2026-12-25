<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class MapboxDirections
{
    private const SNAP_RADIUS_METERS = 50;

    public function route(array $start, array $destination, string $mode): ?array
    {
        $token = config('services.mapbox.directions_token');
        abort_unless(is_string($token) && preg_match('/\Apk\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\z/', $token), 503);

        $profile = $mode === 'drive' ? 'driving' : 'walking';
        $coordinates = implode(',', $start).';'.implode(',', $destination);
        try {
            $response = Http::acceptJson()->connectTimeout(3)->timeout(8)->withoutRedirecting()
                ->get("https://api.mapbox.com/directions/v5/mapbox/{$profile}/{$coordinates}", [
                    'access_token' => $token,
                    'radiuses' => self::SNAP_RADIUS_METERS.';'.self::SNAP_RADIUS_METERS,
                    'exclude' => 'ferry',
                    'steps' => 'true',
                    'geometries' => 'geojson',
                    'overview' => 'full',
                ]);
        } catch (ConnectionException) {
            // Client exceptions can contain the request URL, including the token and visitor coordinates.
            abort(503);
        }

        abort_unless($response->successful(), 503);
        $code = $response->json('code');
        if (in_array($code, ['NoRoute', 'NoSegment'], true)) {
            return null;
        }

        $route = $response->json('routes.0');
        abort_unless($code === 'Ok' && is_array($route), 503);

        return $this->preview($route, $profile, $start, $destination);
    }

    private function preview(array $route, string $profile, array $start, array $destination): ?array
    {
        $line = $route['geometry'] ?? null;
        $points = $line['coordinates'] ?? null;
        $legs = $route['legs'] ?? null;
        $steps = $legs[0]['steps'] ?? null;
        abort_unless(($line['type'] ?? null) === 'LineString' && is_array($points)
            && array_is_list($points) && count($points) > 1 && collect($points)->every($this->validPoint(...))
            && is_array($legs) && count($legs) === 1 && is_array($steps) && array_is_list($steps) && $steps !== []
            && $this->nonnegative($route['distance'] ?? null)
            && $this->nonnegative($route['duration'] ?? null), 503);

        // Mapbox treats exclusions as best-effort. Accept only steps for the requested land mode.
        if (! collect($steps)->every(fn ($step) => $this->isLandStep($step, $profile))
            || $this->metersBetween($start, $points[0]) > self::SNAP_RADIUS_METERS
            || $this->metersBetween($destination, $points[array_key_last($points)]) > self::SNAP_RADIUS_METERS) {
            return null;
        }

        $instructions = [];
        foreach ($steps as $step) {
            $instruction = $step['maneuver']['instruction'] ?? null;
            abort_unless(is_string($instruction) && trim($instruction) !== '' && $this->nonnegative($step['distance'] ?? null), 503);
            $instructions[] = ['instruction' => $instruction, 'distance' => $step['distance']];
        }

        return [
            'geometry' => ['type' => 'LineString', 'coordinates' => $points],
            'distance' => $route['distance'],
            'duration' => $route['duration'],
            'steps' => $instructions,
        ];
    }

    private function isLandStep(mixed $step, string $profile): bool
    {
        $intersections = is_array($step) ? ($step['intersections'] ?? null) : null;

        return is_array($intersections) && array_is_list($intersections) && $intersections !== []
            && ($step['mode'] ?? null) === $profile
            && collect($intersections)->every(
                fn ($intersection) => is_array($intersection)
                    && is_array($intersection['classes'] ?? [])
                    && ! in_array('ferry', $intersection['classes'] ?? [], true)
            );
    }

    public function validPoint(mixed $point): bool
    {
        return is_array($point) && array_is_list($point) && count($point) === 2
            && (is_int($point[0]) || is_float($point[0])) && abs($point[0]) <= 180
            && (is_int($point[1]) || is_float($point[1])) && abs($point[1]) <= 90;
    }

    private function nonnegative(mixed $value): bool
    {
        return (is_int($value) || is_float($value)) && is_finite($value) && $value >= 0;
    }

    public function metersBetween(array $a, array $b): float
    {
        $latA = deg2rad($a[1]);
        $latB = deg2rad($b[1]);
        $h = sin(($latB - $latA) / 2) ** 2
            + cos($latA) * cos($latB) * sin(deg2rad($b[0] - $a[0]) / 2) ** 2;

        return 12742000 * asin(sqrt(min(1, $h)));
    }
}
