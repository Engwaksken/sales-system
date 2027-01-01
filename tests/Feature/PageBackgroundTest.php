<?php

namespace Tests\Feature;

use App\Http\Controllers\SettingsController;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PageBackgroundTest extends TestCase
{
    use RefreshDatabase;

    private array $existing = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->existing = glob(public_path('uploads/settings/background-*')) ?: [];
        $this->actingAs(User::create(['name' => 'Admin', 'email' => 'bg@example.com', 'password' => 'password', 'role' => 'admin', 'branch_id' => null]));
    }

    protected function tearDown(): void
    {
        // Remove only what this test uploaded.
        foreach (array_diff(glob(public_path('uploads/settings/background-*')) ?: [], $this->existing) as $file) {
            unlink($file);
        }
        parent::tearDown();
    }

    private function submit(array $changes)
    {
        $files = ['system_logo', 'system_favicon', 'theme_background_image'];

        return $this->from(route('settings.index'))
            ->put(route('settings.update'), $changes + array_diff_key(SettingsController::DEFAULTS, array_flip($files)));
    }

    private function png(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('bg.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
    }

    private function value(string $key): ?string
    {
        return Setting::where('setting_key', $key)->value('setting_value');
    }

    public function test_color_is_the_default(): void
    {
        $this->get(route('settings.index'))->assertOk()
            ->assertSee('Best size: 1920 x 1080 pixels')
            ->assertDontSee('html::before', false);
    }

    public function test_an_image_with_a_custom_size_shows_on_pages(): void
    {
        $this->submit([
            'theme_background_type' => 'image', 'theme_background_image' => $this->png(),
            'theme_background_size' => 'custom', 'theme_background_width' => '600', 'theme_background_repeat' => '1',
        ])->assertSessionHasNoErrors();

        $path = $this->value('theme_background_image');
        $this->assertFileExists(public_path($path));
        $this->get(route('products.index'))->assertOk()
            ->assertSee('url("'.asset($path).'") center / 600px auto repeat;', false);

        $this->getJson('/api/mobile/branding')->assertOk()->assertJsonPath('background', [
            'color' => null, 'image_url' => asset($path), 'size' => 'custom', 'width' => 600, 'height' => null, 'repeat' => true,
        ]);

        // Back to a color: no image on pages, but it is kept for later.
        $this->submit(['theme_background_type' => 'color', 'theme_background' => '#ffeedd'])->assertSessionHasNoErrors();
        $this->getJson('/api/mobile/branding')->assertJsonPath('background.color', '#ffeedd')->assertJsonPath('background.image_url', null);
        $this->get(route('products.index'))->assertDontSee('html::before', false);
        $this->submit(['theme_background_type' => 'image', 'theme_background_size' => 'cover'])->assertSessionHasNoErrors();
        $this->get(route('products.index'))->assertSee('center / cover no-repeat;', false);
    }

    public function test_bad_choices_are_rejected(): void
    {
        $this->submit(['theme_background_type' => 'image'])->assertSessionHasErrors('theme_background_image');
        $this->submit(['theme_background_type' => 'image', 'theme_background_image' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])
            ->assertSessionHasErrors('theme_background_image');
        $this->submit(['theme_background_image' => UploadedFile::fake()->create('a.png', 2049, 'image/png')])
            ->assertSessionHasErrors('theme_background_image');
        $this->submit(['theme_background_size' => 'custom', 'theme_background_width' => ''])->assertSessionHasErrors('theme_background_width');
        $this->assertNull($this->value('theme_background_type'));
    }

    public function test_saving_from_the_mobile_app_keeps_the_background_image(): void
    {
        $this->submit(['theme_background_type' => 'image', 'theme_background_image' => $this->png(), 'theme_background_size' => 'contain'])
            ->assertSessionHasNoErrors();
        $path = $this->value('theme_background_image');

        Sanctum::actingAs(User::firstWhere('email', 'bg@example.com'));
        $this->postJson('/api/mobile/staff/admin/settings', ['site_name' => 'Unihub'])->assertOk()
            ->assertJsonPath('data.values.theme_background_image_url', asset($path));
        $this->assertSame([$path, 'image', 'contain'], [$this->value('theme_background_image'), $this->value('theme_background_type'), $this->value('theme_background_size')]);
    }
}
