<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BeatStop extends Model
{
    public $timestamps = false;

    protected $fillable = ['position', 'client_id', 'latitude', 'longitude'];

    public function visit()
    {
        return $this->belongsTo(Visit::class);
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }
}
