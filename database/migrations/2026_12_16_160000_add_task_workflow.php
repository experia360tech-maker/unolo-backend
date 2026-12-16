<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $t) {
            $t->dateTime('scheduled_at')->nullable();
            $t->json('fields')->nullable();
            $t->json('answers')->nullable();
            $t->json('fence')->nullable();
            $t->json('completion_location')->nullable();
            $t->boolean('require_proof')->default(false);
            $t->string('proof_path')->nullable();
            $t->boolean('require_otp')->default(false);
            $t->string('otp_hash')->nullable();
            $t->dateTime('otp_expires_at')->nullable();
            $t->unsignedTinyInteger('otp_attempts')->default(0);
            $t->index(['assigned_to', 'status', 'due_at'], 'tasks_due');
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $t) {
            $t->dropIndex('tasks_due');
            $t->dropColumn(['scheduled_at', 'fields', 'answers', 'fence', 'completion_location', 'require_proof', 'proof_path', 'require_otp', 'otp_hash', 'otp_expires_at', 'otp_attempts']);
        });
    }
};
