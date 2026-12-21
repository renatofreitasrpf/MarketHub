<?php

namespace App\Http\Controllers;

use App\Enums\ActivityAction;
use App\Http\Resources\ActivityLogResource;
use App\Models\ActivityLog;
use App\Models\Store;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ActivityLogController extends Controller
{
    public function index(Request $request, Store $store): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'action' => ['sometimes', Rule::enum(ActivityAction::class)],
            'actor_id' => ['sometimes', 'integer', 'min:1'],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);
        $from = isset($filters['from'])
            ? CarbonImmutable::parse($filters['from'])->startOfDay()
            : null;
        $to = isset($filters['to'])
            ? CarbonImmutable::parse($filters['to'])->endOfDay()
            : null;

        if ($from !== null && $to !== null && $from->greaterThan($to)) {
            throw ValidationException::withMessages([
                'to' => 'The end date must be on or after the start date.',
            ]);
        }

        $logs = ActivityLog::query()
            ->where('store_id', $store->id)
            ->with('actor:id,name')
            ->when(
                $filters['action'] ?? null,
                fn ($query, string $action) => $query->where('action', $action),
            )
            ->when(
                $filters['actor_id'] ?? null,
                fn ($query, int $actorId) => $query->where('actor_id', $actorId),
            )
            ->when($from !== null, fn ($query) => $query->where('created_at', '>=', $from))
            ->when($to !== null, fn ($query) => $query->where('created_at', '<=', $to))
            ->latest('id')
            ->paginate($filters['per_page'] ?? 20)
            ->withQueryString();

        return ActivityLogResource::collection($logs);
    }
}
