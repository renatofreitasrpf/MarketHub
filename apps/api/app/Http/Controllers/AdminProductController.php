<?php

namespace App\Http\Controllers;

use App\Http\Resources\ManageableProductResource;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class AdminProductController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'search' => ['sometimes', 'string', 'max:100'],
            'category_id' => ['sometimes', 'integer', 'min:1'],
            'is_active' => ['sometimes', 'boolean'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $products = Product::query()
            ->with('category:id,name,slug,description,is_active')
            ->when(
                $filters['search'] ?? null,
                fn (Builder $query, string $search) => $query->where(
                    fn (Builder $product) => $product
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('sku', 'like', "%{$search}%"),
                ),
            )
            ->when(
                $filters['category_id'] ?? null,
                fn (Builder $query, int $categoryId) => $query->where('category_id', $categoryId),
            )
            ->when(
                array_key_exists('is_active', $filters),
                fn (Builder $query) => $query->where('is_active', $filters['is_active']),
            )
            ->orderBy('name')
            ->paginate($filters['per_page'] ?? 20)
            ->withQueryString();

        return ManageableProductResource::collection($products);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate($this->rules());
        $validated['is_active'] = $validated['is_active'] ?? true;
        $product = Product::create($validated);

        return ManageableProductResource::make($product->load('category'))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(Request $request, Product $product): ManageableProductResource
    {
        $validated = $request->validate($this->rules($product));

        if ($validated === []) {
            throw ValidationException::withMessages([
                'product' => 'Provide at least one product field to update.',
            ]);
        }

        $product->update($validated);

        return new ManageableProductResource($product->refresh()->load('category'));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function rules(?Product $product = null): array
    {
        $categoryRule = Rule::exists('categories', 'id')->where('is_active', true);

        return [
            'category_id' => ['sometimes', 'required', 'integer', $categoryRule],
            'price' => ['prohibited'],
            'store_id' => ['prohibited'],
            'sku' => [
                'sometimes',
                ...($product === null ? ['required'] : []),
                'string',
                'max:64',
                Rule::unique('products', 'sku')->ignore($product?->id),
            ],
            'name' => ['sometimes', ...($product === null ? ['required'] : []), 'string', 'max:255'],
            'slug' => [
                'sometimes',
                ...($product === null ? ['required'] : []),
                'string',
                'max:255',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('products', 'slug')->ignore($product?->id),
            ],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'unit' => ['sometimes', ...($product === null ? ['required'] : []), 'string', 'max:64'],
            'image_url' => ['sometimes', 'nullable', 'url', 'max:2048'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
