<?php

namespace App\Http\Controllers\Api\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\ProductResource;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Public, read-only catalog for the storefront (no authentication).
 */
class CatalogController extends Controller
{
    public function categories(): AnonymousResourceCollection
    {
        $categories = Category::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        return CategoryResource::collection($categories);
    }

    public function products(): AnonymousResourceCollection
    {
        $query = Product::query()
            ->with(['category', 'variants'])
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('name');

        if (request()->filled('category_id')) {
            $query->where('category_id', request()->integer('category_id'));
        }

        if (request()->filled('category_slug')) {
            $query->whereHas('category', fn ($q) => $q->where('slug', request()->string('category_slug')));
        }

        return ProductResource::collection($query->get());
    }

    public function product(string $slug): ProductResource
    {
        $product = Product::query()
            ->with(['category', 'variants'])
            ->where('is_active', true)
            ->where('slug', $slug)
            ->firstOrFail();

        return new ProductResource($product);
    }
}
