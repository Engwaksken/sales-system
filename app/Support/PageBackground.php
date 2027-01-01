<?php

namespace App\Support;

/** Turns the admin's "Page background" settings into CSS values. */
class PageBackground
{
    /** Choices for how large the background image is drawn. */
    public const SIZES = [
        'cover' => 'Fill the screen (crops the edges)',
        'contain' => 'Fit the whole image',
        'stretch' => 'Stretch to the screen',
        'original' => 'Original size',
        'custom' => 'Custom size',
    ];

    /** @return array{image: string, size: string, repeat: string}|null null when a plain colour is used */
    public static function css(array $settings): ?array
    {
        $path = ltrim(trim((string) ($settings['theme_background_image'] ?? '')), '/');
        if (($settings['theme_background_type'] ?? 'color') !== 'image' || $path === '') {
            return null;
        }

        $pixels = fn (string $key): string => ($value = (int) ($settings[$key] ?? 0)) > 0 ? $value.'px' : 'auto';

        return [
            'image' => asset($path),
            'size' => match ($settings['theme_background_size'] ?? 'cover') {
                'contain' => 'contain',
                'stretch' => '100% 100%',
                'original' => 'auto',
                'custom' => $pixels('theme_background_width').' '.$pixels('theme_background_height'),
                default => 'cover',
            },
            'repeat' => ($settings['theme_background_repeat'] ?? '0') == '1' ? 'repeat' : 'no-repeat',
        ];
    }

    /** The same settings for the mobile app, which draws the background itself. */
    public static function forMobile(array $settings): array
    {
        $css = self::css($settings);
        $color = (string) ($settings['theme_background'] ?? '');
        $custom = $css && ($settings['theme_background_size'] ?? '') === 'custom';
        $pixels = fn (string $key): ?int => $custom && (int) ($settings[$key] ?? 0) > 0 ? (int) $settings[$key] : null;

        return [
            // Null while the color is the website's default, so the app keeps its own page color.
            'color' => preg_match('/^#[0-9a-f]{6}$/i', $color) && strtolower($color) !== '#f8fafc' ? $color : null,
            'image_url' => $css['image'] ?? null,
            'size' => $css ? ($settings['theme_background_size'] ?? 'cover') : null,
            'width' => $pixels('theme_background_width'),
            'height' => $pixels('theme_background_height'),
            'repeat' => ($css['repeat'] ?? '') === 'repeat',
        ];
    }
}
