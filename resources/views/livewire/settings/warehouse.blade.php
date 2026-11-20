<div class="space-y-6">
    <p class="text-sm text-muted">{{ __('settings.warehouse.intro') }}</p>

    <x-flash />

    <form wire:submit="save" class="space-y-6" novalidate data-warehouse-settings>
        <fieldset class="card space-y-4 p-5">
            <legend class="sr-only">{{ __('settings.warehouse.serials') }}</legend>
            <h3 class="font-semibold text-ink">{{ __('settings.warehouse.serials') }}</h3>
            @foreach (\App\Livewire\Settings\Warehouse::BOOLEANS as $key)
                @php($field = str_replace('.', '__', $key))
                <div wire:key="sw-{{ $field }}">
                    <label class="flex items-center gap-2 text-sm text-ink"><input type="checkbox" wire:model="switches.{{ $field }}" class="size-4 accent-brand-600"> {{ __('settings.warehouse.keys.'.$field) }}</label>
                    <p class="ms-6 mt-1 text-xs text-muted">{{ __('settings.warehouse.help.'.$field) }}</p>
                </div>
            @endforeach
        </fieldset>

        <div class="flex justify-end"><button type="submit" class="btn btn-primary">{{ __('common.save') }}</button></div>
    </form>
</div>
