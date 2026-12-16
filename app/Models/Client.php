<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Client extends Model
{
    protected $fillable = ['name', 'company', 'phone', 'email', 'address', 'latitude', 'longitude', 'notes', 'created_by', 'owner_id', 'custom_fields', 'visit_radius_m'];

    protected $casts = ['custom_fields' => 'array', 'owner_id' => 'integer', 'visit_radius_m' => 'integer'];

    public function scopeVisibleTo($query, User $actor)
    {
        return $query->whereIn('owner_id', $actor->visibleUsers()->select('id'))->whereIn('created_by', User::where('company_id', $actor->company_id)->select('id'));
    }

    public function activity(User $actor, string $event, int $record): void
    {
        DB::table('client_activities')->insert(['client_id' => $this->id, 'actor_id' => $actor->id, 'event' => $event, 'record_id' => $record, 'created_at' => now()]);
    }
}
