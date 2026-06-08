<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminCatalogTest extends TestCase
{
    use RefreshDatabase;

    private function actingAdmin(): User
    {
        $user = User::factory()->admin()->create();
        Sanctum::actingAs($user);

        return $user;
    }

    public function test_admin_can_create_category(): void
    {
        $this->actingAdmin();

        $response = $this->postJson('/api/admin/categories', [
            'name' => 'Smoothies',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.name', 'Smoothies');
        $this->assertDatabaseHas('categories', ['name' => 'Smoothies']);
    }

    public function test_admin_can_create_product_with_variants(): void
    {
        $this->actingAdmin();
        $category = Category::factory()->create();

        $response = $this->postJson('/api/admin/products', [
            'category_id' => $category->id,
            'name' => 'Berry Boost',
            'description' => 'Mixed berries',
            'sort_order' => 0,
            'is_active' => true,
            'variants' => [
                ['label' => 'Regular', 'price' => 99.5, 'sku' => 'BB-1'],
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.name', 'Berry Boost');
        $this->assertDatabaseHas('products', ['name' => 'Berry Boost']);
        $this->assertEquals(1, Product::where('name', 'Berry Boost')->first()->variants()->count());
    }

    public function test_guest_cannot_access_admin_products(): void
    {
        $this->getJson('/api/admin/products')->assertUnauthorized();
    }

    public function test_non_admin_cannot_access_admin_products(): void
    {
        $user = User::factory()->create(['is_admin' => false]);
        Sanctum::actingAs($user);

        $this->getJson('/api/admin/products')->assertForbidden();
    }
}
