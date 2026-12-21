<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_register_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cash_register_shift_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('type', 32);
            $table->decimal('amount', 12, 2)->unsigned();
            $table->string('reason', 1000);
            $table->string('reference', 128)->nullable();
            $table->timestamps();

            $table->index(['cash_register_shift_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_register_movements');
    }
};
