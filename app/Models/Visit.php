<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Visit extends Model
{
    protected $fillable = ['user_id', 'client_id', 'check_in_at', 'check_out_at', 'latitude', 'longitude', 'notes', 'outcome', 'plan_id'];

    protected $casts = ['check_in_at' => 'datetime', 'check_out_at' => 'datetime', 'distance_m' => 'float', 'user_id' => 'integer'];

    protected $hidden = ['photo_path'];

    protected $appends = ['has_photo', 'geo_verified'];

    public function getHasPhotoAttribute(): bool
    {
        return (bool) $this->photo_path;
    }

    public function getGeoVerifiedAttribute(): bool
    {
        return $this->verified_radius_m !== null;
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function scopeVisibleTo($query, User $actor)
    {
        return $query->whereIn('client_id', Client::visibleTo($actor)->select('id'))->whereIn('user_id', User::where('company_id', $actor->company_id)->select('id'));
    }
}
