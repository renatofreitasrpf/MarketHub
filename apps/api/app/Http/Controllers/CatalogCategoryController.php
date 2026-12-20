<?php

namespace App\Http\Controllers;

use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Models\Store;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CatalogCategoryController extends Controller
{
    public function index(Store $store): AnonymousResourceCollection
    {
        abort_unless($store->is_active, 404);

        $categories = Category::query()
            ->where('is_active', true)
            ->whereHas('products', fn (Builder $products) => $products->listedAt($store))
            ->withCount(['products' => fn (Builder $products) => $products->listedAt($store)])
            ->orderBy('name')
            ->get();

        return CategoryResource::collection($categories);
    }
}
