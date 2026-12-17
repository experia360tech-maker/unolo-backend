<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class Employee extends Model {
 protected $fillable=['user_id','employee_code','phone','department','designation','joining_date','team_id','manager_id','status'];
 protected $casts=['joining_date'=>'date'];
 public function user(): BelongsTo { return $this->belongsTo(User::class); }
}