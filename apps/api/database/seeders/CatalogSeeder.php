<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Coupon;
use App\Models\Product;
use App\Models\Store;
use App\Models\StoreProduct;
use Illuminate\Database\Seeder;

class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        $store = Store::updateOrCreate(
            ['slug' => 'mercado-central'],
            ['name' => 'Mercado Central', 'is_active' => true],
        );

        $categories = [];

        foreach ([
            ['name' => 'Frutas e verduras', 'slug' => 'frutas-e-verduras'],
            ['name' => 'Padaria', 'slug' => 'padaria'],
            ['name' => 'Laticínios', 'slug' => 'laticinios'],
            ['name' => 'Mercearia', 'slug' => 'mercearia'],
        ] as $attributes) {
            $categories[$attributes['slug']] = Category::updateOrCreate(
                ['slug' => $attributes['slug']],
                [...$attributes, 'is_active' => true],
            );
        }

        Coupon::updateOrCreate(
            ['code' => 'MARKETHUB10'],
            [
                'percent' => 10,
                'minimum_amount' => '50.00',
                'is_active' => true,
            ],
        );

        foreach ([
            ['sku' => 'BAN-0001', 'name' => 'Banana prata', 'slug' => 'banana-prata', 'unit' => '1 kg', 'price' => '6.99', 'category' => 'frutas-e-verduras'],
            ['sku' => 'ABA-0001', 'name' => 'Abacate hass', 'slug' => 'abacate-hass', 'unit' => 'unidade', 'price' => '8.49', 'category' => 'frutas-e-verduras'],
            ['sku' => 'MOR-0001', 'name' => 'Morango selecionado', 'slug' => 'morango', 'unit' => 'bandeja', 'price' => '11.90', 'category' => 'frutas-e-verduras'],
            ['sku' => 'TOM-0001', 'name' => 'Tomate italiano', 'slug' => 'tomate-italiano', 'unit' => '1 kg', 'price' => '7.49', 'category' => 'frutas-e-verduras'],
            ['sku' => 'PAO-0001', 'name' => 'Pão de fermentação natural', 'slug' => 'pao-artesanal', 'unit' => 'unidade', 'price' => '14.90', 'category' => 'padaria'],
            ['sku' => 'LEI-0001', 'name' => 'Leite integral', 'slug' => 'leite-integral', 'unit' => '1 L', 'price' => '5.89', 'category' => 'laticinios'],
            ['sku' => 'OVO-0001', 'name' => 'Ovos caipiras', 'slug' => 'ovos-caipiras', 'unit' => 'dúzia', 'price' => '14.50', 'category' => 'laticinios'],
            ['sku' => 'CAF-0001', 'name' => 'Café torrado e moído', 'slug' => 'cafe-torrado', 'unit' => '500 g', 'price' => '19.90', 'category' => 'mercearia'],
        ] as $attributes) {
            $product = Product::updateOrCreate(
                ['sku' => $attributes['sku']],
                [
                    'category_id' => $categories[$attributes['category']]->id,
                    'name' => $attributes['name'],
                    'slug' => $attributes['slug'],
                    'unit' => $attributes['unit'],
                    'is_active' => true,
                ],
            );

            StoreProduct::updateOrCreate(
                ['store_id' => $store->id, 'product_id' => $product->id],
                ['price' => $attributes['price'], 'is_active' => true],
            );
        }
    }
}
