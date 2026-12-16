<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExpensePolicy extends Model
{
    protected $fillable = ['category', 'claim_limit', 'daily_limit', 'vehicle_rates', 'require_receipt', 'two_step', 'active'];

    protected $casts = ['claim_limit' => 'decimal:2', 'daily_limit' => 'decimal:2', 'vehicle_rates' => 'array', 'require_receipt' => 'boolean', 'two_step' => 'boolean', 'active' => 'boolean'];
}
