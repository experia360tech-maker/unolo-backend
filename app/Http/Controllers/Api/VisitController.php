<?php

namespace App\Http\Controllers\Api;

use App\Models\Beat;
use App\Models\Client;
use App\Models\ClientPlan;
use App\Models\LocationPing;
use App\Models\Visit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class VisitController
{
    public function index(Request $r)
    {
        $data = $r->validate(['client_id' => 'sometimes|integer|min:1', 'scope' => 'sometimes|in:mine,team']);
        $visits = Visit::visibleTo($r->user())->with('client');
        if (isset($data['client_id'])) {
            $visits->where('client_id', $data['client_id']);
        } elseif (($data['scope'] ?? 'mine') === 'mine') {
            $visits->where('user_id', $r->user()->id);
        }

        return $visits->latest('check_in_at')->latest('id')->paginate(20)->withQueryString();
    }

    public function show(Request $r, int $visit)
    {
        return Visit::visibleTo($r->user())->with('client')->findOrFail($visit);
    }

    public function store(Request $r)
    {
        $data = $r->validate(['beat_id' => 'nullable|integer|min:1', 'client_id' => 'required|integer|min:1', 'plan_id' => 'nullable|integer|min:1', 'latitude' => 'nullable|required_with:longitude|numeric|between:-90,90', 'longitude' => 'nullable|required_with:latitude|numeric|between:-180,180', 'notes' => 'nullable|string|max:5000', 'outcome' => 'nullable|string|max:2000', 'photo' => 'nullable|file|image|mimes:jpg,jpeg,png|max:5120']);
        $path = null;
        try {
            return DB::transaction(function () use ($r, $data, &$path) {
                $actor = $r->user();
                $client = Client::visibleTo($actor)->lockForUpdate()->findOrFail($data['client_id']);
                $stop = null;
                if (isset($data['beat_id'])) {
                    $beat = Beat::where('user_id', $actor->id)->lockForUpdate()->findOrFail($data['beat_id']);
                    abort_if($beat->cancelled_at || $beat->work_date !== now(Beat::ZONE)->toDateString(), 409, 'Route is not active today.');
                    $stop = $beat->stops()->where('client_id', $client->id)->lockForUpdate()->firstOrFail();
                    abort_if($stop->visit_id, 409, 'Stop already completed.');
                }
                unset($data['beat_id']);
                $visit = new Visit($data + ['user_id' => $actor->id, 'check_in_at' => now()]);
                if (isset($data['latitude'],$data['longitude'],$client->latitude,$client->longitude)) {
                    $distance = (new LocationPing($data))->distanceTo($client);
                    $visit->distance_m = round($distance, 2);
                }
                if ($client->visit_radius_m) {
                    if (! isset($distance) || $distance > $client->visit_radius_m) {
                        throw ValidationException::withMessages(['latitude' => 'Check in within the client radius using both coordinates.']);
                    }
                    $visit->verified_radius_m = $client->visit_radius_m;
                }
                if (isset($data['plan_id'])) {
                    $plan = ClientPlan::where('client_id', $client->id)->where('type', 'visit')->lockForUpdate()->findOrFail($data['plan_id']);
                    abort_unless($plan->status === 'scheduled', 409, 'Plan is closed.');
                    $plan->update(['status' => 'completed']);
                    $client->activity($actor, 'plan_completed', $plan->id);
                }
                if ($r->hasFile('photo')) {
                    $path = $r->file('photo')->store('client-visits', 'local');
                    abort_unless($path, 500);
                    $visit->photo_path = $path;
                }
                $visit->save();
                if ($stop) {
                    $stop->visit_id = $visit->id;
                    $stop->save();
                }
                $client->activity($actor, 'visit_checked_in', $visit->id);

                return response()->json($visit->refresh(), 201);
            });
        } catch (Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }
    }

    public function checkout(Request $r, int $id)
    {
        $data = $r->validate(['notes' => 'nullable|string|max:5000', 'outcome' => 'nullable|string|max:2000']);

        return DB::transaction(function () use ($r, $id, $data) {
            $visit = Visit::visibleTo($r->user())->where('user_id', $r->user()->id)->lockForUpdate()->findOrFail($id);
            abort_if($visit->check_out_at, 409, 'Already checked out.');
            $visit->update($data + ['check_out_at' => now()]);
            $visit->client->activity($r->user(), 'visit_checked_out', $id);

            return $visit;
        });
    }

    public function photo(Request $r, int $id)
    {
        $visit = Visit::visibleTo($r->user())->findOrFail($id);
        abort_unless($visit->photo_path && Storage::disk('local')->exists($visit->photo_path), 404);

        return Storage::disk('local')->response($visit->photo_path,null,['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
