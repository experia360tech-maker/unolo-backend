<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('travel_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->string('origin', 160);
            $table->string('destination', 160);
            $table->text('purpose');
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status', 20)->default('pending');
            $table->unsignedBigInteger('requested_advance_paise')->default(0);
            $table->foreignId('reviewed_by')->nullable()->constrained('users');
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->unsignedBigInteger('advance_paise')->default(0);
            $table->foreignId('advanced_by')->nullable()->constrained('users');
            $table->timestamp('advanced_at')->nullable();
            $table->unsignedBigInteger('total_paise')->nullable();
            $table->bigInteger('balance_paise')->nullable();
            $table->foreignId('settled_by')->nullable()->constrained('users');
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'user_id', 'status']);
        });

        Schema::create('travel_expenses', function (Blueprint $table) {
            $table->foreignId('travel_request_id')->constrained();
            $table->foreignId('expense_id')->primary()->constrained();
            $table->unsignedBigInteger('amount_paise');
            $table->index('travel_request_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('travel_expenses');
        Schema::dropIfExists('travel_requests');
    }
};
