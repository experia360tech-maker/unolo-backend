<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Beat extends Model
{
    public const ZONE = 'Asia/Kolkata';

    protected $fillable = ['user_id', 'created_by', 'work_date', 'name', 'planned_m'];

    public function scopeVisibleTo($query, User $actor)
    {
        return $query->whereIn('user_id', $actor->visibleUsers()->select('id'));
    }

    public function stops()
    {
        return $this->hasMany(BeatStop::class)->orderBy('position');
    }
}
