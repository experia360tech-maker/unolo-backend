<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Task extends Model {
 protected $fillable=['title','description','assigned_to','created_by','due_at','priority','status','completed_at'];
 protected $casts=['due_at'=>'datetime','completed_at'=>'datetime'];
 public function assignee(){ return $this->belongsTo(User::class,'assigned_to'); }
}