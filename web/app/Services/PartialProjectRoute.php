<?php

namespace App\Services;

class PartialProjectRoute
{
    private const MAX_GAP_METERS = 2000;

    public function route(MapboxDirections $directions, array $start, array $site, string $mode): ?array
    {
        $file = resource_path('data/partial-route-places.json');
        if (! is_readable($file)) {
            return null;
        }

        $contents = file_get_contents($file);
        $places = is_string($contents) ? (json_decode($contents, true)['places'] ?? null) : null;
        if (! is_array($places)) {
            return null;
        }

        $nearest = null;
        $nearestDistance = self::MAX_GAP_METERS;
        foreach ($places as $place) {
            $name = $place['name'] ?? null;
            $point = $place['coordinates'] ?? null;
            if (($place['type'] ?? null) !== 'ferry_terminal' || ! is_string($name) || trim($name) === ''
                || ! $directions->validPoint($point)) {
                continue;
            }
            $distance = $directions->metersBetween($site, $point);
            if ($distance > 50 && $distance < $nearestDistance) {
                $nearest = $place;
                $nearestDistance = $distance;
            }
        }

        if ($nearest === null) {
            return null;
        }

        // Try one nearby destination and keep the actual project pin separate.
        $route = $directions->route($start, $nearest['coordinates'], $mode);

        return $route === null ? null : $route + [
            'partial' => ['name' => $nearest['name'], 'site' => $site],
        ];
    }
}
