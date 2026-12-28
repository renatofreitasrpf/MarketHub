<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('idempotency_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('store_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('operation', 32);
            $table->uuid('idempotency_key');
            $table->char('request_hash', 64);
            $table->unsignedBigInteger('resource_id')->nullable();
            $table->timestamps();

            $table->unique(
                ['store_id', 'user_id', 'operation', 'idempotency_key'],
                'idempotency_requests_scope_key_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_requests');
    }
};
