<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Requests\Tenant\CategoryRequest;
use App\Models\Category;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class CategoryController extends TenantController
{
    public function index(): Response
    {
        $categories = $this->tenant()
            ->categories()
            ->withCount('products')
            ->orderBy('name')
            ->get()
            ->map(fn (Category $category): array => [
                'id' => $category->id,
                'name' => $category->name,
                'description' => $category->description,
                'is_active' => $category->is_active,
                'products_count' => $category->products_count,
            ]);

        return Inertia::render('tenant/categories/index', [
            'categories' => $categories,
        ]);
    }

    public function store(CategoryRequest $request): RedirectResponse
    {
        $this->tenant()->categories()->create($request->validated());

        return to_route('tenant.categories.index')->with('success', 'Categoría creada.');
    }

    public function update(CategoryRequest $request, Category $category): RedirectResponse
    {
        $category->update($request->validated());

        return to_route('tenant.categories.index')->with('success', 'Categoría actualizada.');
    }

    public function destroy(Category $category): RedirectResponse
    {
        $category->delete();

        return to_route('tenant.categories.index')->with('success', 'Categoría eliminada.');
    }
}
