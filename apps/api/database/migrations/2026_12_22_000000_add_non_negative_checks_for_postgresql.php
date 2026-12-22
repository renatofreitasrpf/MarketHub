<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const NON_NEGATIVE_COLUMNS = [
        'jobs' => ['attempts', 'reserved_at', 'available_at', 'created_at'],
        'store_products' => ['price'],
        'store_inventories' => ['on_hand', 'low_stock_threshold'],
        'orders' => ['subtotal', 'delivery_fee', 'total'],
        'order_items' => ['quantity', 'unit_price', 'line_total'],
        'cash_register_shifts' => ['opening_cash', 'closing_cash', 'expected_cash'],
        'pos_sales' => ['subtotal', 'total', 'cash_received', 'change_due'],
        'pos_sale_items' => ['quantity', 'unit_price', 'line_total'],
        'cash_register_movements' => ['amount'],
        'activity_logs' => ['subject_id'],
    ];

    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        foreach (self::NON_NEGATIVE_COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                $constraint = "{$table}_{$column}_non_negative_check";

                DB::statement(
                    "ALTER TABLE \"{$table}\" ADD CONSTRAINT \"{$constraint}\" CHECK (\"{$column}\" >= 0)",
                );
            }
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        foreach (self::NON_NEGATIVE_COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                $constraint = "{$table}_{$column}_non_negative_check";

                DB::statement("ALTER TABLE \"{$table}\" DROP CONSTRAINT \"{$constraint}\"");
            }
        }
    }
};
