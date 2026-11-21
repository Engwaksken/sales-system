<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Stock;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class BatchEntryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Branch::create(['name' => 'Main Branch', 'location' => 'Kampala']);
        $user = User::create([
            'name' => 'Admin', 'email' => Str::random(10).'@example.test',
            'password' => 'password', 'role' => 'admin',
        ]);
        $this->actingAs($user);
    }

    public function test_categories_can_be_created_in_one_request(): void
    {
        $this->post(route('categories.store'), ['items' => [
            ['category_name' => 'Food', 'status' => 'active'],
            ['category_name' => 'Drinks', 'status' => 'inactive'],
        ]])->assertRedirect(route('categories.index'))->assertSessionHasNoErrors();

        $this->assertSame(2, Category::count());
    }

    public function test_customers_and_suppliers_can_be_created_in_one_request(): void
    {
        $this->post(route('customers.store'), ['items' => [
            ['name' => 'Customer One'], ['name' => 'Customer Two'],
        ]])->assertSessionHasNoErrors();
        $this->post(route('suppliers.store'), ['items' => [
            ['name' => 'Supplier One', 'contact_name' => 'Contact One', 'status' => 'active'],
            ['name' => 'Supplier Two', 'contact_name' => 'Contact Two', 'status' => 'active'],
        ]])->assertSessionHasNoErrors();

        $this->assertSame(2, Customer::count());
        $this->assertSame(2, Supplier::count());
    }

    public function test_products_use_the_branch_checklist_and_reject_duplicate_barcodes(): void
    {
        $second = Branch::create(['name' => 'Second Branch', 'location' => 'Entebbe']);
        $main = Branch::where('name', 'Main Branch')->first();

        $this->post(route('products.store'), ['items' => [
            ['name' => 'Rice', 'barcode' => '111', 'branch_ids' => [$main->id, $second->id], 'is_active' => '1'],
            ['name' => 'Beans', 'barcode' => '111'],
        ]])->assertSessionHasErrors('items.1.barcode');
        $this->assertSame(0, Product::count(), 'A failed list saves nothing.');

        $this->post(route('products.store'), ['items' => [
            ['name' => 'Rice', 'barcode' => '111', 'branch_ids' => [$main->id, $second->id], 'is_active' => '1'],
            ['name' => 'Beans', 'barcode' => '222', 'branch_ids' => [$main->id]],
        ]])->assertRedirect(route('products.index'))->assertSessionHasNoErrors();

        $rice = Product::where('name', 'Rice')->first();
        $this->assertSame($main->id, (int) $rice->branch_id, 'The first checked branch becomes the home branch.');
        $this->assertEqualsCanonicalizing([$main->id, $second->id], $rice->product_branches()->pluck('branch_id')->all());
        $this->assertSame(2, Product::count());
    }

    public function test_stock_entries_are_received_into_each_selected_branch(): void
    {
        $second = Branch::create(['name' => 'Second Branch', 'location' => 'Entebbe']);
        $main = Branch::where('name', 'Main Branch')->first();
        $rice = Product::create(['name' => 'Rice']);
        $beans = Product::create(['name' => 'Beans']);

        $this->post(route('stock.store'), ['items' => [
            ['product_id' => $rice->id, 'branch_ids' => [$main->id, $second->id], 'total_stock' => 10, 'quantity' => 10, 'selling_price' => 5000],
            ['product_id' => $beans->id, 'branch_ids' => [$main->id], 'total_stock' => 4, 'quantity' => 4],
        ]])->assertRedirect(route('stock.index'))->assertSessionHasNoErrors();

        $this->assertSame(3, Stock::count());
    }

    public function test_batch_user_validation_rejects_duplicate_emails(): void
    {
        $this->post(route('users.store'), ['items' => [
            ['name' => 'User One', 'email' => 'same@example.test', 'password' => 'password123', 'role' => 'cashier'],
            ['name' => 'User Two', 'email' => 'same@example.test', 'password' => 'password123', 'role' => 'cashier'],
        ]])->assertSessionHasErrors('items.1.email');

        $this->assertSame(1, User::count(), 'Only the setup administrator should exist.');
    }
}
