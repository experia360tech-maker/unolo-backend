<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('geofences', function (Blueprint $table) {
            $table->string('site_type')->default('other');
            $table->string('site_group')->nullable();
        });
        Schema::create('site_stays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attendance_id')->constrained()->cascadeOnDelete();
            // Retain the original identity and labels after a site is removed.
            $table->unsignedBigInteger('geofence_id');
            $table->string('name');
            $table->string('site_type');
            $table->string('site_group')->nullable();
            $table->dateTime('entered_at');
            $table->dateTime('last_inside_at');
            $table->dateTime('exited_at')->nullable();
            $table->string('end_reason')->nullable();
            $table->index(['attendance_id', 'end_reason']);
            $table->index(['geofence_id', 'end_reason']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_stays');
        Schema::table('geofences', fn (Blueprint $table) => $table->dropColumn(['site_type', 'site_group']));
    }
};
