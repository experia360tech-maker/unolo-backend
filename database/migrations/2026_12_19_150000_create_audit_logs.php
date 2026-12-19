<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained();
            $table->unsignedBigInteger('actor_id');
            $table->string('event', 32);
            $table->string('method', 10);
            $table->string('route');
            $table->string('resource', 60);
            $table->unsignedBigInteger('record_id')->nullable();
            $table->json('result_ids');
            $table->string('result_status', 32)->nullable();
            $table->unsignedSmallInteger('http_status');
            $table->timestamp('created_at');
            $table->index(['company_id', 'id']);
            $table->index(['company_id', 'actor_id', 'created_at']);
            $table->index(['company_id', 'resource', 'record_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
