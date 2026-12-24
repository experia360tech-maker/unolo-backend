<?php

namespace App\Services;

use App\Models\Ticket;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TicketInbox
{
    private function unread(User $user): Builder
    {
        return DB::table('ticket_events as e')
            ->join('tickets as t', 't.id', '=', 'e.ticket_id')
            ->leftJoin('ticket_reads as r', fn ($join) => $join->on('r.ticket_id', '=', 't.id')->where('r.user_id', $user->id))
            ->whereIn('t.id', Ticket::visibleTo($user)->select('id'))
            ->where('e.actor_id', '<>', $user->id)
            ->whereRaw('e.id > COALESCE(r.last_read_event_id, 0)')
            ->where(function ($events) use ($user) {
                if ($user->role === 'admin') {
                    $events->where('e.event', 'opened')->orWhereNotNull('e.note');
                } else {
                    // An assignee can see earlier history without inheriting its unread replies.
                    $events->whereNotNull('e.note')->where(fn ($q) => $q->where('t.requester_id', $user->id)
                        ->orWhere('e.assignee_id', $user->id));
                }
                $events->orWhere(function ($assignment) use ($user) {
                    // Existing history uses "updated" for both priority and assignment edits.
                    $assignment->where('e.event', 'updated')->where('e.assignee_id', $user->id)
                        ->whereRaw('COALESCE((SELECT prev.assignee_id FROM ticket_events AS prev
                            WHERE prev.ticket_id = e.ticket_id AND prev.id < e.id ORDER BY prev.id DESC LIMIT 1), 0) <> ?', [$user->id]);
                });
            });
    }

    public function totals(User $user): array
    {
        $counts = $this->unread($user)->selectRaw('COUNT(DISTINCT e.ticket_id) AS tickets, COUNT(*) AS messages')->first();

        return ['unread_tickets' => (int) $counts->tickets, 'unread_messages' => (int) $counts->messages];
    }

    private function events(): Builder
    {
        return DB::table('ticket_events as e')->join('users as sender', 'sender.id', '=', 'e.actor_id')
            ->select('e.*', 'e.actor_id as sender_id', 'sender.name as sender_name', 'sender.role as sender_role');
    }

    public function history(Ticket $ticket)
    {
        return $this->events()->where('e.ticket_id', $ticket->id)->orderByDesc('e.id')->paginate(25)
            ->through(function ($event) {
                $event->created_at = Carbon::parse($event->created_at)->utc()->toIso8601ZuluString();

                return $event;
            });
    }

    public function decorate(Collection $tickets, User $user): void
    {
        if ($tickets->isEmpty()) {
            return;
        }
        $ids = $tickets->pluck('id');
        $reads = DB::table('ticket_reads')->where('user_id', $user->id)->whereIn('ticket_id', $ids)
            ->pluck('last_read_event_id', 'ticket_id');
        $counts = $this->unread($user)->whereIn('e.ticket_id', $ids)->groupBy('e.ticket_id')
            ->selectRaw('e.ticket_id, COUNT(*) AS unread_count')->pluck('unread_count', 'ticket_id');
        $latest = $this->events()->whereIn('e.id', DB::table('ticket_events')->whereIn('ticket_id', $ids)
            ->groupBy('ticket_id')->selectRaw('MAX(id)'))->get()->keyBy('ticket_id');

        foreach ($tickets as $ticket) {
            $event = $latest->get($ticket->id);
            $ticket->unread_count = (int) $counts->get($ticket->id, 0);
            $ticket->has_unread = $ticket->unread_count > 0;
            $ticket->last_read_event_id = $reads->get($ticket->id);
            $ticket->last_event_id = $event?->id;
            $ticket->last_sender_id = $event?->sender_id;
            $ticket->last_sender_role = $event?->sender_role;
            $ticket->last_message_at = $event ? Carbon::parse($event->created_at)->utc()->toIso8601ZuluString() : null;
            $ticket->last_message = $event?->note ?? match ($event?->event) {
                'opened' => $ticket->description,
                'updated' => 'Ticket updated',
                'start' => 'Work started',
                'close' => 'Ticket closed',
                default => null,
            };
        }
    }

    public function markRead(User $user, int $id, int $eventId): array
    {
        return DB::transaction(function () use ($user, $id, $eventId) {
            // Serialize with ticket changes and concurrent acknowledgements from other devices.
            Ticket::visibleTo($user)->lockForUpdate()->findOrFail($id);
            if (! DB::table('ticket_events')->where('ticket_id', $id)->where('id', $eventId)->exists()) {
                throw ValidationException::withMessages(['last_read_event_id' => 'Choose an event from this ticket.']);
            }
            $key = ['ticket_id' => $id, 'user_id' => $user->id];
            $previous = DB::table('ticket_reads')->where($key)->value('last_read_event_id');
            if ($eventId > ($previous ?? 0)) {
                DB::table('ticket_reads')->updateOrInsert($key, [
                    'last_read_event_id' => $eventId, 'read_at' => now('UTC'), 'updated_at' => now('UTC'),
                ] + ($previous === null ? ['created_at' => now('UTC')] : []));
            }

            return ['message' => 'Ticket marked as read.', 'unread_count' => $this->unread($user)->where('e.ticket_id', $id)->count()];
        });
    }
}
