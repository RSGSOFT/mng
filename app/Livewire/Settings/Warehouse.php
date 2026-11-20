<?php

namespace App\Livewire\Settings;

use App\Models\Setting;
use App\Support\BusinessSettings;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Settings > Warehouse: switches for the warehouse rules (Spec 06 section 21), such as creating
 * serial numbers at packing (BR-SN.6a). Admins only. Stored as `settings` rows that override the
 * config defaults (App\Support\BusinessSettings).
 */
#[Layout('layouts.app')]
class Warehouse extends Component
{
    public const BOOLEANS = ['serials.register_at_packing'];

    /** @var array<string, bool> setting key with "." replaced by "__" => on */
    public array $switches = [];

    public function mount(): void
    {
        $this->authorize('manage', Setting::class);

        foreach (self::BOOLEANS as $key) {
            $this->switches[str_replace('.', '__', $key)] = BusinessSettings::bool($key);
        }
    }

    public function save(): void
    {
        $this->authorize('manage', Setting::class);

        $this->validate(['switches.*' => ['boolean']]);

        $rows = [];

        foreach (self::BOOLEANS as $key) {
            $rows[$key] = ! empty($this->switches[str_replace('.', '__', $key)]) ? '1' : '0';
        }

        Setting::putMany($rows, auth()->user());
        session()->flash('status', __('settings.warehouse.saved'));
    }

    public function render(): View
    {
        return view('livewire.settings.warehouse')->title(__('settings.warehouse.title'));
    }
}
