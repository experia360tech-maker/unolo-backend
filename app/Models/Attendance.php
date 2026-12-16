<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Attendance extends Model
{
    protected $fillable = ['user_id', 'check_in_at', 'check_out_at', 'check_in_lat', 'check_in_lng', 'check_out_lat', 'check_out_lng', 'check_in_note', 'check_out_note'];

    protected $casts = ['check_in_at' => 'datetime', 'check_out_at' => 'datetime'];

    protected $hidden = ['check_in_photo', 'check_out_photo'];

    protected $appends = ['worked_minutes', 'has_check_in_photo', 'has_check_out_photo'];

    public function getWorkedMinutesAttribute(): int
    {
        return (int) $this->check_in_at->diffInMinutes($this->check_out_at ?? now());
    }

    public function getHasCheckInPhotoAttribute(): bool
    {
        return (bool) $this->check_in_photo;
    }

    public function getHasCheckOutPhotoAttribute(): bool
    {
        return (bool) $this->check_out_photo;
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function shift()
    {
        return $this->belongsTo(AttendanceShift::class, 'attendance_shift_id');
    }
}
