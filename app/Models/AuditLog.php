<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    public $timestamps = false;

    protected $casts = ['created_at' => 'datetime', 'result_ids' => 'array'];
}
