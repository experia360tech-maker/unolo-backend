<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('beats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->foreignId('created_by')->constrained('users');
            $table->date('work_date');
            $table->string('name');
            $table->unsignedBigInteger('planned_m');
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'work_date']);
        });

        Schema::create('beat_stops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('beat_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained();
            $table->unsignedSmallInteger('position');
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->foreignId('visit_id')->nullable()->unique()->constrained();
            $table->unique(['beat_id', 'client_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('beat_stops');
        Schema::dropIfExists('beats');
    }
};
