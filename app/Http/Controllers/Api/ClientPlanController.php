<?php

namespace App\Http\Controllers\Api;

use App\Models\Client;
use App\Models\ClientPlan;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ClientPlanController
{
    public function index(Request $r)
    {
        $d = $r->validate(['client_id' => 'sometimes|integer|min:1', 'type' => 'sometimes|in:meeting,visit,follow_up', 'status' => 'sometimes|in:scheduled,completed,cancelled', 'from' => 'required_with:to|date_format:Y-m-d', 'to' => 'required_with:from|date_format:Y-m-d|after_or_equal:from']);
        $plans = ClientPlan::whereIn('client_id', Client::visibleTo($r->user())->select('id'));
        if (isset($d['from'])) {
            $plans->where('scheduled_at', '>=', Carbon::parse($d['from']))->where('scheduled_at', '<', Carbon::parse($d['to'])->addDay());
        }
        unset($d['from'],$d['to']);

        return $plans->where($d)->orderBy('scheduled_at')->orderBy('id')->paginate(30)->withQueryString();
    }

    public function store(Request $r, int $id)
    {
        $data = $r->validate(['type' => 'required|in:meeting,visit,follow_up', 'scheduled_at' => 'required|date|after:now', 'notes' => 'nullable|string|max:3000']);

        return DB::transaction(function () use ($r, $id, $data) {
            $client = Client::visibleTo($r->user())->lockForUpdate()->findOrFail($id);
            $data['scheduled_at'] = Carbon::parse($data['scheduled_at'])->utc();
            $plan = ClientPlan::create($data + ['client_id' => $id, 'created_by' => $r->user()->id, 'status' => 'scheduled']);
            $client->activity($r->user(), 'plan_created', $plan->id);

            return response()->json($plan, 201);
        });
    }

    public function update(Request $r, int $id)
    {
        $data = $r->validate(['scheduled_at' => 'required_without:status|date|after:now', 'status' => 'required_without:scheduled_at|in:completed,cancelled', 'notes' => 'nullable|string|max:3000']);

        return DB::transaction(function () use ($r, $id, $data) {
            $clientId = ClientPlan::findOrFail($id)->client_id;
            $client = Client::visibleTo($r->user())->lockForUpdate()->findOrFail($clientId);
            $plan = ClientPlan::lockForUpdate()->findOrFail($id);
            abort_unless($plan->status === 'scheduled', 409, 'Plan is closed.');
            abort_if($plan->type === 'visit' && ($data['status'] ?? null) === 'completed', 409, 'Check in for the planned visit.');
            if (isset($data['scheduled_at'])) {
                $data['scheduled_at'] = Carbon::parse($data['scheduled_at'])->utc();
            }
            $plan->update($data);
            $client->activity($r->user(), 'plan_'.($data['status'] ?? 'rescheduled'), $id);

            return $plan;
        });
    }
}
