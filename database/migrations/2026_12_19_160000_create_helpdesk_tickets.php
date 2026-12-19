<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained();
            $t->foreignId('requester_id')->constrained('users');
            $t->foreignId('assignee_id')->nullable()->constrained('users');
            $t->string('subject', 180);
            $t->text('description');
            $t->string('priority', 16)->default('normal');
            $t->string('status', 16)->default('open');
            $t->timestamp('resolved_at')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->timestamps();
            $t->index(['company_id', 'requester_id', 'status']);
            $t->index(['company_id', 'assignee_id', 'status']);
        });
        Schema::create('ticket_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ticket_id')->constrained();
            $t->foreignId('actor_id')->constrained('users');
            $t->string('event', 24);
            $t->text('note')->nullable();
            $t->foreignId('assignee_id')->nullable()->constrained('users');
            $t->string('priority', 16);
            $t->string('status', 16);
            $t->timestamp('created_at');
            $t->index(['ticket_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_events');
        Schema::dropIfExists('tickets');
    }
};
