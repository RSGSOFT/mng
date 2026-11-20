<?php

namespace App\Livewire\Settings;

use App\Models\PriceCheckerDevice;
use App\Support\Labels\QrCode;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Settings > Price checkers (Spec 06 section 34): the list of price checker screens. Each device has
 * a secret link shown as a QR code; scanning it with the device (or typing the link into its
 * browser) activates the screen. A new QR code or switching the device off stops the old link.
 */
#[Layout('layouts.app')]
class PriceCheckerDevices extends Component
{
    public bool $creating = false;

    public string $name = '';

    public string $location = '';

    /** The device whose QR code is open. */
    public ?int $showing = null;

    public function mount(): void
    {
        $this->authorize('managePriceCheckers');
    }

    /**
     * @return Collection<int, PriceCheckerDevice>
     */
    #[Computed]
    public function devices(): Collection
    {
        return PriceCheckerDevice::query()->orderBy('name')->orderBy('id')->get();
    }

    /**
     * The open device with its link and QR code.
     *
     * @return array{device: PriceCheckerDevice, url: string, qr: string|null}|null
     */
    #[Computed]
    public function activation(): ?array
    {
        $device = $this->showing === null ? null : $this->devices->firstWhere('id', $this->showing);

        if ($device === null || ! $device->is_active) {
            return null;
        }

        $url = $device->url();

        return ['device' => $device, 'url' => $url, 'qr' => QrCode::svg($url)];
    }

    public function create(): void
    {
        $this->authorize('managePriceCheckers');
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'location' => ['nullable', 'string', 'max:150'],
        ], [], [
            'name' => __('price_checker.devices.name'),
            'location' => __('price_checker.devices.location'),
        ]);

        $device = PriceCheckerDevice::query()->create([
            'name' => trim($validated['name']),
            'location' => filled($validated['location'] ?? null) ? trim((string) $validated['location']) : null,
            'is_active' => true,
            'created_by' => auth()->id(),
        ]);

        $this->reset('name', 'location', 'creating');
        $this->refresh($device->id);
        session()->flash('status', __('price_checker.devices.created'));
    }

    public function show(int $deviceId): void
    {
        $this->authorize('managePriceCheckers');
        $this->showing = $this->showing === $deviceId ? null : $deviceId;
    }

    /**
     * New secret link: the old QR code and the screen that used it stop working at once.
     */
    public function renew(int $deviceId): void
    {
        $this->authorize('managePriceCheckers');
        $device = PriceCheckerDevice::query()->findOrFail($deviceId);
        $device->issueToken();

        $this->refresh($device->is_active ? $device->id : null);
        session()->flash('status', __('price_checker.devices.renewed'));
    }

    public function toggle(int $deviceId): void
    {
        $this->authorize('managePriceCheckers');
        $device = PriceCheckerDevice::query()->findOrFail($deviceId);
        $device->forceFill(['is_active' => ! $device->is_active])->save();

        $this->refresh($device->is_active ? $this->showing : null);
        session()->flash('status', __($device->is_active ? 'price_checker.devices.switched_on' : 'price_checker.devices.switched_off'));
    }

    public function delete(int $deviceId): void
    {
        $this->authorize('managePriceCheckers');
        PriceCheckerDevice::query()->whereKey($deviceId)->delete();

        $this->refresh($this->showing === $deviceId ? null : $this->showing);
        session()->flash('status', __('price_checker.devices.deleted'));
    }

    public function render(): View
    {
        return view('livewire.settings.price-checker-devices')->title(__('price_checker.devices.title'));
    }

    private function refresh(?int $showing): void
    {
        $this->showing = $showing;
        unset($this->devices, $this->activation);
    }
}
