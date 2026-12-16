<?php

namespace App\Http\Controllers\Api;

use App\Models\Client;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ClientController
{
    private function directory(Request $r)
    {
        $data = $r->validate(['q' => 'sometimes|string|max:100', 'owner_id' => 'sometimes|integer|min:1']);
        $query = Client::visibleTo($r->user());
        if (isset($data['owner_id'])) {
            $query->where('owner_id', $data['owner_id']);
        }
        if (isset($data['q'])) {
            $pattern = '%'.$data['q'].'%';
            $query->where(fn ($q) => $q->where('name', 'like', $pattern)->orWhere('company', 'like', $pattern)->orWhere('phone', 'like', $pattern)->orWhere('email', 'like', $pattern));
        }

        return $query;
    }

    public function index(Request $r)
    {
        return $this->directory($r)->latest('id')->paginate(20)->withQueryString();
    }

    public function map(Request $r)
    {
        return $this->directory($r)->whereNotNull('latitude')->whereNotNull('longitude')->select('id', 'name', 'company', 'address', 'owner_id', 'latitude', 'longitude', 'visit_radius_m')->orderBy('id')->paginate(100)->withQueryString();
    }

    public function show(Request $r, int $client)
    {
        return Client::visibleTo($r->user())->findOrFail($client);
    }

    public function store(Request $r)
    {
        return $this->save($r, null);
    }

    public function update(Request $r, int $client)
    {
        return $this->save($r, $client);
    }

    private function save(Request $r, ?int $id)
    {
        $data = $r->validate(['name' => [$id ? 'sometimes' : 'bail', 'required', 'string', 'max:180'], 'company' => 'nullable|string|max:180', 'phone' => 'nullable|string|max:30', 'email' => 'nullable|email|max:255', 'address' => 'nullable|string|max:2000', 'notes' => 'nullable|string|max:5000', 'owner_id' => $id ? 'prohibited' : 'sometimes|integer|min:1', 'latitude' => 'nullable|numeric|between:-90,90', 'longitude' => 'nullable|numeric|between:-180,180', 'visit_radius_m' => 'nullable|integer|between:10,50000', 'custom_fields' => 'nullable|array|max:40', 'custom_fields.*' => 'nullable|string|max:500']);
        foreach (array_keys($data['custom_fields'] ?? []) as $key) {
            if (! preg_match('/^[a-zA-Z][a-zA-Z0-9_]{0,49}$/D', (string) $key)) {
                throw ValidationException::withMessages(['custom_fields' => 'Use named keys containing letters, digits and underscores.']);
            }
        }

        return DB::transaction(function () use ($r, $id, $data) {
            $actor = $r->user();
            $client = $id ? Client::visibleTo($actor)->lockForUpdate()->findOrFail($id) : new Client;
            if (! in_array($actor->role, ['admin', 'manager'], true) && (isset($data['visit_radius_m']) || ($client->visit_radius_m && array_intersect(['latitude', 'longitude', 'visit_radius_m'], array_keys($data))))) {
                abort(403);
            }
            if (! $id) {
                $client->owner_id = $actor->visibleUsers()->where('is_active', true)->findOrFail($data['owner_id'] ?? $actor->id)->id;
                $client->created_by = $actor->id;
            }
            unset($data['owner_id']);
            $client->fill($data);
            if (($client->latitude === null) !== ($client->longitude === null) || ($client->visit_radius_m && $client->latitude === null)) {
                throw ValidationException::withMessages(['latitude' => 'Provide both coordinates for a location or remove both and disable the radius.']);
            }
            $client->save();
            $client->activity($actor, $id ? 'client_updated' : 'client_created', $client->id);

            return response()->json($client->refresh(), $id ? 200 : 201);
        });
    }

    public function activity(Request $r, int $id)
    {
        $client = $this->show($r, $id);

        return DB::table('client_activities')->where('client_id',$client->id)->latest('created_at')->latest('id')->paginate(30);
    }
}
