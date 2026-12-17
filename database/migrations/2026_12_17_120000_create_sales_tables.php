<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_categories', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained();
            $t->string('name', 120);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['company_id', 'name']);
        });
        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained();
            $t->foreignId('category_id')->constrained('product_categories');
            $t->string('sku', 64);
            $t->string('name', 120);
            $t->unsignedBigInteger('price_paise');
            $t->unsignedSmallInteger('max_discount_percent')->default(0);
            $t->boolean('is_active')->default(true);
            $t->timestamps();
            $t->unique(['company_id', 'sku']);
        });
        Schema::create('sales_orders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('client_id')->constrained();
            $t->foreignId('user_id')->constrained();
            $t->foreignId('booked_by')->constrained('users');
            $t->string('reference', 80);
            $t->json('items');
            $t->unsignedBigInteger('subtotal_paise');
            $t->unsignedBigInteger('discount_paise');
            $t->unsignedBigInteger('total_paise');
            $t->unsignedBigInteger('paid_paise')->default(0);
            $t->timestamps();
            $t->unique(['client_id', 'reference']);
            $t->index(['user_id', 'created_at']);
        });
        Schema::create('order_payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained('sales_orders');
            $t->foreignId('collected_by')->constrained('users');
            $t->unsignedBigInteger('amount_paise');
            $t->string('method');
            $t->string('reference', 80);
            $t->timestamps();
            $t->unique(['order_id', 'reference']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_payments');
        Schema::dropIfExists('sales_orders');
        Schema::dropIfExists('products');
        Schema::dropIfExists('product_categories');
    }
};
