<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RoleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'name' => $this->name,
            'slug' => $this->slug,
            'store_id' => $this->pivot?->store_id,
            'permissions' => $this->whenLoaded(
                'permissions',
                fn ($permissions) => $permissions->pluck('name')->values(),
            ),
        ];
    }
}
