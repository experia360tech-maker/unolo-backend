<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Expense extends Model
{
    protected $fillable = ['user_id', 'category', 'amount', 'expense_date', 'description', 'receipt_path', 'status', 'reviewed_by', 'review_note', 'vehicle', 'distance_km', 'rate_per_km', 'distance_source', 'stage'];

    protected $casts = ['expense_date' => 'date:Y-m-d', 'amount' => 'decimal:2', 'rate_per_km' => 'decimal:2', 'distance_km' => 'decimal:3', 'actions' => 'array'];

    protected $hidden = ['receipt_path'];

    protected $appends = ['has_receipt'];

    public function getHasReceiptAttribute(): bool
    {
        return (bool) $this->receipt_path;
    }

    public function scopeVisibleTo($query, User $actor)
    {
        return $query->whereIn('user_id', $actor->visibleUsers()->select('id'));
    }

    public function recordAction(User $actor, string $action, ?string $note = null): void
    {
        $this->actions = [...($this->actions ?? []), ['actor_id' => $actor->id, 'action' => $action, 'note' => $note, 'at' => now()->toISOString()]];
    }
}
