<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class LeaveRequest extends Model
{
    protected $fillable = ['user_id', 'leave_type', 'start_date', 'end_date', 'reason', 'status', 'reviewed_by', 'review_note', 'stage', 'actions'];

    protected $casts = ['start_date' => 'date:Y-m-d', 'end_date' => 'date:Y-m-d', 'actions' => 'array'];

    protected $appends = ['days'];

    public function getDaysAttribute(): int
    {
        return 1 + (int) $this->start_date->diffInDays($this->end_date);
    }

    public function scopeOverlapping($query, string $start, string $end)
    {
        return $query->whereDate('start_date', '<=', $end)->whereDate('end_date', '>=', $start);
    }

    public function scopeReserved($query)
    {
        return $query->whereIn('status', ['approved', 'pending']);
    }

    public function daysInYear(int $year): int
    {
        $start = max($this->start_date, Carbon::createMidnightDate($year, 1, 1));
        $end = min($this->end_date, Carbon::createMidnightDate($year, 12, 31));

        return $end->lt($start) ? 0 : 1 + (int) $start->diffInDays($end);
    }

    public function recordAction(User $actor, string $action, ?string $note = null): void
    {
        $this->actions = [...($this->actions ?? []), ['actor_id' => $actor->id, 'action' => $action, 'note' => $note, 'at' => now()->toISOString()]];
    }
}
