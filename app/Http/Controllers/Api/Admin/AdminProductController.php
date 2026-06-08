<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreProductRequest;
use App\Http\Requests\Admin\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AdminProductController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Product::query()
            ->with(['category', 'variants'])
            ->orderBy('sort_order')
            ->orderBy('name');

        if ($request->filled('category_id')) {
            $query->where('category_id', $request->integer('category_id'));
        }

        if ($request->boolean('active_only')) {
            $query->where('is_active', true);
        }

        if ($request->filled('q')) {
            $q = '%'.$request->string('q')->trim().'%';
            $query->where(function ($qry) use ($q) {
                $qry->where('name', 'like', $q)
                    ->orWhere('description', 'like', $q);
            });
        }

        return ProductResource::collection($query->get());
    }

    public function store(StoreProductRequest $request, AuditLogger $audit): JsonResponse
    {
        $product = DB::transaction(function () use ($request) {
            $v = $request->validated();
            $name = $v['name'];
            $slug = $this->uniqueProductSlug(Str::slug($name));

            $data = [
                'category_id' => $v['category_id'] ?? null,
                'name' => $name,
                'slug' => $slug,
                'description' => $v['description'] ?? null,
                'sort_order' => $v['sort_order'] ?? 0,
                'is_active' => $request->boolean('is_active', true),
            ];

            if ($request->hasFile('image')) {
                $data['image_path'] = $request->file('image')->store('products', 'public');
            }

            $product = Product::create($data);

            foreach ($request->validated('variants') as $i => $v) {
                $product->variants()->create([
                    'label' => $v['label'],
                    'sku' => $v['sku'] ?? null,
                    'price' => $v['price'],
                    'sort_order' => $v['sort_order'] ?? $i,
                    'is_active' => $v['is_active'] ?? true,
                    'track_stock' => $v['track_stock'] ?? false,
                    'stock_on_hand' => $v['stock_on_hand'] ?? 0,
                    'low_stock_threshold' => $v['low_stock_threshold'] ?? 5,
                ]);
            }

            return $product->load(['category', 'variants']);
        });

        $audit->log(
            action: 'admin.product.created',
            targetType: 'product',
            targetId: $product->id,
            meta: ['name' => $product->name],
            request: $request,
        );

        return (new ProductResource($product))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Product $product): ProductResource
    {
        return new ProductResource($product->load(['category', 'variants']));
    }

    public function update(UpdateProductRequest $request, Product $product, AuditLogger $audit): ProductResource
    {
        $fresh = DB::transaction(function () use ($request, $product) {
            $validated = $request->validated();

            if (array_key_exists('name', $validated)) {
                $product->name = $validated['name'];
                $product->slug = $this->uniqueProductSlug(Str::slug($validated['name']), $product->id);
            }

            if (array_key_exists('category_id', $validated)) {
                $product->category_id = $validated['category_id'];
            }

            if (array_key_exists('description', $validated)) {
                $product->description = $validated['description'];
            }

            if (array_key_exists('sort_order', $validated)) {
                $product->sort_order = $validated['sort_order'];
            }

            if ($request->has('is_active')) {
                $product->is_active = $request->boolean('is_active');
            }

            if ($request->hasFile('image')) {
                if ($product->image_path) {
                    Storage::disk('public')->delete($product->image_path);
                }
                $product->image_path = $request->file('image')->store('products', 'public');
            }

            $product->save();

            if ($request->has('variants')) {
                $this->syncVariants($product, $request->validated('variants'));
            }

            return $product->fresh()->load(['category', 'variants']);
        });

        $audit->log(
            action: 'admin.product.updated',
            targetType: 'product',
            targetId: $product->id,
            meta: ['changed' => array_keys($request->validated())],
            request: $request,
        );

        return new ProductResource($fresh);
    }

    public function destroy(Product $product, AuditLogger $audit): JsonResponse
    {
        $id = $product->id;
        $name = $product->name;
        if ($product->image_path) {
            Storage::disk('public')->delete($product->image_path);
        }
        $product->delete();
        $audit->log(
            action: 'admin.product.deleted',
            targetType: 'product',
            targetId: $id,
            meta: ['name' => $name],
            request: request(),
        );

        return response()->json(['message' => 'Product deleted']);
    }

    /**
     * @param  array<int, array<string, mixed>>  $variants
     */
    private function syncVariants(Product $product, array $variants): void
    {
        $keptIds = [];

        foreach ($variants as $i => $v) {
            if (! empty($v['id'])) {
                $variant = ProductVariant::query()
                    ->where('id', $v['id'])
                    ->where('product_id', $product->id)
                    ->first();
                if ($variant) {
                    $variant->update([
                        'label' => $v['label'],
                        'sku' => $v['sku'] ?? null,
                        'price' => $v['price'],
                        'sort_order' => $v['sort_order'] ?? $i,
                        'is_active' => $v['is_active'] ?? true,
                        'track_stock' => $v['track_stock'] ?? false,
                        'stock_on_hand' => $v['stock_on_hand'] ?? 0,
                        'low_stock_threshold' => $v['low_stock_threshold'] ?? 5,
                    ]);
                    $keptIds[] = $variant->id;
                }
            } else {
                $created = $product->variants()->create([
                    'label' => $v['label'],
                    'sku' => $v['sku'] ?? null,
                    'price' => $v['price'],
                    'sort_order' => $v['sort_order'] ?? $i,
                    'is_active' => $v['is_active'] ?? true,
                    'track_stock' => $v['track_stock'] ?? false,
                    'stock_on_hand' => $v['stock_on_hand'] ?? 0,
                    'low_stock_threshold' => $v['low_stock_threshold'] ?? 5,
                ]);
                $keptIds[] = $created->id;
            }
        }

        $product->variants()->whereNotIn('id', $keptIds)->delete();
    }

    private function uniqueProductSlug(string $base, ?int $exceptId = null): string
    {
        $slug = $base !== '' ? $base : 'product';
        $i = 2;
        while (Product::query()
            ->where('slug', $slug)
            ->when($exceptId !== null, fn ($q) => $q->where('id', '!=', $exceptId))
            ->exists()
        ) {
            $slug = $base.'-'.$i;
            $i++;
        }

        return $slug;
    }
}
