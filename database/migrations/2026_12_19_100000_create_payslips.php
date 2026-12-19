<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payslips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained();
            $table->foreignId('user_id')->constrained();
            $table->string('employee_name');
            $table->string('employee_code');
            $table->char('month', 7);
            $table->unique(['company_id', 'user_id', 'month']);
            $table->index(['company_id', 'month']);
            $table->unsignedInteger('overtime_minutes');
            foreach (['base', 'hourly_rate', 'overtime', 'incentives', 'deductions', 'gross', 'net'] as $field) {
                $table->unsignedBigInteger($field.'_paise');
            }
            $table->unsignedInteger('version');
            $table->foreignId('prepared_by')->constrained('users');
            $table->foreignId('published_by')->nullable()->constrained('users');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payslips');
    }
};
