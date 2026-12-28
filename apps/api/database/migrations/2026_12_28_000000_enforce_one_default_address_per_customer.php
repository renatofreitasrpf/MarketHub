<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $activeAddressGroups = DB::table('customer_addresses')
            ->select('user_id')
            ->where('is_active', true)
            ->groupBy('user_id')
            ->pluck('user_id');

        foreach ($activeAddressGroups as $userId) {
            $defaultAddressIds = DB::table('customer_addresses')
                ->where('user_id', $userId)
                ->where('is_active', true)
                ->where('is_default', true)
                ->orderByDesc('id')
                ->pluck('id');

            $keepAddressId = $defaultAddressIds->first() ?? DB::table('customer_addresses')
                ->where('user_id', $userId)
                ->where('is_active', true)
                ->max('id');

            if ($defaultAddressIds->isNotEmpty()) {
                DB::table('customer_addresses')
                    ->where('user_id', $userId)
                    ->where('is_active', true)
                    ->where('is_default', true)
                    ->where('id', '<>', $keepAddressId)
                    ->update([
                        'is_default' => false,
                        'updated_at' => now(),
                    ]);
            } else {
                DB::table('customer_addresses')
                    ->where('id', $keepAddressId)
                    ->update([
                        'is_default' => true,
                        'updated_at' => now(),
                    ]);
            }
        }

        DB::statement(
            'CREATE UNIQUE INDEX customer_addresses_one_active_default_per_user '
            .'ON customer_addresses (user_id) WHERE is_active = true AND is_default = true',
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS customer_addresses_one_active_default_per_user');
    }
};
