<?php

namespace App\Services;

use App\Exceptions\IdempotencyKeyConflictException;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use LogicException;

class IdempotencyService
{
    /**
     * Returns the completed resource ID for a replay, or reserves the key for this transaction.
     * The reservation must be completed in the same transaction as the business operation.
     *
     * @param  array<string, mixed>  $payload
     */
    public function replayOrReserve(
        Store $store,
        User $actor,
        string $operation,
        string $key,
        array $payload,
    ): ?int {
        $requestHash = hash(
            'sha256',
            json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        );
        $scope = fn () => DB::table('idempotency_requests')
            ->where('store_id', $store->id)
            ->where('user_id', $actor->id)
            ->where('operation', $operation)
            ->where('idempotency_key', $key);

        $existing = $scope()->lockForUpdate()->first();

        if ($existing !== null) {
            return $this->resourceIdForReplay($existing->request_hash, $existing->resource_id, $requestHash);
        }

        $inserted = DB::table('idempotency_requests')->insertOrIgnore([
            'store_id' => $store->id,
            'user_id' => $actor->id,
            'operation' => $operation,
            'idempotency_key' => $key,
            'request_hash' => $requestHash,
            'resource_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($inserted === 1) {
            return null;
        }

        $existing = $scope()->lockForUpdate()->first();

        if ($existing === null) {
            throw new LogicException('The idempotency key could not be reserved.');
        }

        return $this->resourceIdForReplay($existing->request_hash, $existing->resource_id, $requestHash);
    }

    public function complete(
        Store $store,
        User $actor,
        string $operation,
        string $key,
        int $resourceId,
    ): void {
        $updated = DB::table('idempotency_requests')
            ->where('store_id', $store->id)
            ->where('user_id', $actor->id)
            ->where('operation', $operation)
            ->where('idempotency_key', $key)
            ->whereNull('resource_id')
            ->update([
                'resource_id' => $resourceId,
                'updated_at' => now(),
            ]);

        if ($updated !== 1) {
            throw new LogicException('The idempotency request could not be completed.');
        }
    }

    private function resourceIdForReplay(string $storedHash, ?int $resourceId, string $requestHash): int
    {
        if (! hash_equals($storedHash, $requestHash) || $resourceId === null) {
            throw new IdempotencyKeyConflictException;
        }

        return $resourceId;
    }
}
