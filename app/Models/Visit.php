<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Visit extends Model {
 protected $fillable=['user_id','client_id','check_in_at','check_out_at','latitude','longitude','notes','outcome'];
 protected $casts=['check_in_at'=>'datetime','check_out_at'=>'datetime'];
 public function client(){ return $this->belongsTo(Client::class); }
}