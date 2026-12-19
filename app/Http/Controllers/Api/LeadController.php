<?php

namespace App\Http\Controllers\Api;

use App\Models\Client;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class LeadController
{
    public function index(Request $request)
    {
        $data = $request->validate([
            'stage' => ['sometimes', Rule::in(Lead::STAGES)],
            'owner_id' => 'sometimes|integer|min:1',
            'due_by' => 'sometimes|date_format:Y-m-d',
        ]);
        $query = Lead::visibleTo($request->user());
        if (isset($data['due_by'])) {
            $query->where('next_follow_up', '<=', $data['due_by']);
            unset($data['due_by']);
        }

        return $query->where($data)->orderByDesc('id')->paginate(25)->withQueryString();
    }

    public function pipeline(Request $request)
    {
        $counts = Lead::visibleTo($request->user())->selectRaw('stage, count(*) as total')
            ->groupBy('stage')->pluck('total', 'stage')->all();

        return array_replace(array_fill_keys(Lead::STAGES, 0), $counts);
    }

    public function show(Request $request, int $id)
    {
        $lead = Lead::visibleTo($request->user())->findOrFail($id);

        return ['lead' => $lead, 'follow_ups' => DB::table('lead_follow_ups')
            ->where('lead_id', $id)->orderByDesc('id')->paginate(25)];
    }

    private function contactRules(): array
    {
        return [
            'name' => 'sometimes|required|string|max:180',
            'company' => 'nullable|string|max:180',
            'phone' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:255',
            'source' => 'nullable|string|max:100',
            'owner_id' => 'sometimes|integer|min:1',
        ];
    }

    private function owner(User $actor, int $id): int
    {
        return $actor->visibleUsers()->where('is_active', true)->findOrFail($id)->id;
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:180',
            'next_follow_up' => 'nullable|date_format:Y-m-d',
            'stage' => 'prohibited',
        ] + $this->contactRules());
        $actor = $request->user();
        $lead = new Lead($data);
        $lead->owner_id = $this->owner($actor, $data['owner_id'] ?? $actor->id);
        $lead->company_id = $actor->company_id;
        $lead->created_by = $actor->id;
        $lead->save();

        return response()->json($lead->refresh(), 201);
    }

    private function openLead(User $actor, int $id): Lead
    {
        $lead = Lead::visibleTo($actor)->lockForUpdate()->findOrFail($id);
        abort_if(in_array($lead->stage, ['converted', 'lost'], true), 409, 'Lead is closed.');

        return $lead;
    }

    public function update(Request $request, int $id)
    {
        $data = $request->validate($this->contactRules() + [
            'stage' => 'sometimes|in:contacted,qualified,lost',
            'lost_reason' => 'required_if:stage,lost|prohibited_unless:stage,lost|string|max:500',
        ]);
        if (! $data) {
            throw ValidationException::withMessages(['lead' => 'Provide a change.']);
        }

        return DB::transaction(function () use ($request, $id, $data) {
            $actor = $request->user();
            $lead = $this->openLead($actor, $id);
            if (isset($data['owner_id'])) {
                abort_unless(in_array($actor->role, ['manager', 'admin'], true), 403);
                $lead->owner_id = $this->owner($actor, $data['owner_id']);
            }
            if (isset($data['stage'])) {
                $next = ['new' => 'contacted', 'contacted' => 'qualified'];
                if ($data['stage'] === 'lost') {
                    $lead->lost_reason = $data['lost_reason'];
                    $lead->next_follow_up = null;
                } else {
                    abort_if(($next[$lead->stage] ?? null) !== $data['stage'], 409, 'Invalid stage transition.');
                }
                $lead->stage = $data['stage'];
            }
            $lead->fill($data)->save();

            return $lead;
        });
    }

    public function followUp(Request $request, int $id)
    {
        $data = $request->validate([
            'note' => 'required|string|max:3000',
            'next_follow_up' => 'present|nullable|date_format:Y-m-d',
        ]);

        return DB::transaction(function () use ($request, $id, $data) {
            $lead = $this->openLead($request->user(), $id);
            $lead->next_follow_up = $data['next_follow_up'];
            $lead->save();
            $entry = $data + ['lead_id' => $id, 'created_by' => $request->user()->id, 'created_at' => now()];
            $entry['id'] = DB::table('lead_follow_ups')->insertGetId($entry);

            return response()->json($entry, 201);
        });
    }

    public function convert(Request $request, int $id)
    {
        return DB::transaction(function () use ($request, $id) {
            $actor = $request->user();
            $lead = $this->openLead($actor, $id);
            abort_unless($lead->stage === 'qualified', 409, 'Qualify the lead first.');
            $client = Client::create($lead->only(['name', 'company', 'phone', 'email']) + [
                'owner_id' => $this->owner($actor, $lead->owner_id),
                'created_by' => $actor->id,
            ]);
            $client->activity($actor, 'client_created', $client->id);
            $lead->stage = 'converted';
            $lead->client_id = $client->id;
            $lead->converted_at = now();
            $lead->next_follow_up = null;
            $lead->save();

            return response()->json($lead, 201);
        });
    }
}
