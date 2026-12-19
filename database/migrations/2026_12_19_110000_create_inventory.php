<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained();
            $table->string('name', 120);
            $table->unique(['company_id', 'name']);
        });
        Schema::create('stock_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('warehouse_id')->constrained();
            $table->foreignId('product_id')->constrained();
            $table->unsignedBigInteger('quantity')->default(0);
            $table->unsignedInteger('threshold')->nullable();
            $table->unique(['warehouse_id', 'product_id']);
        });
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained();
            $table->foreignId('product_id')->constrained();
            $table->foreignId('from_id')->nullable()->constrained('warehouses');
            $table->foreignId('to_id')->nullable()->constrained('warehouses');
            $table->unsignedInteger('quantity');
            $table->string('reference', 80);
            $table->foreignId('created_by')->constrained('users');
            $table->timestamp('created_at');
            $table->unique(['company_id', 'reference']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_balances');
        Schema::dropIfExists('warehouses');
    }
};
