<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class TopbarAccountMenuTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        $branch = Branch::query()->first() ?? Branch::create(['name' => 'Main Branch', 'location' => 'Kampala']);

        return User::create([
            'name' => 'Top Bar User', 'email' => Str::lower(Str::random(8)).'@example.com',
            'password' => Hash::make('Secret123'), 'role' => $role, 'branch_id' => $branch->id,
            'email_verified_at' => now(),
        ]);
    }

    public function test_profile_signature_settings_and_logout_sit_in_one_account_menu(): void
    {
        $html = $this->actingAs($this->user('manager'))->get(route('profile.edit'))->assertOk()->getContent();

        $menu = Str::before(Str::after($html, 'id="accountMenu" '), '</header>');

        $this->assertStringContainsString('id="accountMenuButton"', $html);
        $this->assertStringContainsString('aria-expanded="false"', $html);
        foreach ([route('profile.edit'), route('signature.edit'), route('notification-settings.edit'), route('logout')] as $url) {
            $this->assertStringContainsString($url, $menu);
        }
        $this->assertStringContainsString('Logout', $menu);
    }

    public function test_customers_get_no_signature_link(): void
    {
        $this->actingAs($this->user('customer'))->get(route('profile.edit'))->assertOk()
            ->assertSee('id="accountMenu"', false)
            ->assertDontSee(route('signature.edit'), false);
    }

    public function test_notification_panel_uses_dark_text_on_the_coloured_header(): void
    {
        $this->actingAs($this->user('manager'))->get(route('profile.edit'))->assertOk()
            ->assertSee('id="topbarNotificationMenu" class="absolute right-0 top-12 z-[90] hidden w-[380px] max-w-[92vw] overflow-hidden rounded-2xl border border-slate-200 bg-white text-slate-800 shadow-2xl"', false);
    }
}
