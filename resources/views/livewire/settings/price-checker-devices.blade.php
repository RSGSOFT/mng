<div class="space-y-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <p class="text-sm text-muted">{{ __('price_checker.devices.intro') }}</p>
        <div class="flex shrink-0 flex-wrap gap-2">
            <a href="{{ route('settings.price-checker-design') }}" wire:navigate class="btn btn-secondary">{{ __('price_checker.design.title') }}</a>
            <button type="button" wire:click="$toggle('creating')" class="btn btn-primary"><x-icon name="plus" class="size-4" /> {{ __('price_checker.devices.new') }}</button>
        </div>
    </div>

    <x-flash />

    @if ($creating)
        <form wire:submit="create" class="card grid gap-4 p-5 sm:grid-cols-2" novalidate>
            <div>
                <label for="pcd-name" class="form-label">{{ __('price_checker.devices.name') }}</label>
                <input wire:model="name" id="pcd-name" type="text" maxlength="100" class="form-input" placeholder="{{ __('price_checker.devices.name_example') }}">
                @error('name') <p class="form-error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="pcd-location" class="form-label">{{ __('price_checker.devices.location') }}</label>
                <input wire:model="location" id="pcd-location" type="text" maxlength="150" class="form-input" placeholder="{{ __('price_checker.devices.location_example') }}">
                @error('location') <p class="form-error">{{ $message }}</p> @enderror
            </div>
            <div class="flex justify-end gap-2 sm:col-span-2">
                <button type="button" wire:click="$set('creating', false)" class="btn btn-secondary">{{ __('common.cancel') }}</button>
                <button type="submit" class="btn btn-primary">{{ __('price_checker.devices.create') }}</button>
            </div>
        </form>
    @endif

    @if ($this->activation)
        @php($activation = $this->activation)
        <section class="card grid gap-6 border-l-4 border-l-brand-600 p-5 md:grid-cols-[16rem_1fr]" aria-labelledby="pcd-activation-heading" data-activation="{{ $activation['device']->id }}">
            <div>
                @if ($activation['qr'] !== null)
                    <div class="mx-auto w-64 max-w-full rounded-md border border-line bg-white p-2" data-activation-qr>{{ new \Illuminate\Support\HtmlString($activation['qr']) }}</div>
                @else
                    <p class="form-error">{{ __('price_checker.devices.qr_too_long') }}</p>
                @endif
            </div>
            <div class="space-y-3">
                <h2 id="pcd-activation-heading" class="text-base font-semibold text-ink">{{ __('price_checker.devices.activation_title', ['name' => $activation['device']->name]) }}</h2>
                <ol class="list-decimal space-y-1 pl-5 text-sm text-ink">
                    <li>{{ __('price_checker.devices.step_scan') }}</li>
                    <li>{{ __('price_checker.devices.step_open') }}</li>
                    <li>{{ __('price_checker.devices.step_home') }}</li>
                </ol>
                <div class="flex flex-col gap-2 sm:flex-row sm:items-center" x-data="copyField">
                    <label for="pcd-url" class="sr-only">{{ __('price_checker.devices.link') }}</label>
                    <input id="pcd-url" type="text" readonly value="{{ $activation['url'] }}" class="form-input font-mono text-xs" x-ref="token" @focus="selectAll" data-activation-url>
                    <button type="button" class="btn btn-secondary shrink-0" @click="copy">
                        <span x-show="notCopied">{{ __('price_checker.devices.copy') }}</span>
                        <span x-show="copied" x-cloak>{{ __('price_checker.devices.copied') }}</span>
                    </button>
                </div>
                <p class="text-xs text-muted">{{ __('price_checker.devices.link_warning') }}</p>
                <button type="button" wire:click="show({{ $activation['device']->id }})" class="btn btn-secondary btn-sm">{{ __('price_checker.devices.hide_qr') }}</button>
            </div>
        </section>
    @endif

    <div class="card overflow-x-auto">
        <table class="min-w-full divide-y divide-line text-sm">
            <thead class="bg-sidebar text-left text-xs font-semibold tracking-wide text-sidebar-text uppercase">
                <tr>
                    <th scope="col" class="px-4 py-3">{{ __('price_checker.devices.name') }}</th>
                    <th scope="col" class="px-4 py-3">{{ __('price_checker.devices.location') }}</th>
                    <th scope="col" class="px-4 py-3">{{ __('price_checker.devices.status') }}</th>
                    <th scope="col" class="px-4 py-3">{{ __('price_checker.devices.last_seen') }}</th>
                    <th scope="col" class="px-4 py-3"><span class="sr-only">{{ __('common.actions') }}</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-line bg-surface">
                @forelse ($this->devices as $device)
                    @php($status = $device->status())
                    <tr wire:key="pcd-{{ $device->id }}" data-device="{{ $device->id }}" data-device-status="{{ $status }}">
                        <td class="px-4 py-3 font-medium text-ink">{{ $device->name }}</td>
                        <td class="px-4 py-3 text-muted">{{ $device->location ?? '—' }}</td>
                        <td class="px-4 py-3">
                            <x-badge :tone="['online' => 'dark', 'waiting' => 'outline', 'offline' => 'danger-outline'][$status] ?? 'silver'" :icon="$status === 'online' ? 'check' : null">{{ __('price_checker.devices.status_'.$status) }}</x-badge>
                        </td>
                        <td class="px-4 py-3 text-muted">
                            @if ($device->last_seen_at)
                                {{ $device->last_seen_at->diffForHumans() }}
                                @if ($device->last_ip) <span class="font-mono text-xs">· {{ $device->last_ip }}</span> @endif
                            @else
                                —
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap justify-end gap-2">
                                @if ($device->is_active)
                                    <button type="button" wire:click="show({{ $device->id }})" class="btn btn-secondary btn-sm">{{ __('price_checker.devices.show_qr') }}</button>
                                    <button type="button" wire:click="renew({{ $device->id }})" wire:confirm="{{ __('price_checker.devices.renew_confirm') }}" class="btn btn-secondary btn-sm">{{ __('price_checker.devices.renew') }}</button>
                                @endif
                                <button type="button" wire:click="toggle({{ $device->id }})" class="btn btn-secondary btn-sm">{{ __($device->is_active ? 'price_checker.devices.switch_off' : 'price_checker.devices.switch_on') }}</button>
                                <button type="button" wire:click="delete({{ $device->id }})" wire:confirm="{{ __('price_checker.devices.delete_confirm') }}" class="btn btn-danger-outline btn-sm">{{ __('price_checker.devices.delete') }}</button>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-8 text-center text-muted">{{ __('price_checker.devices.empty') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
