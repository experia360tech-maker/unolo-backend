<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeavePolicy extends Model
{
    protected $fillable = ['leave_type', 'annual_days', 'two_step', 'active'];

    protected $casts = ['annual_days' => 'integer', 'two_step' => 'boolean', 'active' => 'boolean'];
}
