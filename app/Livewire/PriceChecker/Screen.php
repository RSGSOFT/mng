<?php

namespace App\Livewire\PriceChecker;

use App\Enums\Locale;
use App\Models\Item;
use App\Models\PriceCheckerDevice;
use App\Support\PriceChecker\KioskDesign;
use App\Support\PriceChecker\KioskItem;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The price checker screen (Spec 06 section 34): a full-screen page for a 10-inch display with a
 * barcode scanner that types the code and presses Enter. No login; the secret link in the URL is the
 * device's key. Shows the name, picture and sale price of the scanned item and returns to the idle
 * screen by itself.
 */
#[Layout('layouts.price-checker')]
class Screen extends Component
{
    /** Lookups one device may make per minute. */
    private const SCANS_PER_MINUTE = 90;

    #[Locked]
    public string $token = '';

    /** The scanner input. */
    public string $code = '';

    public string $locale = '';

    /** idle | found | missing | off */
    #[Locked]
    public string $state = 'idle';

    #[Locked]
    public ?int $itemId = null;

    #[Locked]
    public string $scanned = '';

    /** Grows with every scan so the result block (and its countdown) restarts. */
    #[Locked]
    public int $scans = 0;

    public function mount(string $token): void
    {
        $device = PriceCheckerDevice::findActiveByToken($token);
        abort_if($device === null, 404);

        $device->markSeen(request()->ip());
        $this->token = $token;
        $this->locale = KioskDesign::current()['locale'];
    }

    /**
     * Enter from the scanner (or the form): look the code up.
     */
    public function lookup(): void
    {
        $code = trim($this->code);
        $this->code = '';

        if ($code === '' || ! $this->deviceIsOn()) {
            return;
        }

        if (RateLimiter::tooManyAttempts($this->limiterKey(), self::SCANS_PER_MINUTE)) {
            return;
        }

        RateLimiter::hit($this->limiterKey(), 60);

        $item = KioskItem::find($code);
        $this->scans++;
        $this->scanned = mb_substr($code, 0, KioskItem::MAX_CODE);
        $this->itemId = $item?->id;
        $this->state = $item === null ? 'missing' : 'found';
    }

    /**
     * Back to the idle screen (the countdown, or a tap).
     */
    public function clear(): void
    {
        if ($this->deviceIsOn()) {
            $this->reset('code', 'itemId', 'scanned');
            $this->state = 'idle';
        }
    }

    /**
     * Called every few minutes: keeps the session alive and tells the device list the screen is on.
     */
    public function heartbeat(): void
    {
        $this->deviceIsOn();
    }

    public function useLocale(string $locale): void
    {
        $this->deviceIsOn();
        $this->locale = (Locale::fromAvailable($locale) ?? Locale::default())->value;
    }

    public function render(): View
    {
        $this->locale = (Locale::fromAvailable($this->locale) ?? Locale::default())->value;
        App::setLocale($this->locale);

        $design = KioskDesign::current();
        // A link that was replaced or switched off shows nothing more, also on a plain re-render.
        $item = $this->state === 'found' && $this->deviceIsOn() ? Item::query()->sellable()->find($this->itemId) : null;

        if ($this->state === 'found' && $item === null) {
            $this->state = 'missing';
        }

        return view('livewire.price-checker.screen', [
            'design' => $design,
            'card' => $item === null ? null : KioskItem::card($item, $this->token, $this->scanned),
        ])->title(__('price_checker.screen.page_title'));
    }

    /**
     * A device that was switched off (or got a new link) stops answering and shows the "off" screen.
     */
    private function deviceIsOn(): bool
    {
        $device = PriceCheckerDevice::findActiveByToken($this->token);

        if ($device === null) {
            $this->reset('code', 'itemId', 'scanned');
            $this->state = 'off';

            return false;
        }

        $device->markSeen(request()->ip());

        return true;
    }

    private function limiterKey(): string
    {
        return 'price-checker|'.PriceCheckerDevice::hashToken($this->token);
    }
}
