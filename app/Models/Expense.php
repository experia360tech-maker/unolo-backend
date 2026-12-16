<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Expense extends Model {
 protected $fillable=['user_id','category','amount','expense_date','description','receipt_path','status','reviewed_by','review_note'];
 protected $casts=['expense_date'=>'date','amount'=>'decimal:2'];
}