<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_policies', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('category', 80);
            $t->unique(['company_id', 'category']);
            $t->decimal('claim_limit', 12, 2)->nullable();
            $t->decimal('daily_limit', 12, 2)->nullable();
            $t->json('vehicle_rates')->nullable();
            $t->boolean('require_receipt')->default(false);
            $t->boolean('two_step')->default(false);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::table('expenses', function (Blueprint $t) {
            $t->string('vehicle', 40)->nullable();
            $t->decimal('rate_per_km', 8, 2)->nullable();
            $t->decimal('distance_km', 9, 3)->nullable();
            $t->string('distance_source')->nullable();
            $t->string('stage')->nullable();
            $t->json('actions')->nullable();
            $t->index(['user_id', 'expense_date', 'status'], 'expense_day');
        });
    }

    public function down(): void
    {
        Schema::table('expenses', function (Blueprint $t) {
            $t->dropIndex('expense_day');
            $t->dropColumn(['vehicle', 'rate_per_km', 'distance_km', 'distance_source', 'stage', 'actions']);
        });
        Schema::dropIfExists('expense_policies');
    }
};
