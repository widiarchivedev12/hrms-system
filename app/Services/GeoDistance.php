<?php

namespace App\Services;

class GeoDistance
{
    private const EARTH_RADIUS_METERS = 6_371_000;

    /**
     * Great-circle distance between two coordinates, using the haversine formula.
     */
    public function meters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $latitudeDelta = deg2rad($lat2 - $lat1);
        $longitudeDelta = deg2rad($lng2 - $lng1);

        $a = sin($latitudeDelta / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($longitudeDelta / 2) ** 2;

        return self::EARTH_RADIUS_METERS * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
