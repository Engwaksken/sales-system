<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class RowActionsTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::create([
            'name' => 'Test User',
            'email' => 'row-actions@example.com',
            'password' => 'password',
            'role' => 'admin',
            'branch_id' => null,
        ]);
    }

    public function test_each_row_has_its_own_menu_holding_all_its_actions(): void
    {
        $products = collect(['A', 'B'])->map(fn ($n) => Product::create(['name' => "Product {$n}", 'sku' => "SKU-{$n}", 'is_active' => true]));

        $html = $this->actingAs($this->admin())->get(route('products.index'))->assertOk()->getContent();

        preg_match_all('/popovertarget="(row-actions-[^"]+)"/', $html, $targets);
        $this->assertCount(2, array_unique($targets[1]));

        foreach ($targets[1] as $id) {
            $menu = substr($html, strpos($html, 'id="'.$id.'"'), 6000);
            $menu = substr($menu, 0, strpos($menu, '</form>'));
            $this->assertStringContainsString('</i> View', $menu);
            $this->assertStringContainsString('</i> Edit', $menu);
            $this->assertStringContainsString('</i> Delete', $menu);
        }
        foreach ($products as $product) {
            $this->assertStringContainsString(route('products.destroy', $product->id), $html);
        }
    }

    public function test_sale_row_and_sale_page_use_the_menu(): void
    {
        $branch = Branch::create(['name' => 'Main']);
        $sale = Sale::create([
            'branch_id' => $branch->id,
            'invoice_no' => 'INV-ROW-1',
            'transaction_type' => 'sale',
            'total_amount' => 1000,
            'balance_amount' => 1000,
            'payment_status' => 'pending',
            'payment_method' => 'cash',
            'sale_date' => now(),
        ]);
        $this->actingAs($this->admin());

        $this->get(route('sales.index', ['period' => 'all']))->assertOk()
            ->assertSee('row-actions__menu', false)
            ->assertSee('quick-pay-button', false)
            ->assertSee(route('sales.delivery-note-preview', $sale->id), false);
        $this->get(route('sales.show', $sale->id))->assertOk()
            ->assertSee('row-actions__menu', false)
            ->assertSee(route('sales.invoice-preview', $sale->id), false);
    }

    public function test_every_list_page_with_a_delete_action_uses_the_menu(): void
    {
        foreach (File::glob(resource_path('views/*/index.blade.php')) as $file) {
            $view = File::get($file);
            if (str_contains($view, "@method('DELETE')")) {
                $this->assertStringContainsString('<x-row-actions>', $view, $file);
            }
        }
    }
}
