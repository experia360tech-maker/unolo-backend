<?php

namespace App\Http\Controllers\Api;

use App\Models\LocationPing;
use App\Services\RegisteredLocation;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class LocationLookupController
{
    public function __invoke(Request $request, RegisteredLocation $locations, string $operation)
    {
        if ($operation === 'reverse') {
            $data = $request->validate([
                'latitude' => 'required|numeric|between:-90,90',
                'longitude' => 'required|numeric|between:-180,180',
            ]);
            $params = ['lat' => (float) $data['latitude'], 'lon' => (float) $data['longitude'], 'limit' => 1];
            $match = $locations->match($request->user(), $params['lat'], $params['lon']);
            if ($match) {
                return response()->json(['data' => [$match], 'attribution' => null]);
            }
        } else {
            $data = $request->validate(['q' => 'required|string|min:3|max:200']);
            $params = ['text' => $data['q'], 'limit' => 5];
        }

        $key = config('geoapify.key');
        abort_if(blank($key), 503, 'Location lookup is unavailable.');
        $cacheKey = 'geo:v3:'.$request->user()->company_id.':'.$operation.':'.hash('sha256', serialize($params));
        $places = Cache::remember($cacheKey, 3600, function () use ($operation, $params, $key) {
            try {
                $response = Http::withoutRedirecting()->connectTimeout(2)->timeout(5)
                    ->get(rtrim(config('geoapify.url'), '/').'/v1/geocode/'.$operation,
                        $params + ['format' => 'json', 'apiKey' => $key]);
            } catch (ConnectionException) {
                abort(503, 'Location lookup is unavailable.');
            }

            abort_if($response->status() === 429, 503, 'Location lookup is temporarily unavailable.');
            $results = $response->json('results');
            abort_unless($response->successful() && is_array($results) && array_is_list($results), 502, 'Invalid location service response.');

            $places = [];
            foreach (array_slice($results, 0, $params['limit']) as $result) {
                abort_unless(is_string($result['formatted'] ?? null)
                    && is_numeric($result['lat'] ?? null) && abs($result['lat']) <= 90
                    && is_numeric($result['lon'] ?? null) && abs($result['lon']) <= 180,
                    502, 'Invalid location service response.');
                $place = [
                    'address' => $result['formatted'],
                    'latitude' => (float) $result['lat'],
                    'longitude' => (float) $result['lon'],
                    'city' => $result['city'] ?? null,
                    'state' => $result['state'] ?? null,
                    'country' => $result['country'] ?? null,
                    'postcode' => $result['postcode'] ?? null,
                ];
                if ($operation === 'reverse') {
                    $place['source'] = 'geoapify';
                    $distance = $result['distance'] ?? null;
                    if (! is_numeric($distance) || $distance < 0) {
                        $origin = new LocationPing(['latitude' => $params['lat'], 'longitude' => $params['lon']]);
                        $distance = $origin->distanceTo((object) $place);
                    }
                    $confidence = $result['rank']['confidence'] ?? null;
                    $place['distance_m'] = round((float) $distance, 2);
                    $place['confidence'] = is_numeric($confidence) && $confidence >= 0 && $confidence <= 1
                        ? (float) $confidence : null;
                    $place['result_type'] = is_string($result['result_type'] ?? null) ? $result['result_type'] : null;
                }
                $places[] = $place;
            }

            return $places;
        });

        return response()->json(['data' => $places, 'attribution' => 'Powered by Geoapify | © OpenStreetMap contributors']);
    }
}
