<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', fn (Blueprint $t) => $t->unsignedInteger('location_interval_seconds')->default(60));
        Schema::create('geofences', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->string('name');
            $t->decimal('latitude', 10, 7);
            $t->decimal('longitude', 10, 7);
            $t->unsignedInteger('radius_m');
            $t->timestamps();
        });
        Schema::table('location_pings', function (Blueprint $t) {
            $t->foreignId('attendance_id')->nullable()->constrained('attendances')->nullOnDelete();
            $t->decimal('step_m', 12, 2)->default(0);
            $t->json('events')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('location_pings', function (Blueprint $t) {
            $t->dropConstrainedForeignId('attendance_id');
            $t->dropColumn(['step_m', 'events']);
        });
        Schema::dropIfExists('geofences');
        Schema::table('companies', fn (Blueprint $t) => $t->dropColumn('location_interval_seconds'));
    }
};
