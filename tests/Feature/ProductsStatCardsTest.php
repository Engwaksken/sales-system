<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ProductsStatCardsTest extends TestCase
{
    use RefreshDatabase;

    public function test_products_page_fills_the_branch_supplier_and_product_counts(): void
    {
        Branch::create(['name' => 'Main Branch', 'location' => 'Kampala']);
        Branch::create(['name' => 'Second Branch', 'location' => 'Entebbe']);
        Supplier::create(['name' => 'Acme Supplies', 'contact_name' => 'Jane Doe', 'status' => 'active']);
        Product::create(['name' => 'Rice', 'sku' => 'RICE-1', 'is_active' => true]);
        Product::create(['name' => 'Beans', 'sku' => 'BEAN-1', 'is_active' => true]);
        Product::create(['name' => 'Sugar', 'sku' => 'SUG-1', 'is_active' => true]);

        $admin = User::create([
            'name' => 'Admin', 'email' => Str::random(10).'@example.test',
            'password' => 'password', 'role' => 'admin',
        ]);

        $this->actingAs($admin)
            ->get(route('products.index', ['q' => 'Rice']))
            ->assertOk()
            ->assertViewHas('branchStat', 2)
            ->assertViewHas('supplierStat', 1)
            ->assertViewHas('filteredStat', 1)
            ->assertViewHas('totalStat', 3)
            ->assertSee('Filtered Products')
            ->assertSee('All Products');
    }
}
