<?php

namespace App\Services\Attendance;

use App\Models\WorkSite;

class GeofenceService
{
    public function distanceInMeters(float $latitude, float $longitude, WorkSite $workSite): float
    {
        $earthRadiusMeters = 6_371_000;
        $latitudeDelta = deg2rad($workSite->latitude - $latitude);
        $longitudeDelta = deg2rad($workSite->longitude - $longitude);
        $a = sin($latitudeDelta / 2) ** 2
            + cos(deg2rad($latitude)) * cos(deg2rad($workSite->latitude))
            * sin($longitudeDelta / 2) ** 2;
        $a = min(1.0, max(0.0, $a));

        return $earthRadiusMeters * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
