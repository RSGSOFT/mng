<div class="space-y-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <p class="text-sm text-muted">{{ __('price_checker.design.intro') }}</p>
        <a href="{{ route('settings.price-checkers') }}" wire:navigate class="btn btn-secondary shrink-0">{{ __('price_checker.devices.title') }}</a>
    </div>

    <x-flash />

    <div class="grid gap-6 xl:grid-cols-[minmax(0,26rem)_minmax(0,1fr)]">
        <form wire:submit="save" class="card space-y-6 p-5" novalidate>
            <fieldset>
                <legend class="form-label">{{ __('price_checker.design.presets') }}</legend>
                <div class="flex flex-wrap gap-2">
                    @foreach (\App\Support\PriceChecker\KioskDesign::PRESETS as $preset => $colors)
                        <button type="button" wire:key="pc-preset-{{ $preset }}" wire:click="applyPreset('{{ $preset }}')" class="btn btn-secondary btn-sm" data-preset="{{ $preset }}">
                            <span class="flex -space-x-1" aria-hidden="true">
                                @foreach (['background', 'panel', 'accent'] as $swatch)
                                    <span class="size-4 rounded-full border border-line-strong" style="background-color: {{ $colors[$swatch] }}"></span>
                                @endforeach
                            </span>
                            {{ __('price_checker.design.preset_'.$preset) }}
                        </button>
                    @endforeach
                </div>
            </fieldset>

            <fieldset class="space-y-3">
                <legend class="form-label">{{ __('price_checker.design.colors_title') }}</legend>
                @foreach (\App\Support\PriceChecker\KioskDesign::COLORS as $color)
                    <div wire:key="pc-color-{{ $color }}">
                        <label for="pc-hex-{{ $color }}" class="text-sm text-ink">{{ __('price_checker.design.colors.'.$color) }}</label>
                        <div class="mt-1 flex items-center gap-3">
                            <input type="color" wire:model.live="design.{{ $color }}" class="h-10 w-14 shrink-0 cursor-pointer rounded-md border border-line-strong bg-surface p-1" aria-label="{{ __('price_checker.design.colors.'.$color) }}">
                            <input id="pc-hex-{{ $color }}" type="text" wire:model.live.debounce.400ms="design.{{ $color }}" maxlength="7" spellcheck="false" autocomplete="off" class="form-input font-mono uppercase">
                        </div>
                        @error('design.'.$color) <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                @endforeach
                @error('contrast') <p class="form-error" role="alert">{{ $message }}</p> @enderror
            </fieldset>

            <fieldset>
                <legend class="form-label">{{ __('price_checker.design.show_title') }}</legend>
                <div class="grid gap-2 sm:grid-cols-2">
                    @foreach (\App\Support\PriceChecker\KioskDesign::TOGGLES as $toggle)
                        <label wire:key="pc-toggle-{{ $toggle }}" class="flex items-center gap-2 text-sm text-ink">
                            <input type="checkbox" wire:model.live="design.{{ $toggle }}" class="size-4 accent-brand-600"> {{ __('price_checker.design.toggles.'.$toggle) }}
                        </label>
                    @endforeach
                </div>
                <p class="mt-2 text-xs text-muted">{{ __('price_checker.design.stock_help') }}</p>
            </fieldset>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="pc-price-size" class="form-label">{{ __('price_checker.design.price_size') }}</label>
                    <select wire:model.live="design.price_size" id="pc-price-size" class="form-input">
                        @foreach (\App\Support\PriceChecker\KioskDesign::PRICE_SIZES as $size)
                            <option value="{{ $size }}">{{ __('price_checker.design.price_size_'.$size) }}</option>
                        @endforeach
                    </select>
                    @error('design.price_size') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="pc-reset" class="form-label">{{ __('price_checker.design.reset_seconds') }}</label>
                    <input wire:model="design.reset_seconds" id="pc-reset" type="number" inputmode="numeric" min="{{ \App\Support\PriceChecker\KioskDesign::MIN_RESET_SECONDS }}" max="{{ \App\Support\PriceChecker\KioskDesign::MAX_RESET_SECONDS }}" class="form-input">
                    @error('design.reset_seconds') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div class="sm:col-span-2">
                    <label for="pc-locale" class="form-label">{{ __('price_checker.design.locale') }}</label>
                    <select wire:model="design.locale" id="pc-locale" class="form-input">
                        @foreach ($locales as $language)
                            <option value="{{ $language->value }}">{{ $language->label() }}</option>
                        @endforeach
                    </select>
                    <p class="mt-1 text-xs text-muted">{{ __('price_checker.design.locale_help') }}</p>
                    @error('design.locale') <p class="form-error">{{ $message }}</p> @enderror
                </div>
            </div>

            <fieldset class="space-y-3">
                <legend class="form-label">{{ __('price_checker.design.idle_title') }}</legend>
                <p class="text-xs text-muted">{{ __('price_checker.design.idle_title_help') }}</p>
                @foreach ($locales as $language)
                    <div wire:key="pc-title-{{ $language->value }}">
                        <label for="pc-title-{{ $language->value }}" class="text-sm text-ink">{{ $language->label() }}</label>
                        <input wire:model.live.debounce.400ms="design.title_{{ $language->value }}" id="pc-title-{{ $language->value }}" type="text" maxlength="{{ \App\Support\PriceChecker\KioskDesign::TITLE_MAX }}" class="form-input mt-1" placeholder="{{ __('price_checker.screen.title', [], $language->value) }}">
                        @error('design.title_'.$language->value) <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                @endforeach
            </fieldset>

            <div class="flex flex-wrap justify-end gap-2 border-t border-line pt-4">
                <button type="button" wire:click="restoreDefaults" class="btn btn-secondary">{{ __('price_checker.design.restore') }}</button>
                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">{{ __('common.save') }}</button>
            </div>
        </form>

        <section class="space-y-3" aria-labelledby="pc-preview-heading">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 id="pc-preview-heading" class="text-base font-semibold text-ink">{{ __('price_checker.design.preview') }}</h2>
                <div class="flex flex-wrap gap-2">
                    @foreach (['idle', 'found', 'missing'] as $option)
                        <button type="button" wire:click="showState('{{ $option }}')" @class(['btn btn-sm', 'btn-primary' => $previewState === $option, 'btn-secondary' => $previewState !== $option]) aria-pressed="{{ $previewState === $option ? 'true' : 'false' }}">{{ __('price_checker.design.preview_'.$option) }}</button>
                    @endforeach
                    <button type="button" wire:click="$toggle('previewPortrait')" class="btn btn-secondary btn-sm" aria-pressed="{{ $previewPortrait ? 'true' : 'false' }}">{{ __($previewPortrait ? 'price_checker.design.preview_landscape' : 'price_checker.design.preview_portrait') }}</button>
                    @foreach ($locales as $language)
                        <button type="button" wire:click="showLocale('{{ $language->value }}')" @class(['btn btn-sm', 'btn-primary' => $previewLocale === $language->value, 'btn-secondary' => $previewLocale !== $language->value]) aria-pressed="{{ $previewLocale === $language->value ? 'true' : 'false' }}">{{ $language->shortCode() }}</button>
                    @endforeach
                </div>
            </div>

            {{-- 16:10, the proportions of a 10-inch 1280 × 800 display; upright it is 10:16. --}}
            <div class="rounded-xl bg-neutral-900 p-3 shadow-sm {{ $previewPortrait ? 'mx-auto max-w-sm' : '' }}">
                <div class="pc-preview rounded-md" style="aspect-ratio: {{ $previewPortrait ? '10 / 16' : '16 / 10' }}" wire:key="pc-preview-{{ $previewPortrait ? 'p' : 'l' }}-{{ $previewState }}-{{ $previewLocale }}" data-preview="{{ $previewState }}">
                    @php($interfaceLocale = app()->getLocale())
                    @php(app()->setLocale($previewLocale))
                    @include('price-checker.screen', [
                        'design' => $this->preview,
                        'state' => $previewState,
                        'card' => $previewState === 'found' ? \App\Support\PriceChecker\KioskItem::sample() : null,
                        'scanned' => '4780012345678',
                        'locale' => $previewLocale,
                        'scans' => 0,
                        'live' => false,
                        'portrait' => $previewPortrait,
                    ])
                    @php(app()->setLocale($interfaceLocale))
                </div>
            </div>
            <p class="text-xs text-muted">{{ __('price_checker.design.preview_help') }}</p>
        </section>
    </div>
</div>
