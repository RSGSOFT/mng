{{--
    PATTERN: modal dialog. The panel has NO <x-modal> component. The only true modal today is
    resources/views/livewire/stock/serial-registration.blade.php: a small child Livewire component with
    its own trigger button and a server-side $open flag. Copy this pattern into a Livewire component view
    (e.g. resources/views/livewire/widgets/bulk-import.blade.php) and replace widgets / wb- ids.

    Prefer the INLINE ACTION PANEL (components/action-panel.blade.php) for actions on a detail page
    (cancel with reason, assign, confirm). Use a modal only when the task is self-contained and large
    (bulk entry, import with preview) or is launched from a list page.

    Livewire class:
        public bool $open = false;
        public function openDialog(): void { $this->authorize(...); $this->resetValidation(); $this->open = true; }
        public function closeDialog(): void { $this->reset([...form fields]); $this->open = false; }
        public function save(): void { $this->authorize(...); $this->validate(); ...; session()->flash('status', __('...')); $this->closeDialog(); $this->dispatch('widgets-changed'); }
    The parent list listens with #[On('widgets-changed')] to refresh.

    Accessibility:
    - role="dialog" aria-modal="true" aria-labelledby -> the h2; close button has a translated aria-label.
    - wire:keydown.escape closes. x-trap (Alpine Focus plugin, bundled with Livewire) keeps Tab inside
      and moves focus into the dialog; it is NOT used in the panel yet (serial-registration has no focus
      trap), so verify it under the CSP-safe Alpine build when you first use it.
    - Overlay: bg-ink/60 (same as the mobile sidebar backdrop). serial-registration uses bg-black/40;
      prefer the token. z-40 and rendered after the sidebar, so it covers it.
    - Long content: overlay scrolls (overflow-y-auto, items-start, my-8); inner tables get max-h-72 overflow-y-auto.
--}}
<div data-widget-dialog>
    @can('create', \App\Models\Widget::class)
        <button type="button" wire:click="openDialog" class="btn btn-primary" data-action="open-widget-dialog"><x-icon name="plus" class="size-4" /> {{ __('widgets.dialog.button') }}</button>
    @endcan

    @if ($open)
        <div class="fixed inset-0 z-40 flex items-start justify-center overflow-y-auto bg-ink/60 p-4" role="dialog" aria-modal="true" aria-labelledby="wd-title" wire:keydown.escape="closeDialog">
            <div class="card my-8 w-full max-w-3xl space-y-5 p-6" x-data x-trap.noscroll="true">
                <div class="flex items-start justify-between gap-4">
                    <h2 id="wd-title" class="text-lg font-semibold text-ink">{{ __('widgets.dialog.title') }}</h2>
                    <button type="button" wire:click="closeDialog" class="btn btn-secondary btn-sm" aria-label="{{ __('common.close') }}"><x-icon name="close" class="size-4" /></button>
                </div>

                <x-flash />

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="wd-name" class="form-label">{{ __('widgets.fields.name') }}</label>
                        <input wire:model="name" id="wd-name" type="text" class="form-input" maxlength="255">
                        @error('name') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="wd-warehouse" class="form-label">{{ __('widgets.fields.warehouse') }}</label>
                        <select wire:model="warehouseId" id="wd-warehouse" class="form-input">
                            @foreach ($warehouses as $warehouse)
                                <option value="{{ $warehouse->id }}">{{ $warehouse->name }}</option>
                            @endforeach
                        </select>
                        @error('warehouseId') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                </div>

                {{-- Preview counters: text + badge, never colour alone. --}}
                <div class="flex flex-wrap items-center gap-3 text-sm" data-counts>
                    <span class="font-semibold text-ink">{{ __('widgets.dialog.count', ['count' => count($rows)]) }}</span>
                    <x-badge tone="silver" icon="check">{{ __('widgets.dialog.valid', ['count' => $counts['valid']]) }}</x-badge>
                    <x-badge tone="outline" icon="warning">{{ __('widgets.dialog.invalid', ['count' => $counts['invalid']]) }}</x-badge>
                </div>

                <div class="max-h-72 overflow-y-auto rounded-md border border-line">
                    <table class="min-w-full divide-y divide-line text-sm">
                        <thead class="text-left text-xs font-semibold tracking-wide text-muted uppercase">
                            <tr>
                                <th scope="col" class="px-3 py-2">#</th>
                                <th scope="col" class="px-3 py-2">{{ __('widgets.dialog.input') }}</th>
                                <th scope="col" class="px-3 py-2">{{ __('widgets.dialog.result') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @forelse ($rows as $index => $row)
                                {{-- Error rows: tinted AND the result text says why. --}}
                                <tr wire:key="wd-row-{{ $index }}" @class(['bg-brand-50' => $row['result'] !== 'ok'])>
                                    <td class="px-3 py-1 text-muted">{{ $index + 1 }}</td>
                                    <td class="px-3 py-1 font-mono break-all text-ink">{{ $row['raw'] }}</td>
                                    <td class="px-3 py-1 text-xs text-ink">{{ $row['result'] === 'ok' ? __('widgets.dialog.ok') : $row['message'] }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="px-3 py-3 text-sm text-muted">{{ __('widgets.dialog.empty') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="flex justify-end gap-2">
                    <button type="button" wire:click="closeDialog" class="btn btn-secondary">{{ __('common.cancel') }}</button>
                    <button type="button" wire:click="save" class="btn btn-primary" @disabled(! $canSave) wire:loading.attr="disabled" wire:target="save" data-action="save-widgets">{{ __('widgets.dialog.save') }}</button>
                </div>
            </div>
        </div>
    @endif
</div>
