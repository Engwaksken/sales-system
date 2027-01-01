<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Setting;
use App\Support\PageBackground;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public const DEFAULTS = [
        // General
        'site_name' => 'Kemmytech Sales',
        'currency' => 'UGX',
        'timezone' => 'Africa/Kampala',
        'default_branch_id' => '',

        // Branding
        'system_logo' => '',
        'system_favicon' => '',
        'theme_primary' => '#0f766e',
        'theme_secondary' => '#0ea5e9',
        'theme_accent' => '#f59e0b',
        'theme_sidebar' => '#0f172a',
        'theme_sidebar_text' => '#e2e8f0',
        'theme_background' => '#f8fafc',
        'theme_background_type' => 'color',
        'theme_background_image' => '',
        'theme_background_size' => 'cover',
        'theme_background_width' => '',
        'theme_background_height' => '',
        'theme_background_repeat' => '0',
        'theme_surface' => '#ffffff',

        // Typography
        'font_family' => 'Lato',
        'font_size' => '14',

        // Business
        'business_email' => '',
        'business_phone' => '',
        'business_address' => '',

        // Sales
        'tax_rate' => '18',
        'invoice_prefix' => 'INV-',
        'order_prefix' => 'ORD-',
        'low_stock_threshold' => '5',
        'receipt_footer_note' => 'Thank you for your business!',

        // Storefront
        'enable_guest_checkout' => '1',
        'enable_mobile_money' => '1',

        // Accessibility
        'accessibility_widget_enabled' => '1',
    ];

    public function index(): View
    {
        $stored = Setting::query()
            ->pluck('setting_value', 'setting_key')
            ->toArray();

        $settings = array_merge(self::DEFAULTS, $stored);

        return view('settings.index', [
            'settings' => $settings,
            'branch_options' => Branch::query()->orderBy('name')->get(),
            'accounting_integrations' => $this->accountingIntegrations(),
            'font_options' => [
                'Lato' => 'Lato',
                'Inter' => 'Inter',
                'Poppins' => 'Poppins',
                'Open Sans' => 'Open Sans',
                'Roboto' => 'Roboto',
                'Nunito' => 'Nunito',
                'Montserrat' => 'Montserrat',
                'Outfit' => 'Outfit',
                'Arial' => 'Arial',
                'Georgia' => 'Georgia',
            ],
        ]);
    }

    /** Accounting software links, shown only to the super admin (see AccountingIntegrationsController). */
    private function accountingIntegrations(): ?\Illuminate\Support\Collection
    {
        if (auth()->user()?->role !== 'admin') {
            return null;
        }

        try {
            return \App\Models\AccountingIntegration::query()->get()->keyBy('provider');
        } catch (\Throwable) {
            return collect();
        }
    }

    public function update(Request $request): RedirectResponse
    {
        $this->save($request);

        return redirect()
            ->route('settings.index')
            ->with('status', 'System settings updated successfully.');
    }

    /** The settings form's rules; the mobile app's Settings screen uses the same ones. */
    public static function rules(): array
    {
        return [
            'site_name' => ['required', 'string', 'max:100'],
            'currency' => ['required', 'string', 'max:10'],
            'timezone' => ['required', 'timezone'],
            'default_branch_id' => ['nullable', 'integer', 'exists:branches,id'],

            'system_logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:3072'],
            'system_favicon' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp,ico', 'max:1024'],

            'theme_primary' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'theme_secondary' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'theme_accent' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'theme_sidebar' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'theme_sidebar_text' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'theme_background' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'theme_background_type' => ['sometimes', 'required', Rule::in(['color', 'image'])],
            'theme_background_image' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'theme_background_size' => ['sometimes', 'required', Rule::in(array_keys(PageBackground::SIZES))],
            'theme_background_width' => ['nullable', 'required_if:theme_background_size,custom', 'integer', 'min:20', 'max:5000'],
            'theme_background_height' => ['nullable', 'integer', 'min:20', 'max:5000'],
            'theme_background_repeat' => ['sometimes', 'boolean'],
            'theme_surface' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],

            'font_family' => [
                'required',
                Rule::in([
                    'Lato', 'Inter', 'Poppins', 'Open Sans', 'Roboto',
                    'Nunito', 'Montserrat', 'Outfit', 'Arial', 'Georgia',
                ]),
            ],
            'font_size' => ['required', 'integer', 'min:12', 'max:20'],

            'business_email' => ['nullable', 'email', 'max:150'],
            'business_phone' => ['nullable', 'string', 'max:50'],
            'business_address' => ['nullable', 'string', 'max:1000'],

            'tax_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'invoice_prefix' => ['required', 'string', 'max:20'],
            'order_prefix' => ['required', 'string', 'max:20'],
            'low_stock_threshold' => ['required', 'integer', 'min:0', 'max:1000000'],
            'receipt_footer_note' => ['nullable', 'string', 'max:1000'],

            'enable_guest_checkout' => ['nullable', 'boolean'],
            'enable_mobile_money' => ['nullable', 'boolean'],
            'accessibility_widget_enabled' => ['nullable', 'boolean'],
        ];
    }

    /** Validates and stores the settings (website form and mobile app). */
    public function save(Request $request): array
    {
        $stored = Setting::query()
            ->pluck('setting_value', 'setting_key')
            ->toArray();

        $validated = Validator::make($request->all(), self::rules(), [
            'theme_background_image.max' => 'The background image must be 2 MB or smaller.',
            'theme_background_image.uploaded' => 'The background image could not be uploaded. Use an image of 2 MB or smaller.',
            'theme_background_width.required_if' => 'Enter a width for the custom background size.',
            'theme_primary.regex' => 'Primary theme color must be a valid HEX color, for example #0f766e.',
            'theme_secondary.regex' => 'Secondary theme color must be a valid HEX color.',
            'theme_accent.regex' => 'Accent theme color must be a valid HEX color.',
        ])->after(function ($validator) use ($request, $stored): void {
            if ($request->input('theme_background_type') === 'image'
                && ! $request->hasFile('theme_background_image')
                && blank($stored['theme_background_image'] ?? null)
                && ! $validator->errors()->has('theme_background_image')) {
                $validator->errors()->add('theme_background_image', 'Choose a background image, or use a color instead.');
            }
        })->validate();

        if ($request->hasFile('system_logo')) {
            $validated['system_logo'] = $this->storeBrandAsset(
                $request->file('system_logo'),
                $stored['system_logo'] ?? null,
                'logo'
            );
        } else {
            unset($validated['system_logo']);
        }

        if ($request->hasFile('system_favicon')) {
            $validated['system_favicon'] = $this->storeBrandAsset(
                $request->file('system_favicon'),
                $stored['system_favicon'] ?? null,
                'favicon'
            );
        } else {
            unset($validated['system_favicon']);
        }

        // Kept when switching back to a color, so the image can be used again later.
        if ($request->hasFile('theme_background_image')) {
            $validated['theme_background_image'] = $this->storeBrandAsset(
                $request->file('theme_background_image'),
                $stored['theme_background_image'] ?? null,
                'background'
            );
        } else {
            unset($validated['theme_background_image']);
        }

        $validated['enable_guest_checkout'] = $request->boolean('enable_guest_checkout') ? '1' : '0';
        $validated['enable_mobile_money'] = $request->boolean('enable_mobile_money') ? '1' : '0';
        $validated['accessibility_widget_enabled'] = $request->boolean('accessibility_widget_enabled') ? '1' : '0';

        foreach ($validated as $key => $value) {
            Setting::query()->updateOrCreate(
                ['setting_key' => $key],
                ['setting_value' => (string) ($value ?? '')]
            );
        }

        Cache::forget('app.site_settings');
        Cache::forget('app.document_branding');
        \App\Support\Brand::flush();

        return array_merge(self::DEFAULTS, Setting::query()->pluck('setting_value', 'setting_key')->toArray());
    }

    private function storeBrandAsset($file, ?string $oldPath, string $prefix): string
    {
        $directory = public_path('uploads/settings');

        if (!File::isDirectory($directory)) {
            File::makeDirectory($directory, 0755, true);
        }

        if ($oldPath && str_starts_with($oldPath, 'uploads/settings/')) {
            $absoluteOldPath = public_path($oldPath);
            if (File::isFile($absoluteOldPath)) {
                File::delete($absoluteOldPath);
            }
        }

        $extension = strtolower($file->getClientOriginalExtension());
        $filename = $prefix . '-' . now()->format('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.' . $extension;
        $file->move($directory, $filename);

        return 'uploads/settings/' . $filename;
    }
}
