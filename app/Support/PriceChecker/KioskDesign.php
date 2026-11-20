<?php

namespace App\Support\PriceChecker;

use App\Enums\Locale;
use App\Models\Setting;
use App\Models\User;

/**
 * Look of the price checker screen (Spec 06 section 34), stored as application settings
 * (`price_checker.*`) and shared by every device: colours, what is shown about an item, the idle
 * text per language, the language the screen starts in and how long a result stays on screen.
 *
 * @phpstan-type Design array{
 *     background: string, panel: string, text: string, price: string, accent: string,
 *     show_logo: bool, show_image: bool, show_category: bool, show_sku: bool, show_barcode: bool,
 *     show_stock: bool, show_vat: bool, show_languages: bool,
 *     price_size: string, reset_seconds: int, locale: string,
 *     title_uz: string, title_ru: string, title_en: string
 * }
 */
final class KioskDesign
{
    public const PREFIX = 'price_checker.';

    /** @var list<string> */
    public const COLORS = ['background', 'panel', 'text', 'price', 'accent'];

    /** @var list<string> */
    public const TOGGLES = ['show_logo', 'show_image', 'show_category', 'show_sku', 'show_barcode', 'show_stock', 'show_vat', 'show_languages'];

    /** @var list<string> */
    public const PRICE_SIZES = ['normal', 'large'];

    public const MIN_RESET_SECONDS = 5;

    public const MAX_RESET_SECONDS = 120;

    public const TITLE_MAX = 80;

    private const HEX_PATTERN = '/^#[0-9a-f]{6}$/';

    /**
     * Ready-made colour sets in the brand red, black and white.
     *
     * @var array<string, array<string, string>>
     */
    public const PRESETS = [
        'light' => ['background' => '#eef0f3', 'panel' => '#ffffff', 'text' => '#1f2937', 'price' => '#c4142a', 'accent' => '#e51932'],
        'dark' => ['background' => '#0f1115', 'panel' => '#1b1e25', 'text' => '#ffffff', 'price' => '#ffffff', 'accent' => '#e51932'],
        'red' => ['background' => '#c4142a', 'panel' => '#ffffff', 'text' => '#ffffff', 'price' => '#c4142a', 'accent' => '#1f2937'],
    ];

    /**
     * @return Design
     */
    public static function defaults(): array
    {
        return [
            ...self::PRESETS['light'],
            'show_logo' => true,
            'show_image' => true,
            'show_category' => true,
            'show_sku' => true,
            'show_barcode' => false,
            'show_stock' => false,
            'show_vat' => true,
            'show_languages' => true,
            'price_size' => 'normal',
            'reset_seconds' => 15,
            'locale' => Locale::default()->value,
            'title_uz' => '',
            'title_ru' => '',
            'title_en' => '',
        ];
    }

    /**
     * The saved design, with defaults for anything missing or no longer valid.
     *
     * @return Design
     */
    public static function current(): array
    {
        $stored = [];

        foreach (array_keys(self::defaults()) as $key) {
            $value = Setting::get(self::PREFIX.$key);

            if ($value !== null) {
                $stored[$key] = $value;
            }
        }

        return self::sanitize($stored);
    }

    /**
     * Any input (form values or stored strings) as a complete, valid design.
     *
     * @param  array<string, mixed>  $input
     * @return Design
     */
    public static function sanitize(array $input): array
    {
        $design = self::defaults();

        foreach (self::COLORS as $color) {
            $value = strtolower(trim((string) ($input[$color] ?? '')));

            if (preg_match(self::HEX_PATTERN, $value) === 1) {
                $design[$color] = $value;
            }
        }

        foreach (self::TOGGLES as $toggle) {
            if (array_key_exists($toggle, $input)) {
                $design[$toggle] = filter_var($input[$toggle], FILTER_VALIDATE_BOOL);
            }
        }

        if (in_array($input['price_size'] ?? null, self::PRICE_SIZES, true)) {
            $design['price_size'] = $input['price_size'];
        }

        if (is_numeric($input['reset_seconds'] ?? null)) {
            $design['reset_seconds'] = max(self::MIN_RESET_SECONDS, min(self::MAX_RESET_SECONDS, (int) $input['reset_seconds']));
        }

        $design['locale'] = (Locale::fromAvailable((string) ($input['locale'] ?? '')) ?? Locale::default())->value;

        foreach (Locale::cases() as $locale) {
            $design['title_'.$locale->value] = mb_substr(trim((string) ($input['title_'.$locale->value] ?? '')), 0, self::TITLE_MAX);
        }

        return $design;
    }

    /**
     * @param  array<string, mixed>  $design
     */
    public static function save(array $design, ?User $user = null): void
    {
        $values = [];

        foreach (self::sanitize($design) as $key => $value) {
            $values[self::PREFIX.$key] = is_bool($value) ? ($value ? '1' : '0') : (string) $value;
        }

        Setting::putMany($values, $user);
    }

    /**
     * Inline CSS custom properties for the screen root (values are sanitized hex colours and integers).
     *
     * @param  Design  $design
     */
    public static function cssVariables(array $design): string
    {
        return sprintf(
            '--pc-bg:%s;--pc-panel:%s;--pc-text:%s;--pc-price:%s;--pc-accent:%s;--pc-panel-text:%s;--pc-accent-text:%s;--pc-reset:%ds',
            $design['background'],
            $design['panel'],
            $design['text'],
            $design['price'],
            $design['accent'],
            self::readableOn($design['panel']),
            self::readableOn($design['accent']),
            $design['reset_seconds'],
        );
    }

    /**
     * The idle headline in a language: the custom text, else the built-in one.
     *
     * @param  Design  $design
     */
    public static function title(array $design, string $locale): string
    {
        $custom = $design['title_'.$locale] ?? '';

        return $custom !== '' ? $custom : __('price_checker.screen.title', [], $locale);
    }

    /**
     * Dark or white text, whichever reads better on a colour (WCAG relative luminance).
     */
    public static function readableOn(string $hex): string
    {
        $channels = array_map(function (string $pair): float {
            $value = hexdec($pair) / 255;

            return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, str_split(ltrim($hex, '#'), 2));

        $luminance = 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];

        return $luminance > 0.36 ? '#1f2937' : '#ffffff';
    }
}
