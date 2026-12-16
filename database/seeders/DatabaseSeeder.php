<?php
namespace Database\Seeders;
use App\Models\User; use Illuminate\Database\Seeder;
class DatabaseSeeder extends Seeder {
 public function run():void {
  User::updateOrCreate(['email'=>'admin@example.com'],['name'=>'System Admin','password'=>'password','role'=>'admin','is_active'=>true]);
  User::updateOrCreate(['email'=>'employee@example.com'],['name'=>'Demo Employee','password'=>'password','role'=>'employee','is_active'=>true]);
 }
}