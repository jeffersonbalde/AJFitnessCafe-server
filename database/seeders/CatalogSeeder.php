<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Seeder;

class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        $juices = Category::query()->updateOrCreate(
            ['slug' => 'cold-pressed-juices'],
            [
                'name' => 'Cold-pressed juices',
                'sort_order' => 0,
                'is_active' => true,
            ],
        );

        $product = Product::query()->updateOrCreate(
            ['slug' => 'green-vitality'],
            [
                'category_id' => $juices->id,
                'name' => 'Green Vitality',
                'description' => 'Spinach, cucumber, apple, and lemon.',
                'sort_order' => 0,
                'is_active' => true,
            ],
        );

        $product->variants()->delete();
        $product->variants()->createMany([
            [
                'label' => '16 oz',
                'sku' => 'GV-16',
                'price' => 120.00,
                'sort_order' => 0,
                'is_active' => true,
            ],
            [
                'label' => '22 oz',
                'sku' => 'GV-22',
                'price' => 150.00,
                'sort_order' => 1,
                'is_active' => true,
            ],
        ]);
    }
}
