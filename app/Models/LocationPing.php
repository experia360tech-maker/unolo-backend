<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LocationPing extends Model
{
    protected $fillable = ['user_id', 'latitude', 'longitude', 'accuracy_m', 'recorded_at', 'attendance_id', 'step_m', 'events'];

    protected $casts = ['recorded_at' => 'datetime', 'events' => 'array', 'step_m' => 'float'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function distanceTo(object $point): float
    {
        $lat = deg2rad($point->latitude - $this->latitude);
        $lng = deg2rad($point->longitude - $this->longitude);
        $a = sin($lat / 2) ** 2 + cos(deg2rad($this->latitude)) * cos(deg2rad($point->latitude)) * sin($lng / 2) ** 2;

        return 12742000 * asin(sqrt(min(1, $a)));
    }
}
