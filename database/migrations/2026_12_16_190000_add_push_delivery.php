<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_devices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('personal_access_token_id')->unique()->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->char('fingerprint', 64)->unique();
            $t->text('device_token');
            $t->timestamps();
        });
        Schema::create('push_deliveries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('push_device_id')->constrained()->cascadeOnDelete();
            $t->foreignId('subject_id')->constrained('users')->cascadeOnDelete();
            $t->string('event', 50);
            $t->unsignedBigInteger('record_id');
            $t->unsignedBigInteger('geofence_id')->nullable();
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->dateTime('available_at')->index();
            $t->dateTime('created_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_deliveries');
        Schema::dropIfExists('push_devices');
    }
};
