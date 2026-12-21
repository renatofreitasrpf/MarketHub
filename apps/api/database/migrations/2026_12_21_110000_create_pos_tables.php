<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_register_shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->foreignId('cashier_id')->constrained('users')->restrictOnDelete();
            $table->decimal('opening_cash', 12, 2)->unsigned();
            $table->timestamp('opened_at');
            $table->decimal('closing_cash', 12, 2)->unsigned()->nullable();
            $table->decimal('expected_cash', 12, 2)->unsigned()->nullable();
            $table->decimal('cash_difference', 12, 2)->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->index(['store_id', 'cashier_id', 'closed_at']);
            $table->index(['store_id', 'opened_at']);
        });

        Schema::create('pos_sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cash_register_shift_id')->constrained()->restrictOnDelete();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->foreignId('cashier_id')->constrained('users')->restrictOnDelete();
            $table->string('receipt_number', 32)->unique();
            $table->string('payment_method', 32);
            $table->char('currency', 3)->default('BRL');
            $table->decimal('subtotal', 12, 2)->unsigned();
            $table->decimal('total', 12, 2)->unsigned();
            $table->decimal('cash_received', 12, 2)->unsigned()->nullable();
            $table->decimal('change_due', 12, 2)->unsigned()->nullable();
            $table->timestamps();

            $table->index(['store_id', 'created_at']);
            $table->index(['cash_register_shift_id', 'payment_method']);
        });

        Schema::create('pos_sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pos_sale_id')->constrained()->restrictOnDelete();
            $table->foreignId('store_product_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('product_name');
            $table->string('product_sku');
            $table->string('unit', 64);
            $table->decimal('quantity', 12, 3)->unsigned();
            $table->decimal('unit_price', 10, 2)->unsigned();
            $table->decimal('line_total', 12, 2)->unsigned();
            $table->timestamps();

            $table->index(['pos_sale_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_sale_items');
        Schema::dropIfExists('pos_sales');
        Schema::dropIfExists('cash_register_shifts');
    }
};
