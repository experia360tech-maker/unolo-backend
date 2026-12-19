<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained();
            $t->foreignId('owner_id')->constrained('users');
            $t->foreignId('created_by')->constrained('users');
            $t->string('name', 180);
            $t->string('company', 180)->nullable();
            $t->string('email')->nullable();
            $t->string('phone', 30)->nullable();
            $t->string('source', 100)->nullable();
            $t->string('stage', 20)->default('new');
            $t->date('next_follow_up')->nullable();
            $t->string('lost_reason', 500)->nullable();
            $t->foreignId('client_id')->nullable()->unique()->constrained();
            $t->timestamp('converted_at')->nullable();
            $t->timestamps();
            $t->index(['company_id', 'owner_id', 'stage']);
            $t->index(['company_id', 'next_follow_up']);
        });
        Schema::create('lead_follow_ups', function (Blueprint $t) {
            $t->id();
            $t->foreignId('lead_id')->constrained();
            $t->foreignId('created_by')->constrained('users');
            $t->text('note');
            $t->date('next_follow_up')->nullable();
            $t->timestamp('created_at');
            $t->index(['lead_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_follow_ups');
        Schema::dropIfExists('leads');
    }
};
