<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sku' => $this->sku,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'unit' => $this->unit,
            'image_url' => $this->image_url,
            'price' => $this->whenLoaded(
                'storeProducts',
                fn ($storeProducts) => $storeProducts->first()?->price,
            ),
            'category' => CategoryResource::make($this->whenLoaded('category')),
        ];
    }
}
