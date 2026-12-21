<div class="space-y-6" data-attendance-device>
    <div class="flex flex-wrap items-center gap-3" data-attendance-status="{{ $configured ? 'configured' : 'not_configured' }}">
        @if ($configured)
            <x-badge tone="dark" icon="check">{{ __('hikvision.status.configured') }}</x-badge>
        @else
            <x-badge tone="danger-outline" icon="warning">{{ __('hikvision.status.not_configured') }}</x-badge>
        @endif
        <p class="text-sm text-muted">{{ __('hikvision.intro') }}</p>
    </div>

    <x-flash />

    <form wire:submit="save" class="card space-y-4 p-6" aria-labelledby="attendance-connection-heading" novalidate data-attendance-connection>
        <div>
            <h2 id="attendance-connection-heading" class="text-base font-semibold text-ink">{{ __('hikvision.sections.connection') }}</h2>
            <p class="mt-1 flex items-start gap-2 text-sm text-muted" data-attendance-read-only-note>
                <x-icon name="lock" class="mt-0.5 size-4 shrink-0" /> <span>{{ __('hikvision.read_only_note') }}</span>
            </p>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <label for="attendance-address" class="form-label">{{ __('hikvision.fields.address') }}</label>
                <input wire:model="address" id="attendance-address" type="text" inputmode="url" autocomplete="off" spellcheck="false" class="form-input font-mono" placeholder="192.168.1.135">
                <p class="mt-1 text-xs text-muted">{{ __('hikvision.help.address') }}</p>
                @error('address') <p class="form-error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="attendance-login" class="form-label">{{ __('hikvision.fields.login') }}</label>
                <input wire:model="login" id="attendance-login" type="text" autocomplete="off" spellcheck="false" class="form-input" placeholder="admin">
                <p class="mt-1 text-xs text-muted">{{ __('hikvision.help.login') }}</p>
                @error('login') <p class="form-error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="attendance-password" class="form-label">{{ __('hikvision.fields.password') }}</label>
                <input wire:model="password" id="attendance-password" type="password" autocomplete="new-password" class="form-input">
                <p class="mt-1 flex flex-wrap items-center gap-2 text-xs text-muted" data-attendance-password="{{ $passwordSaved ? 'saved' : 'none' }}">
                    @if ($passwordSaved)
                        <x-badge tone="dark" icon="check">{{ __('hikvision.password.saved') }}</x-badge> <span>{{ __('hikvision.password.keep_hint') }}</span>
                    @else
                        <x-badge tone="danger-outline">{{ __('hikvision.password.not_saved') }}</x-badge>
                    @endif
                </p>
                @error('password') <p class="form-error">{{ $message }}</p> @enderror
            </div>

            <div class="sm:col-span-2">
                <label class="flex items-center gap-2 text-sm text-ink">
                    <input type="checkbox" wire:model="acceptOwnCertificate" class="size-4 accent-brand-600"> {{ __('hikvision.fields.accept_own_certificate') }}
                </label>
                <p class="mt-1 text-xs text-muted">{{ __('hikvision.help.accept_own_certificate') }}</p>
            </div>
        </div>

        @if ($checkState === 'ok' && $device)
            <div class="rounded-md border border-line border-l-4 border-l-brand-600 bg-surface px-4 py-3 text-sm text-ink shadow-sm" role="status" data-attendance-check="ok">
                <p class="flex items-center gap-2 font-medium"><x-icon name="check" class="size-4 shrink-0" /> {{ $checkMessage }}</p>

                <dl class="mt-3 divide-y divide-line rounded-md border border-line" data-attendance-device-details>
                    @foreach (['model', 'name', 'serial_number', 'firmware', 'device_time'] as $field)
                        <div class="grid gap-1 px-4 py-2 sm:grid-cols-[12rem_1fr]" wire:key="device-{{ $field }}">
                            <dt class="font-medium text-ink">{{ __('hikvision.device.'.$field) }}</dt>
                            <dd class="break-words text-ink">{{ filled($device[$field]) ? $device[$field] : '—' }}</dd>
                        </div>
                    @endforeach
                </dl>

                @foreach (['not_terminal' => ! $device['is_terminal'], 'clock_is_off' => $device['clock_is_off'], 'clock_is_manual' => $device['clock_is_manual']] as $warning => $shown)
                    @if ($shown)
                        <p class="mt-2 flex items-start gap-2 text-brand-800" wire:key="warning-{{ $warning }}" data-attendance-warning="{{ $warning }}">
                            <x-icon name="warning" class="mt-0.5 size-4 shrink-0" /> <span>{{ __('hikvision.warnings.'.$warning, ['model' => $device['model']]) }}</span>
                        </p>
                    @endif
                @endforeach
            </div>
        @elseif ($checkState === 'failed')
            <div class="flex items-start gap-2 rounded-md border border-brand-600 bg-brand-50 px-4 py-3 text-sm text-brand-800 shadow-sm" role="alert" data-attendance-check="failed">
                <x-icon name="warning" class="mt-0.5 size-4 shrink-0" /> <span>{{ $checkMessage }}</span>
            </div>
        @endif

        <div class="flex flex-wrap justify-end gap-2">
            <button type="button" wire:click="check" wire:loading.attr="disabled" wire:target="check, save" class="btn btn-secondary">
                <span wire:loading.remove wire:target="check">{{ __('hikvision.actions.check') }}</span>
                <span wire:loading wire:target="check">{{ __('hikvision.actions.checking') }}</span>
            </button>
            <button type="submit" wire:loading.attr="disabled" wire:target="check, save" class="btn btn-primary">{{ __('common.save') }}</button>
        </div>
    </form>
</div>
