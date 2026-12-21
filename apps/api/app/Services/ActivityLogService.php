<?php

namespace App\Services;

use App\Enums\ActivityAction;
use App\Models\ActivityLog;
use App\Models\Store;
use App\Models\User;

class ActivityLogService
{
    /**
     * @param  array<string, bool|int|float|string|null|array>  $metadata
     */
    public function record(
        Store $store,
        User $actor,
        ActivityAction $action,
        string $subjectType,
        int $subjectId,
        array $metadata = [],
    ): ActivityLog {
        return ActivityLog::create([
            'store_id' => $store->id,
            'actor_id' => $actor->id,
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'metadata' => $metadata,
        ]);
    }
}
