<?php

namespace App\Http\Controllers\Api;

use App\Models\SuperAdmin;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SupportController
{
    private function tickets(Request $request): Builder
    {
        $query = DB::table('support_tickets');
        if ($request->user() instanceof User) {
            $query->where('support_tickets.company_id', $request->user()->company_id);
        }

        return $query;
    }

    public function index(Request $request)
    {
        $filters = $request->validate([
            'status' => 'sometimes|in:open,in_progress,resolved',
            'company_id' => $request->user() instanceof SuperAdmin ? 'sometimes|integer|min:1' : 'prohibited',
            'page' => 'sometimes|integer|min:1|max:1000000',
        ]);
        $query = $this->tickets($request)->join('companies', 'companies.id', '=', 'support_tickets.company_id')
            ->select('support_tickets.*', 'companies.name as company');
        foreach (['company_id', 'status'] as $key) {
            if (isset($filters[$key])) {
                $query->where('support_tickets.'.$key, $filters[$key]);
            }
        }

        return $query->orderByDesc('support_tickets.updated_at')->orderByDesc('support_tickets.id')
            ->paginate(25)->withQueryString();
    }

    public function show(Request $request, int $ticket)
    {
        $request->validate(['page' => 'sometimes|integer|min:1|max:1000000']);

        return ['ticket' => $this->tickets($request)->find($ticket) ?? abort(404),
            'messages' => DB::table('support_messages')->where('ticket_id', $ticket)->orderByDesc('id')->paginate(25)];
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'subject' => 'required|string|max:180',
            'message' => 'required|string|max:5000',
            'company_id' => 'prohibited',
            'status' => 'prohibited',
        ]);

        return DB::transaction(function () use ($request, $data) {
            $id = DB::table('support_tickets')->insertGetId([
                'company_id' => $request->user()->company_id,
                'requester_id' => $request->user()->id,
                'subject' => $data['subject'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->record($request, $id, 'opened', $data['message']);

            return response()->json($this->tickets($request)->find($id) ?? abort(404), 201);
        });
    }

    public function change(Request $request, int $ticket)
    {
        $action = basename($request->route()->uri());

        return DB::transaction(function () use ($request, $ticket, $action) {
            $row = $this->tickets($request)->lockForUpdate()->find($ticket) ?? abort(404);
            $request->attributes->set('support_company', $row->company_id);
            $data = $request->validate(['message' => 'required|string|max:5000']);
            abort_if(($row->status === 'resolved') !== ($action === 'reopen'), 409, 'Invalid ticket state.');
            $status = match ($action) {
                'resolve' => 'resolved',
                'reopen' => 'open',
                'reply' => $request->user() instanceof SuperAdmin ? 'in_progress' : $row->status,
            };
            DB::table('support_tickets')->where('id', $ticket)->update([
                'status' => $status,
                'resolved_at' => $status === 'resolved' ? now() : null,
                'updated_at' => now(),
            ]);
            $this->record($request, $ticket, $action, $data['message']);

            return $this->tickets($request)->find($ticket) ?? abort(404);
        });
    }

    private function record(Request $request, int $id, string $event, string $message): void
    {
        $actor = $request->user();
        DB::table('support_messages')->insert([
            'ticket_id' => $id,
            'user_id' => $actor instanceof User ? $actor->id : null,
            'super_admin_id' => $actor instanceof SuperAdmin ? $actor->id : null,
            'event' => $event,
            'message' => $message,
            'created_at' => now(),
        ]);
    }
}
