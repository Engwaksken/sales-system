<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class StatCardFiltersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Branch::create(['name' => 'Main Branch', 'location' => 'Kampala']);
        $this->actingAs(User::create([
            'name' => 'Admin', 'email' => Str::random(10).'@example.test',
            'password' => 'password', 'role' => 'admin',
        ]));
    }

    public function test_active_card_link_keeps_the_search(): void
    {
        $this->get(route('categories.index', ['q' => 'rice']))
            ->assertOk()
            ->assertSee(e(route('categories.index', ['q' => 'rice', 'active' => 1])), false);
    }

    public function test_search_form_keeps_the_active_card_filter(): void
    {
        Category::create(['category_name' => 'Rice active', 'status' => 'active']);
        Category::create(['category_name' => 'Rice old', 'status' => 'inactive']);

        $this->get(route('categories.index', ['active' => 1, 'q' => 'Rice']))
            ->assertOk()
            ->assertSee('<input type="hidden" name="active" value="1">', false)
            ->assertSee('Rice active')
            ->assertDontSee('Rice old');
    }

    public function test_search_form_keeps_the_pending_card_filter(): void
    {
        $this->get(route('orders.index', ['status' => 'pending']))
            ->assertOk()
            ->assertSee('<input type="hidden" name="status" value="pending">', false);
    }

    public function test_sales_search_form_keeps_a_dashboard_date_range(): void
    {
        $today = now()->toDateString();

        $this->get(route('sales.index', ['from' => $today, 'to' => $today]))
            ->assertOk()
            ->assertSee('<input type="hidden" name="from" value="'.$today.'" data-date-range>', false)
            ->assertSee('<input type="hidden" name="to" value="'.$today.'" data-date-range>', false)
            ->assertSee(now()->format('j M Y'))
            ->assertSee('Remove date range');
    }
}
