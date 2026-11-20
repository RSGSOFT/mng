<?php

namespace App\Livewire\Settings;

use App\Enums\Locale;
use App\Support\PriceChecker\KioskDesign;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Settings > Price checker design (Spec 06 section 34): colours, shown fields, texts and timing of
 * the price checker screen, with a live preview in the proportions of a 10-inch display (16:10,
 * lying or upright). One design for all devices; screens pick it up on their next scan.
 */
#[Layout('layouts.app')]
class PriceCheckerDesign extends Component
{
    /** @var array<string, mixed> KioskDesign design as form values */
    public array $design = [];

    /** Preview only: idle | found | missing */
    public string $previewState = 'found';

    /** Preview only: the display stands upright. */
    public bool $previewPortrait = false;

    /** Preview only: the language shown. */
    public string $previewLocale = '';

    public function mount(): void
    {
        $this->authorize('managePriceCheckers');

        $this->design = KioskDesign::current();
        $this->previewLocale = $this->design['locale'];
    }

    /**
     * The design the preview draws: what is typed so far, with invalid values replaced by defaults.
     *
     * @return array<string, mixed>
     */
    #[Computed]
    public function preview(): array
    {
        return KioskDesign::sanitize($this->design);
    }

    public function applyPreset(string $preset): void
    {
        $this->authorize('managePriceCheckers');

        if (isset(KioskDesign::PRESETS[$preset])) {
            $this->design = [...$this->design, ...KioskDesign::PRESETS[$preset]];
            $this->resetValidation();
        }
    }

    public function showState(string $state): void
    {
        $this->previewState = in_array($state, ['idle', 'found', 'missing'], true) ? $state : 'found';
    }

    public function showLocale(string $locale): void
    {
        $this->previewLocale = (Locale::fromAvailable($locale) ?? Locale::default())->value;
    }

    public function save(): void
    {
        $this->authorize('managePriceCheckers');

        foreach (KioskDesign::COLORS as $color) {
            $this->design[$color] = strtolower(trim((string) ($this->design[$color] ?? '')));
        }

        $rules = [
            'design.price_size' => ['required', Rule::in(KioskDesign::PRICE_SIZES)],
            'design.reset_seconds' => ['required', 'integer', 'min:'.KioskDesign::MIN_RESET_SECONDS, 'max:'.KioskDesign::MAX_RESET_SECONDS],
            'design.locale' => ['required', Rule::in(array_map(fn (Locale $locale): string => $locale->value, Locale::cases()))],
        ];
        $attributes = [
            'design.price_size' => __('price_checker.design.price_size'),
            'design.reset_seconds' => __('price_checker.design.reset_seconds'),
            'design.locale' => __('price_checker.design.locale'),
        ];

        foreach (KioskDesign::COLORS as $color) {
            $rules['design.'.$color] = ['required', 'string', 'regex:/^#[0-9a-f]{6}$/'];
            $attributes['design.'.$color] = __('price_checker.design.colors.'.$color);
        }

        foreach (KioskDesign::TOGGLES as $toggle) {
            $rules['design.'.$toggle] = ['boolean'];
        }

        foreach (Locale::cases() as $locale) {
            $rules['design.title_'.$locale->value] = ['nullable', 'string', 'max:'.KioskDesign::TITLE_MAX];
            $attributes['design.title_'.$locale->value] = __('price_checker.design.idle_title').' ('.$locale->label().')';
        }

        $this->validate($rules, ['design.*.regex' => __('price_checker.design.hex_invalid')], $attributes);

        if ($this->unreadable() !== []) {
            $this->addError('contrast', __('price_checker.design.contrast_error'));

            return;
        }

        KioskDesign::save($this->design, auth()->user());
        $this->design = KioskDesign::current();
        unset($this->preview);
        session()->flash('status', __('price_checker.design.saved'));
    }

    public function restoreDefaults(): void
    {
        $this->authorize('managePriceCheckers');

        $this->design = KioskDesign::defaults();
        $this->resetValidation();
        unset($this->preview);
    }

    public function render(): View
    {
        return view('livewire.settings.price-checker-design', [
            'locales' => Locale::cases(),
        ])->title(__('price_checker.design.title'));
    }

    /**
     * Colour pairs a customer could not read (text on background, price on panel): contrast below 3:1.
     *
     * @return list<string>
     */
    private function unreadable(): array
    {
        $design = KioskDesign::sanitize($this->design);
        $failed = [];

        foreach ([['text', 'background'], ['price', 'panel']] as [$foreground, $background]) {
            if ($this->contrast($design[$foreground], $design[$background]) < 3.0) {
                $failed[] = $foreground;
            }
        }

        return $failed;
    }

    private function contrast(string $first, string $second): float
    {
        $luminance = function (string $hex): float {
            $channels = array_map(function (string $pair): float {
                $value = hexdec($pair) / 255;

                return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
            }, str_split(ltrim($hex, '#'), 2));

            return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
        };

        $lighter = max($luminance($first), $luminance($second));
        $darker = min($luminance($first), $luminance($second));

        return ($lighter + 0.05) / ($darker + 0.05);
    }
}
