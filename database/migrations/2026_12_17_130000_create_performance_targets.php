<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('performance_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('period', 10);
            $table->date('starts_on');
            $table->unsignedBigInteger('sales_paise')->nullable();
            $table->unsignedBigInteger('collections_paise')->nullable();
            $table->unsignedInteger('visits')->nullable();
            $table->foreignId('updated_by')->constrained('users');
            $table->timestamps();
            $table->unique(['user_id', 'period', 'starts_on']);
            $table->unique(['team_id', 'period', 'starts_on']);
        });
        Schema::table('order_payments', fn (Blueprint $t) => $t->index(['collected_by', 'created_at']));
        Schema::table('visits', fn (Blueprint $t) => $t->index(['user_id', 'check_in_at'], 'target_visits_by_user'));
    }

    public function down(): void
    {
        Schema::table('visits', fn (Blueprint $t) => $t->dropIndex('target_visits_by_user'));
        Schema::table('order_payments', fn (Blueprint $t) => $t->dropIndex(['collected_by', 'created_at']));
        Schema::dropIfExists('performance_targets');
    }
};
