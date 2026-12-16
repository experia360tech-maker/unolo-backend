<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $t) {
            $t->foreignId('owner_id')->nullable()->constrained('users')->restrictOnDelete();
            $t->json('custom_fields')->nullable();
            $t->unsignedInteger('visit_radius_m')->nullable();
        });
        DB::table('clients')->update(['owner_id' => DB::raw('created_by')]);
        Schema::create('client_plans', function (Blueprint $t) {
            $t->id();
            $t->foreignId('client_id')->constrained()->cascadeOnDelete();
            $t->foreignId('created_by')->constrained('users');
            $t->string('type');
            $t->dateTime('scheduled_at')->index();
            $t->text('notes')->nullable();
            $t->string('status')->default('scheduled');
            $t->timestamps();
        });
        Schema::table('visits', function (Blueprint $t) {
            $t->foreignId('plan_id')->nullable()->constrained('client_plans')->nullOnDelete();
            $t->string('photo_path')->nullable();
            $t->decimal('distance_m', 12, 2)->nullable();
            $t->unsignedInteger('verified_radius_m')->nullable();
        });
        Schema::create('client_activities', function (Blueprint $t) {
            $t->id();
            $t->foreignId('client_id')->constrained()->cascadeOnDelete();
            $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('event');
            $t->unsignedBigInteger('record_id');
            $t->dateTime('created_at');
            $t->index(['client_id', 'created_at', 'id']);
        });
        $columns = ['client_id', 'actor_id', 'event', 'record_id', 'created_at'];
        DB::table('client_activities')->insertUsing($columns, DB::table('clients')->selectRaw("id,created_by,'client_created',id,COALESCE(created_at, CURRENT_TIMESTAMP)"));
        foreach (['check_in_at' => 'visit_checked_in', 'check_out_at' => 'visit_checked_out'] as $time => $event) {
            $rows = DB::table('visits as v')->join('clients as c', 'c.id', '=', 'v.client_id')
                ->join('users as owner', 'owner.id', '=', 'c.owner_id')->join('users as visitor', 'visitor.id', '=', 'v.user_id')
                ->whereColumn('owner.company_id', 'visitor.company_id')->whereNotNull("v.$time")
                ->selectRaw("v.client_id,v.user_id,'$event',v.id,v.$time");
            DB::table('client_activities')->insertUsing($columns, $rows);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('client_activities');
        Schema::table('visits', function (Blueprint $t) {
            $t->dropConstrainedForeignId('plan_id');
            $t->dropColumn(['photo_path', 'distance_m', 'verified_radius_m']);
        });
        Schema::dropIfExists('client_plans');
        Schema::table('clients', function (Blueprint $t) {
            $t->dropConstrainedForeignId('owner_id');
            $t->dropColumn(['custom_fields', 'visit_radius_m']);
        });
    }
};
