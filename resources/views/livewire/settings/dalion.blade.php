<div class="space-y-6" data-dalion-settings>
    <div class="flex flex-wrap items-center gap-3" data-dalion-status="{{ $complete ? 'ready' : ($configured ? 'incomplete' : 'not_configured') }}">
        @if ($complete)
            <x-badge tone="dark" icon="check">{{ __('dalion.status.ready') }}</x-badge>
        @elseif ($configured)
            <x-badge tone="outline" icon="warning">{{ __('dalion.status.incomplete') }}</x-badge>
        @else
            <x-badge tone="danger-outline" icon="warning">{{ __('dalion.status.not_configured') }}</x-badge>
        @endif
        <p class="text-sm text-muted">{{ __('dalion.intro') }}</p>
    </div>

    <x-flash />

    {{-- Card 1: where 1C is and as whom the app calls it. --}}
    <form wire:submit="saveConnection" class="card space-y-4 p-6" aria-labelledby="dalion-connection-heading" novalidate data-dalion-connection>
        <div>
            <h2 id="dalion-connection-heading" class="text-base font-semibold text-ink">{{ __('dalion.sections.connection') }}</h2>
            <p class="mt-1 flex items-start gap-2 text-sm text-muted" data-dalion-read-only-note>
                <x-icon name="lock" class="mt-0.5 size-4 shrink-0" /> <span>{{ __('dalion.read_only_note') }}</span>
            </p>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <label for="dalion-url" class="form-label">{{ __('dalion.fields.url') }}</label>
                <input wire:model="url" id="dalion-url" type="url" inputmode="url" autocomplete="off" spellcheck="false" class="form-input font-mono" placeholder="http://127.0.0.1/base/odata/standard.odata">
                <p class="mt-1 text-xs text-muted">{{ $urlFromEnv ? __('dalion.help.url_from_env') : __('dalion.help.url') }}</p>
                @error('url') <p class="form-error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="dalion-login" class="form-label">{{ __('dalion.fields.login') }}</label>
                <input wire:model="login" id="dalion-login" type="text" autocomplete="off" spellcheck="false" class="form-input">
                <p class="mt-1 text-xs text-muted">{{ __('dalion.help.login') }}</p>
                @error('login') <p class="form-error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="dalion-password" class="form-label">{{ __('dalion.fields.password') }}</label>
                <input wire:model="password" id="dalion-password" type="password" autocomplete="new-password" class="form-input">
                <p class="mt-1 flex flex-wrap items-center gap-2 text-xs text-muted" data-dalion-password="{{ $passwordSaved ? 'saved' : 'none' }}">
                    @if ($passwordSaved)
                        <x-badge tone="dark" icon="check">{{ __('dalion.password.saved') }}</x-badge> <span>{{ __('dalion.password.keep_hint') }}</span>
                    @else
                        <x-badge tone="danger-outline">{{ __('dalion.password.not_saved') }}</x-badge>
                    @endif
                </p>
                @error('password') <p class="form-error">{{ $message }}</p> @enderror
            </div>
        </div>

        @if ($checkState === 'ok')
            <div class="rounded-md border border-line border-l-4 border-l-brand-600 bg-surface px-4 py-3 text-sm text-ink shadow-sm" role="status" data-dalion-check="ok">
                <p class="flex items-center gap-2 font-medium"><x-icon name="check" class="size-4 shrink-0" /> {{ $checkMessage }}</p>
                @if ($checkMissing !== [])
                    <p class="mt-2 flex items-center gap-2 text-brand-800"><x-icon name="warning" class="size-4 shrink-0" /> {{ __('dalion.check.missing') }}</p>
                    <ul class="ms-6 mt-1 list-disc" data-dalion-missing>
                        @foreach ($checkMissing as $name)
                            <li wire:key="missing-{{ $loop->index }}">{{ $name }}</li>
                        @endforeach
                    </ul>
                @else
                    <p class="mt-1 text-muted">{{ __('dalion.check.all_published') }}</p>
                @endif
            </div>
        @elseif ($checkState === 'failed')
            <div class="flex items-start gap-2 rounded-md border border-brand-600 bg-brand-50 px-4 py-3 text-sm text-brand-800 shadow-sm" role="alert" data-dalion-check="failed">
                <x-icon name="warning" class="mt-0.5 size-4 shrink-0" /> <span>{{ $checkMessage }}</span>
            </div>
        @endif

        <div class="flex flex-wrap justify-end gap-2">
            <button type="button" wire:click="check" wire:loading.attr="disabled" wire:target="check, saveConnection" class="btn btn-secondary">
                <span wire:loading.remove wire:target="check">{{ __('dalion.actions.check') }}</span>
                <span wire:loading wire:target="check">{{ __('dalion.actions.checking') }}</span>
            </button>
            <button type="submit" wire:loading.attr="disabled" wire:target="check, saveConnection" class="btn btn-primary">{{ __('common.save') }}</button>
        </div>
    </form>

    {{-- Card 2: the company-wide references, picked from live 1C lists. --}}
    <section class="card space-y-4 p-6" aria-labelledby="dalion-company-heading" data-dalion-company @if ($configured) wire:init="loadLists" @endif>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 id="dalion-company-heading" class="text-base font-semibold text-ink">{{ __('dalion.sections.company') }}</h2>
                <p class="mt-1 text-sm text-muted">{{ __('dalion.help.company') }}</p>
            </div>
            @if ($configured)
                <button type="button" wire:click="loadLists" wire:loading.attr="disabled" wire:target="loadLists" class="btn btn-secondary btn-sm">
                    <x-icon name="sync" class="size-4" />
                    <span wire:loading.remove wire:target="loadLists">{{ __('dalion.actions.load_lists') }}</span>
                    <span wire:loading wire:target="loadLists">{{ __('dalion.actions.loading_lists') }}</span>
                </button>
            @endif
        </div>

        @if (! $configured)
            <p class="flex items-center gap-2 text-sm text-muted" data-dalion-company-locked><x-icon name="lock" class="size-4 shrink-0" /> {{ __('dalion.help.company_locked') }}</p>
        @else
            @if ($listsError !== '')
                <div class="flex items-start gap-2 rounded-md border border-brand-600 bg-brand-50 px-4 py-3 text-sm text-brand-800 shadow-sm" role="alert" data-dalion-lists-error>
                    <x-icon name="warning" class="mt-0.5 size-4 shrink-0" /> <span>{{ $listsError }} {{ __('dalion.help.saved_shown') }}</span>
                </div>
            @endif
            @error('choices') <p class="form-error" role="alert">{{ $message }}</p> @enderror

            @if ($listsLoaded)
                <form wire:submit="saveChoices" class="grid gap-4 sm:grid-cols-2" novalidate data-dalion-choices>
                    @foreach (\App\Livewire\Settings\Dalion::CHOICE_LISTS as $field => $list)
                        @php($current = $saved[$field] ?? null)
                        <div wire:key="choice-{{ $field }}">
                            <label for="dalion-{{ $field }}" class="form-label">{{ __('dalion.fields.'.$field) }}</label>
                            <select wire:model="choices.{{ $field }}" id="dalion-{{ $field }}" class="form-input">
                                <option value="">{{ __('dalion.not_chosen') }}</option>
                                @if ($current && ! in_array($current['id'], array_column($lists[$list], 'id'), true))
                                    <option value="{{ $current['id'] }}">{{ __('dalion.not_in_list', ['name' => $current['name']]) }}</option>
                                @endif
                                @foreach ($lists[$list] as $row)
                                    <option value="{{ $row['id'] }}" wire:key="choice-{{ $field }}-{{ $row['id'] }}">{{ $row['name'].(filled($row['code'] ?? null) ? ' ('.$row['code'].')' : '') }}</option>
                                @endforeach
                            </select>
                            @if ($field === 'price_category_purchase')
                                <p class="mt-1 text-xs text-muted">{{ __('dalion.help.price_category_purchase') }}</p>
                            @endif
                            @error('choices.'.$field) <p class="form-error">{{ $message }}</p> @enderror
                        </div>
                    @endforeach
                    <div class="flex justify-end sm:col-span-2">
                        <button type="submit" wire:loading.attr="disabled" wire:target="saveChoices, loadLists" class="btn btn-primary">{{ __('common.save') }}</button>
                    </div>
                </form>
            @else
                <p class="text-sm text-muted" wire:loading wire:target="loadLists" aria-live="polite">{{ __('dalion.actions.loading_lists') }}</p>
                <dl class="divide-y divide-line rounded-md border border-line text-sm" data-dalion-saved-choices>
                    @foreach (\App\Livewire\Settings\Dalion::CHOICE_LISTS as $field => $list)
                        <div class="grid gap-1 px-4 py-3 sm:grid-cols-[14rem_1fr]" wire:key="saved-{{ $field }}">
                            <dt class="font-medium text-ink">{{ __('dalion.fields.'.$field) }}</dt>
                            <dd class="break-words text-ink">{{ filled($saved[$field]['name'] ?? null) ? $saved[$field]['name'] : '—' }}</dd>
                        </div>
                    @endforeach
                </dl>
            @endif
        @endif
    </section>
</div>
