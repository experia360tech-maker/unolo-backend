<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Payslip extends Model
{
    protected $casts = ['published_at' => 'datetime'];

    public function scopeVisibleTo(Builder $query, User $actor): Builder
    {
        $query->where('company_id', $actor->company_id);
        if ($actor->role !== 'admin') {
            $query->where('user_id', $actor->id)->whereNotNull('published_at');
        }

        return $query;
    }
}
