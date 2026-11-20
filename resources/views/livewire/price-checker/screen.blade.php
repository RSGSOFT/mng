<div x-data="priceCheckerScreen" data-price-checker="{{ $state }}">
    @include('price-checker.screen', [
        'design' => $design,
        'state' => $state,
        'card' => $card,
        'scanned' => $scanned,
        'locale' => $locale,
        'scans' => $scans,
        'live' => true,
    ])

    @if ($state !== 'off')
        {{-- The scanner types into this field and presses Enter; the script keeps it focused. --}}
        <form wire:submit="lookup" class="pc-scan-form" novalidate>
            <label for="pc-scan" class="sr-only">{{ __('price_checker.screen.scan_field') }}</label>
            <input wire:model="code" x-ref="scan" id="pc-scan" type="text" inputmode="none" autocomplete="off" autocapitalize="off" spellcheck="false" maxlength="{{ \App\Support\PriceChecker\KioskItem::MAX_CODE }}" autofocus data-scan-input>
        </form>

        <div wire:poll.240s="heartbeat" hidden></div>
    @endif
</div>
