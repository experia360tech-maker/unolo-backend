<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class TravelRequest extends Model
{
    protected $fillable = ['origin', 'destination', 'purpose', 'start_date', 'end_date', 'requested_advance_paise'];

    protected $casts = ['reviewed_at' => 'datetime', 'advanced_at' => 'datetime', 'settled_at' => 'datetime'];

    public function scopeVisibleTo(Builder $query, User $actor): Builder
    {
        return $query->where('company_id', $actor->company_id)
            ->whereIn('user_id', $actor->visibleUsers()->select('id'));
    }
}
