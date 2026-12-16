<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class LeaveRequest extends Model {
 protected $table='leave_requests';
 protected $fillable=['user_id','leave_type','start_date','end_date','reason','status','reviewed_by','review_note'];
 protected $casts=['start_date'=>'date','end_date'=>'date'];
}