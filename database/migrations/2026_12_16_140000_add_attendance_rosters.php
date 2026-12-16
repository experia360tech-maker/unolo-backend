<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_shifts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->date('work_date');
            $t->unique(['user_id', 'work_date']);
            $t->dateTime('starts_at');
            $t->dateTime('ends_at');
            $t->unsignedSmallInteger('grace_minutes');
            $t->unsignedSmallInteger('full_minutes');
            $t->unsignedSmallInteger('half_minutes');
            $t->boolean('require_photo');
            $t->json('fence')->nullable();
            $t->timestamps();
        });
        Schema::table('attendances', function (Blueprint $t) {
            $t->foreignId('attendance_shift_id')->nullable()->constrained()->restrictOnDelete();
            $t->string('check_in_photo')->nullable();
            $t->string('check_out_photo')->nullable();
        });
        Schema::create('attendance_corrections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('attendance_id')->constrained()->cascadeOnDelete();
            $t->dateTime('original_in');
            $t->dateTime('original_out')->nullable();
            $t->dateTime('requested_in');
            $t->dateTime('requested_out');
            $t->text('reason');
            $t->string('status')->default('pending');
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->text('review_note')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_corrections');
        Schema::table('attendances', function (Blueprint $t) {
            $t->dropConstrainedForeignId('attendance_shift_id');
            $t->dropColumn(['check_in_photo', 'check_out_photo']);
        });
        Schema::dropIfExists('attendance_shifts');
    }
};
