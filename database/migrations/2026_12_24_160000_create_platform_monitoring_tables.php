<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_minutes', function (Blueprint $table) {
            $table->unsignedBigInteger('minute')->primary();
            $table->unsignedBigInteger('requests')->default(0);
            $table->unsignedBigInteger('errors')->default(0);
            $table->unsignedBigInteger('duration_us')->default(0);
        });

        Schema::create('failed_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('uuid')->unique();
            $table->text('connection');
            $table->text('queue');
            $table->longText('payload');
            $table->longText('exception');
            $table->timestamp('failed_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('failed_jobs');
        Schema::dropIfExists('api_minutes');
    }
};
