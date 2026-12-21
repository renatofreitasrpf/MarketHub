<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32);
            $table->string('note', 1000)->nullable();
            $table->timestamps();

            $table->index(['order_id', 'created_at']);
        });

        DB::table('orders')
            ->select(['id', 'user_id', 'status', 'created_at', 'updated_at'])
            ->orderBy('id')
            ->chunk(500, function ($orders): void {
                DB::table('order_status_histories')->insert(
                    $orders->map(fn (object $order): array => [
                        'order_id' => $order->id,
                        'actor_id' => $order->user_id,
                        'from_status' => null,
                        'to_status' => $order->status,
                        'note' => null,
                        'created_at' => $order->created_at,
                        'updated_at' => $order->updated_at,
                    ])->all(),
                );
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_status_histories');
    }
};
