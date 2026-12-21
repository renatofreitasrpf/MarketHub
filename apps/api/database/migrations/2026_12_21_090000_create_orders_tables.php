<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('status', 32);
            $table->string('fulfillment_method', 32);
            $table->text('delivery_address')->nullable();
            $table->string('payment_status', 32);
            $table->string('payment_method', 32);
            $table->char('currency', 3)->default('BRL');
            $table->decimal('subtotal', 12, 2)->unsigned();
            $table->decimal('delivery_fee', 12, 2)->unsigned()->default(0);
            $table->decimal('total', 12, 2)->unsigned();
            $table->timestamps();

            $table->index(['store_id', 'status', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('store_product_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('product_name');
            $table->string('product_sku');
            $table->string('unit', 64);
            $table->decimal('quantity', 12, 3)->unsigned();
            $table->decimal('unit_price', 10, 2)->unsigned();
            $table->decimal('line_total', 12, 2)->unsigned();
            $table->timestamps();

            $table->index(['order_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
    }
};
