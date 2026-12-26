<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('coupon_code', 64)->nullable();
            $table->unsignedSmallInteger('coupon_percent')->nullable();
            $table->decimal('discount_amount', 12, 2)->unsigned()->nullable();
            $table->decimal('coupon_minimum_amount', 12, 2)->unsigned()->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn([
                'coupon_code',
                'coupon_percent',
                'discount_amount',
                'coupon_minimum_amount',
            ]);
        });
    }
};
