<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Ticket extends Model
{
    protected $fillable = ['subject', 'description'];

    protected $casts = ['resolved_at' => 'datetime', 'closed_at' => 'datetime'];

    public function scopeVisibleTo(Builder $query, User $actor): Builder
    {
        $query->where('company_id', $actor->company_id);
        if ($actor->role !== 'admin') {
            $query->where(fn ($q) => $q->where('requester_id', $actor->id)->orWhere('assignee_id', $actor->id));
        }

        return $query;
    }

    public function record(User $actor, string $event, ?string $note = null): void
    {
        DB::table('ticket_events')->insert([
            'ticket_id' => $this->id,
            'actor_id' => $actor->id,
            'event' => $event,
            'note' => $note,
            'assignee_id' => $this->assignee_id,
            'priority' => $this->priority,
            'status' => $this->status,
            'created_at' => now(),
        ]);
    }
}
