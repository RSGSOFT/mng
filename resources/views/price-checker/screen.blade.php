{{--
    The price checker screen itself (Spec 06 section 34), shared by the device page and the preview in
    Settings > Price checker design. All sizes are multiples of --u (1% of the shorter screen side),
    so the same markup fills a 10-inch display and the small preview box.

    $design  App\Support\PriceChecker\KioskDesign design
    $state   idle | found | missing | off
    $card    App\Support\PriceChecker\KioskItem card or null
    $live    true on the device (taps and the countdown call the component), false in the preview
--}}
@php
    $live = $live ?? false;
    $portrait = $portrait ?? false;
    $title = \App\Support\PriceChecker\KioskDesign::title($design, $locale);
@endphp
<div @class(['pc', 'pc--large' => $design['price_size'] === 'large', 'pc--portrait' => $portrait]) style="{{ \App\Support\PriceChecker\KioskDesign::cssVariables($design) }}" lang="{{ $locale }}" data-pc-state="{{ $state }}">
    <header class="pc-top">
        <div class="pc-brand">
            @if ($design['show_logo'])
                <img src="{{ \App\Models\Setting::logoUrl() }}" alt="" class="pc-logo">
            @endif
            <span class="pc-brand-name">{{ __('price_checker.screen.brand') }}</span>
        </div>
        @if ($design['show_languages'] && $state !== 'off')
            <div class="pc-langs" role="group" aria-label="{{ __('price_checker.screen.language') }}">
                @foreach (\App\Enums\Locale::cases() as $language)
                    <button type="button" @if ($live) wire:click="useLocale('{{ $language->value }}')" @endif @class(['pc-lang', 'pc-lang--on' => $language->value === $locale]) aria-pressed="{{ $language->value === $locale ? 'true' : 'false' }}" data-pc-lang="{{ $language->value }}">{{ $language->shortCode() }}</button>
                @endforeach
            </div>
        @endif
    </header>

    <main class="pc-main">
        @if ($state === 'found' && $card !== null)
            <div @class(['pc-result', 'pc-result--plain' => ! $design['show_image'], 'pc-result--link' => $card['link_qr'] !== null]) wire:key="pc-result-{{ $scans ?? 0 }}" @if ($live) wire:click="clear" @endif>
                @if ($design['show_image'] || $card['link_qr'] !== null)
                    <div class="pc-side">
                        @if ($design['show_image'])
                            <div class="pc-photo">
                                @if ($card['image'] !== null)
                                    <img src="{{ $card['image'] }}" alt="">
                                @else
                                    <svg viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8 20 32 8l24 12v24L32 56 8 44V20Z"/><path d="M8 20l24 12 24-12M32 32v24"/></svg>
                                @endif
                            </div>
                        @endif
                        @if ($card['link_qr'] !== null)
                            <div class="pc-link" data-pc-link>
                                <div class="pc-link-code" aria-hidden="true">{{ new \Illuminate\Support\HtmlString($card['link_qr']) }}</div>
                                <p>{{ __('price_checker.screen.link') }}</p>
                            </div>
                        @endif
                    </div>
                @endif
                <div class="pc-info">
                    @if ($design['show_category'] && filled($card['category']))
                        <p class="pc-category">{{ $card['category'] }}</p>
                    @endif
                    <h1 class="pc-name" data-pc-name>{{ $card['name'] }}</h1>
                    @if (($design['show_sku'] && $card['sku'] !== null) || ($design['show_barcode'] && $card['barcode'] !== null))
                        <p class="pc-codes">
                            @if ($design['show_sku'] && $card['sku'] !== null)
                                <span>{{ __('price_checker.screen.sku') }} <b>{{ $card['sku'] }}</b></span>
                            @endif
                            @if ($design['show_barcode'] && $card['barcode'] !== null)
                                <span>{{ __('price_checker.screen.barcode') }} <b>{{ $card['barcode'] }}</b></span>
                            @endif
                        </p>
                    @endif

                    <div class="pc-price-block">
                        @if ($card['price'] !== null)
                            <p class="pc-price-label">{{ __('price_checker.screen.price') }}</p>
                            <p class="pc-price" data-pc-price>
                                <span class="pc-price-whole">{{ $card['price']['whole'] }}</span>@if ($card['price']['fraction'] !== null)<span class="pc-price-fraction">.{{ $card['price']['fraction'] }}</span>@endif
                                <span class="pc-price-currency">{{ __('price_checker.currency.'.$card['price']['currency']) === 'price_checker.currency.'.$card['price']['currency'] ? $card['price']['currency'] : __('price_checker.currency.'.$card['price']['currency']) }}</span>
                            </p>
                            <p class="pc-price-note">
                                @if (filled($card['unit']))
                                    <span>{{ __('price_checker.screen.per_unit', ['unit' => $card['unit']]) }}</span>
                                @endif
                                @if ($design['show_vat'] && $card['vat'] !== null)
                                    <span>{{ __('price_checker.screen.vat_'.$card['vat']) }}</span>
                                @endif
                            </p>
                        @else
                            <p class="pc-price-ask" data-pc-no-price>{{ __('price_checker.screen.no_price') }}</p>
                        @endif
                    </div>
                </div>
            </div>
        @elseif ($state === 'missing')
            <div class="pc-message" wire:key="pc-missing-{{ $scans ?? 0 }}" @if ($live) wire:click="clear" @endif data-pc-missing>
                <svg class="pc-message-icon" viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" aria-hidden="true"><circle cx="32" cy="32" r="26"/><path d="M32 19v17M32 44.5v.5"/></svg>
                <h1 class="pc-title">{{ __('price_checker.screen.missing_title') }}</h1>
                <p class="pc-hint">{{ __('price_checker.screen.missing_hint') }}</p>
                @if (filled($scanned ?? ''))
                    <p class="pc-scanned">{{ $scanned }}</p>
                @endif
            </div>
        @elseif ($state === 'off')
            <div class="pc-message" data-pc-off>
                <svg class="pc-message-icon" viewBox="0 0 64 64" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" aria-hidden="true"><path d="M32 8v22"/><path d="M19 15a22 22 0 1 0 26 0"/></svg>
                <h1 class="pc-title">{{ __('price_checker.screen.off_title') }}</h1>
                <p class="pc-hint">{{ __('price_checker.screen.off_hint') }}</p>
            </div>
        @else
            <div class="pc-message" data-pc-idle>
                <div class="pc-scan-art" aria-hidden="true">
                    <svg viewBox="0 0 120 80" preserveAspectRatio="none"><path fill="currentColor" d="M4 6h4v68H4zM12 6h2v68h-2zM18 6h6v68h-6zM28 6h2v68h-2zM34 6h4v68h-4zM42 6h2v68h-2zM48 6h2v68h-2zM54 6h6v68h-6zM64 6h2v68h-2zM70 6h4v68h-4zM78 6h2v68h-2zM84 6h6v68h-6zM94 6h2v68h-2zM100 6h4v68h-4zM108 6h2v68h-2zM112 6h4v68h-4z"/></svg>
                    <i class="pc-scan-line"></i>
                </div>
                <h1 class="pc-title">{{ $title }}</h1>
                <p class="pc-hint">{{ __('price_checker.screen.idle_hint') }}</p>
            </div>
        @endif
    </main>

    <footer class="pc-foot">
        @if ($state === 'found' || $state === 'missing')
            <p>{{ __('price_checker.screen.next') }}</p>
            <div class="pc-timer" wire:key="pc-timer-{{ $scans ?? 0 }}" @if ($live) wire:poll.{{ $design['reset_seconds'] }}s="clear" @endif><i></i></div>
        @elseif ($state === 'idle')
            <p>{{ __('price_checker.screen.idle_foot') }}</p>
        @endif
    </footer>
</div>
