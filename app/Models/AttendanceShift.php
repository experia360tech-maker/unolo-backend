<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AttendanceShift extends Model
{
    public const ZONE = 'Asia/Kolkata';

    protected $guarded = ['id'];

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'require_photo' => 'boolean', 'fence' => 'array'];
}
