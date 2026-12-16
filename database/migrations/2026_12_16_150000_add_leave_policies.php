<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_policies', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('leave_type', 60);
            $t->unique(['company_id', 'leave_type']);
            $t->unsignedSmallInteger('annual_days');
            $t->boolean('two_step')->default(false);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::table('leave_requests', function (Blueprint $t) {
            $t->string('stage')->nullable();
            $t->json('actions')->nullable();
            $t->index(['user_id', 'status', 'start_date', 'end_date'], 'leave_period');
        });
    }

    public function down(): void
    {
        Schema::table('leave_requests', function (Blueprint $t) {
            $t->dropIndex('leave_period');
            $t->dropColumn(['stage', 'actions']);
        });
        Schema::dropIfExists('leave_policies');
    }
};
