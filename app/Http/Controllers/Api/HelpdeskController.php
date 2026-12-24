<?php

namespace App\Http\Controllers\Api;

use App\Models\CustomRole;
use App\Models\Ticket;
use App\Services\TicketInbox;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class HelpdeskController
{
    private const PRIORITY = 'sometimes|in:low,normal,high,urgent';

    public function __construct(private TicketInbox $inbox) {}

    public function unreadCount(Request $request)
    {
        return $this->inbox->totals($request->user());
    }

    public function markRead(Request $request, int $id)
    {
        $data = $request->validate(['last_read_event_id' => 'required|integer|min:1']);

        return $this->inbox->markRead($request->user(), $id, (int) $data['last_read_event_id']);
    }

    public function index(Request $request)
    {
        $filters = $request->validate([
            'status' => 'sometimes|in:open,in_progress,resolved,closed',
            'priority' => self::PRIORITY,
            'requester_id' => 'sometimes|integer|min:1',
            'assignee_id' => 'sometimes|integer|min:1',
            'unassigned' => 'sometimes|boolean',
        ]);
        unset($filters['unassigned']);

        $tickets = Ticket::visibleTo($request->user())->where($filters)
            ->when($request->boolean('unassigned'), fn ($q) => $q->whereNull('assignee_id'))
            ->orderByDesc('updated_at')->orderByDesc('id')->paginate(25)->withQueryString();
        $this->inbox->decorate($tickets->getCollection(), $request->user());

        return $tickets;
    }

    public function show(Request $request, int $id)
    {
        $ticket = Ticket::visibleTo($request->user())->findOrFail($id);

        $this->inbox->decorate(collect([$ticket]), $request->user());

        return [
            'ticket' => $ticket,
            'unread_count' => $ticket->unread_count,
            'last_read_event_id' => $ticket->last_read_event_id,
            'history' => $this->inbox->history($ticket),
        ];
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'subject' => 'required|string|max:180',
            'description' => 'required|string|max:5000',
            'priority' => 'prohibited',
            'assignee_id' => 'prohibited',
            'requester_id' => 'prohibited',
            'status' => 'prohibited',
        ]);

        return DB::transaction(function () use ($request, $data) {
            $actor = $request->user();
            $ticket = new Ticket($data);
            $ticket->company_id = $actor->company_id;
            $ticket->requester_id = $actor->id;
            $ticket->save();
            $ticket->refresh()->record($actor, 'opened');

            return response()->json($ticket, 201);
        });
    }

    private function change(Request $request, int $id, callable $apply)
    {
        return DB::transaction(function () use ($request, $id, $apply) {
            $actor = $request->user();
            $ticket = Ticket::visibleTo($actor)->lockForUpdate()->findOrFail($id);
            abort_if($ticket->status === 'closed', 409, 'Ticket is closed.');
            [$event, $note] = $apply($ticket, $actor);
            $ticket->updated_at = now();
            $ticket->save();
            $ticket->record($actor, $event, $note);

            return $ticket;
        });
    }

    public function assign(Request $request, int $id)
    {
        $data = $request->validate([
            'assignee_id' => 'sometimes|nullable|integer|min:1',
            'priority' => self::PRIORITY,
        ]);
        if (! $data) {
            throw ValidationException::withMessages(['ticket' => 'Provide assignee_id or priority.']);
        }

        return $this->change($request, $id, function ($ticket, $actor) use ($data) {
            abort_if($ticket->status === 'resolved', 409, 'Reopen the ticket before editing.');
            if (array_key_exists('assignee_id', $data)) {
                $assignee = $data['assignee_id'] === null ? null : $actor->visibleUsers()
                    ->where('is_active', true)->findOrFail($data['assignee_id']);
                if ($assignee && CustomRole::forUser($assignee)?->allows('helpdesk', true) === false) {
                    throw ValidationException::withMessages(['assignee_id' => 'Assignee needs helpdesk write access.']);
                }
                $ticket->assignee_id = $assignee?->id;
                if ($ticket->isDirty('assignee_id')) {
                    $ticket->status = 'open';
                }
            }
            $ticket->priority = $data['priority'] ?? $ticket->priority;

            return ['updated', null];
        });
    }

    public function comment(Request $request, int $id)
    {
        $data = $request->validate(['note' => 'required|string|max:5000']);

        return $this->change($request, $id, fn () => ['commented', $data['note']]);
    }

    public function transition(Request $request, int $id)
    {
        $data = $request->validate([
            'action' => 'required|in:start,resolve,reopen,close',
            'note' => 'required_if:action,resolve,reopen|nullable|string|max:5000',
        ]);

        return $this->change($request, $id, function ($ticket, $actor) use ($data) {
            $action = $data['action'];
            $work = in_array($action, ['start', 'resolve'], true);
            $participant = $work ? $ticket->assignee_id : $ticket->requester_id;
            abort_unless($actor->role === 'admin' || $participant == $actor->id, 403);
            $allowed = match ($action) {
                'start' => ['open'],
                'resolve' => ['open', 'in_progress'],
                'reopen', 'close' => ['resolved'],
            };
            abort_unless(in_array($ticket->status, $allowed, true), 409, 'Invalid ticket transition.');
            $ticket->status = match ($action) {
                'start' => 'in_progress',
                'resolve' => 'resolved',
                'reopen' => 'open',
                'close' => 'closed',
            };
            if ($action === 'resolve') {
                $ticket->resolved_at = now();
            } elseif ($action === 'reopen') {
                $ticket->resolved_at = null;
            } elseif ($action === 'close') {
                $ticket->closed_at = now();
            }

            return [$action, $data['note'] ?? null];
        });
    }
}
