<?php

namespace App\Services;

use App\Models\Client;
use App\Models\CustomRole;
use App\Models\LocationPing;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RegisteredLocation
{
    public function match(User $actor, float $latitude, float $longitude): ?array
    {
        $point = new LocationPing(compact('latitude', 'longitude'));
        // Both radius validators cap circles at 50 km. Latitude alone also works across the date line.
        $range = [$latitude - 0.46, $latitude + 0.46];
        $sites = DB::table('geofences')->where('company_id', $actor->company_id)
            ->whereBetween('latitude', $range)->orderBy('id')
            ->select('name', 'address', 'latitude', 'longitude', 'radius_m')->cursor();
        $match = $this->nearest($point, $sites, 'geofence');
        if ($match || CustomRole::forUser($actor)?->allows('crm') === false) {
            return $match;
        }

        $clients = Client::visibleTo($actor)->whereNotNull('visit_radius_m')->whereNotNull('longitude')
            ->whereBetween('latitude', $range)->orderBy('id')
            ->select('name', 'address', 'latitude', 'longitude', 'visit_radius_m as radius_m')->toBase()->cursor();

        return $this->nearest($point, $clients, 'client');
    }

    private function nearest(LocationPing $point, iterable $places, string $source): ?array
    {
        $best = null;
        $minimum = INF;
        foreach ($places as $place) {
            $distance = $point->distanceTo($place);
            if ($distance <= $place->radius_m && $distance < $minimum) {
                $minimum = $distance;
                $best = $place;
            }
        }
        if (! $best) {
            return null;
        }

        return [
            'source' => $source,
            'name' => $best->name,
            'address' => filled($best->address) ? $best->address : $best->name,
            'latitude' => (float) $best->latitude,
            'longitude' => (float) $best->longitude,
            'distance_m' => round($minimum, 2),
            'confidence' => null,
            'result_type' => $source,
            'city' => null,
            'state' => null,
            'country' => null,
            'postcode' => null,
        ];
    }
}
