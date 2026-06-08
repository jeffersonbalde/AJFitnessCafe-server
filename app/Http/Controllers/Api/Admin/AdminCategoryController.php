<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreCategoryRequest;
use App\Http\Requests\Admin\UpdateCategoryRequest;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;

class AdminCategoryController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = Category::query()->orderBy('sort_order')->orderBy('name');

        if ($request->boolean('active_only')) {
            $query->where('is_active', true);
        }

        return CategoryResource::collection($query->get());
    }

    public function store(StoreCategoryRequest $request, AuditLogger $audit): JsonResponse
    {
        $name = $request->validated('name');
        $slug = $this->uniqueCategorySlug(Str::slug($name));

        $category = Category::create([
            'name' => $name,
            'slug' => $slug,
            'sort_order' => $request->validated('sort_order', 0),
            'is_active' => $request->boolean('is_active', true),
        ]);
        $audit->log(
            action: 'admin.category.created',
            targetType: 'category',
            targetId: $category->id,
            meta: ['name' => $category->name],
            request: $request,
        );

        return (new CategoryResource($category))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Category $category): CategoryResource
    {
        return new CategoryResource($category);
    }

    public function update(UpdateCategoryRequest $request, Category $category, AuditLogger $audit): CategoryResource
    {
        $data = $request->validated();
        if (isset($data['name'])) {
            $data['slug'] = $this->uniqueCategorySlug(Str::slug($data['name']), $category->id);
        }
        if ($request->has('is_active')) {
            $data['is_active'] = $request->boolean('is_active');
        }
        $category->update($data);
        $audit->log(
            action: 'admin.category.updated',
            targetType: 'category',
            targetId: $category->id,
            meta: ['changed' => array_keys($data)],
            request: $request,
        );

        return new CategoryResource($category->fresh());
    }

    public function destroy(Category $category, AuditLogger $audit): JsonResponse
    {
        $id = $category->id;
        $name = $category->name;
        $category->delete();
        $audit->log(
            action: 'admin.category.deleted',
            targetType: 'category',
            targetId: $id,
            meta: ['name' => $name],
            request: request(),
        );

        return response()->json(['message' => 'Category deleted']);
    }

    private function uniqueCategorySlug(string $base, ?int $exceptId = null): string
    {
        $slug = $base !== '' ? $base : 'category';
        $i = 2;
        while (Category::query()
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
