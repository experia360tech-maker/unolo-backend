<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Lead extends Model
{
    public const STAGES = ['new', 'contacted', 'qualified', 'converted', 'lost'];

    protected $fillable = ['name', 'company', 'email', 'phone', 'source', 'next_follow_up'];

    public function scopeVisibleTo(Builder $query, User $actor): Builder
    {
        return $query->where('company_id', $actor->company_id)
            ->whereIn('owner_id', $actor->visibleUsers()->select('id'));
    }
}
