<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClientPlan extends Model
{
    protected $fillable = ['client_id', 'created_by', 'type', 'scheduled_at', 'notes', 'status'];

    protected $casts = ['scheduled_at' => 'datetime'];
}
