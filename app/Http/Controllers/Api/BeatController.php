<?php

namespace App\Http\Controllers\Api;

use App\Models\Beat;
use App\Models\Client;
use App\Models\LocationPing;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BeatController
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'work_date' => 'sometimes|date_format:Y-m-d',
            'user_id' => 'sometimes|integer|min:1',
        ]);

        return Beat::visibleTo($request->user())->where($filters)
            ->withCount(['stops', 'stops as completed_count' => fn ($q) => $q->whereNotNull('visit_id')])
            ->orderBy('work_date')->orderBy('id')->paginate(30)->withQueryString();
    }

    public function show(Request $request, int $id)
    {
        $beat = Beat::visibleTo($request->user())->with([
            'stops.client:id,name,address',
            'stops.visit:id,check_in_at,latitude,longitude',
        ])->findOrFail($id);
        $start = Carbon::parse($beat->work_date, Beat::ZONE)->utc();
        $beat->day_gps_m = LocationPing::where('user_id', $beat->user_id)
            ->where('recorded_at', '>=', $start)->where('recorded_at', '<', $start->copy()->addDay())
            ->selectRaw('sum(step_m) as metres')->value('metres');
        $completed = $beat->stops->whereNotNull('visit_id')->sortBy('visit_id');
        $beat->actual_client_ids = $completed->pluck('client_id');
        $distance = 0;
        $previous = null;
        foreach ($completed as $stop) {
            if (! isset($stop->visit->latitude, $stop->visit->longitude)) {
                $distance = null;
                break;
            }
            $distance += $previous?->distanceTo($stop->visit) ?? 0;
            $previous = new LocationPing($stop->visit->only('latitude', 'longitude'));
        }
        $beat->actual_m = $distance === null ? null : round($distance);
        $beat->completed_count = count($beat->actual_client_ids);

        return $beat;
    }

    private function authorizePlanner(User $actor): void
    {
        abort_unless(in_array($actor->role, ['admin', 'manager'], true), 403);
    }

    public function store(Request $request)
    {
        $actor = $request->user();
        $this->authorizePlanner($actor);
        $data = $request->validate([
            'name' => 'required|string|max:150',
            'user_id' => 'required|integer|min:1',
            'work_date' => 'required|date_format:Y-m-d|after_or_equal:'.now(Beat::ZONE)->toDateString(),
            'client_ids' => 'required|array|list|min:1|max:50',
            'client_ids.*' => 'required|integer|min:1|distinct',
            'optimize' => 'sometimes|boolean',
            'repeat' => 'required_with:occurrences|in:daily,weekly',
            'occurrences' => 'required_with:repeat|integer|between:2,31',
        ]);
        $first = Carbon::parse($data['work_date'], Beat::ZONE);
        $dates = [];
        for ($i = 0; $i < ($data['occurrences'] ?? 1); $i++) {
            $dates[] = $first->copy()->addDays($i * (($data['repeat'] ?? '') === 'weekly' ? 7 : 1))->toDateString();
        }

        return DB::transaction(function () use ($actor, $data, $dates) {
            $employee = $actor->visibleUsers()->where('role', 'employee')->where('is_active', true)
                ->lockForUpdate()->findOrFail($data['user_id']);
            $clients = Client::visibleTo($actor)->where('owner_id', $employee->id)
                ->whereIn('id', $data['client_ids'])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($clients->count() !== count($data['client_ids']) || $clients->contains(fn ($c) => ! isset($c->latitude, $c->longitude))) {
                throw ValidationException::withMessages(['client_ids' => 'Choose mapped customers owned by this employee.']);
            }
            abort_if(Beat::where('user_id', $employee->id)->whereNull('cancelled_at')->whereIn('work_date', $dates)->lockForUpdate()->exists(), 409, 'A route already exists for one of these dates.');

            $remaining = collect($data['client_ids'])->map(fn ($id) => $clients[(int) $id]);
            $stops = [];
            $distance = 0;
            $previous = null;
            while ($remaining->isNotEmpty()) {
                if ($previous && ($data['optimize'] ?? false)) {
                    $remaining = $remaining->sortBy(fn ($client) => $previous->distanceTo($client));
                }
                $client = $remaining->shift();
                $distance += $previous?->distanceTo($client) ?? 0;
                $previous = new LocationPing($client->only('latitude', 'longitude'));
                $stops[] = ['position' => count($stops) + 1, 'client_id' => $client->id] + $client->only('latitude', 'longitude');
            }

            $beats = [];
            foreach ($dates as $date) {
                $beat = Beat::create(['user_id' => $employee->id, 'created_by' => $actor->id,
                    'name' => $data['name'], 'work_date' => $date, 'planned_m' => round($distance)]);
                $beat->stops()->createMany($stops);
                $beats[] = $beat;
            }

            return response()->json(['data' => $beats], 201);
        });
    }

    public function cancel(Request $request, int $id)
    {
        $this->authorizePlanner($request->user());

        return DB::transaction(function () use ($request, $id) {
            $beat = Beat::visibleTo($request->user())->lockForUpdate()->findOrFail($id);
            abort_if($beat->cancelled_at || $beat->stops()->whereNotNull('visit_id')->exists(), 409, 'Only unstarted routes can be cancelled.');
            $beat->cancelled_at = now();
            $beat->save();

            return $beat;
        });
    }
}
