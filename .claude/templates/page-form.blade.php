{{--
    TEMPLATE: create / edit form. Mirrors livewire/customers/form (sectioned cards + side aside)
    and livewire/leads/form (search-and-pick, line rows, BANT checkboxes).
    Copy to resources/views/livewire/{module}/form.blade.php; replace widgets / Widget / widget.

    Livewire class (one component for create and edit, like App\Livewire\Customers\Form):
        #[Layout('layouts.app')]
        - mount(?Widget $widget = null): authorize('create'|'update'), fill public props.
        - save(): authorize again, $this->validate() (rules + attribute names from lang), persist,
          session()->flash('status', __('widgets.saved')), $this->redirectRoute('widgets.show', $widget, navigate: true).
        - render(): ->title($this->isEditing() ? __('widgets.edit_title') : __('widgets.create_title')).

    Rules applied below:
    - Back link first (link text-sm, &larr;), then an error summary when $errors->any() (role="alert").
    - <form wire:submit="save" novalidate>: server validation is the only validation; inline
      .form-error under each field via @error. Labels always visible (.form-label + for/id).
    - Deferred wire:model for normal fields; wire:model.live.debounce.400ms only for fields that drive
      live feedback (duplicate check, tax-ID lookup).
    - Section = <section class="card" aria-labelledby> with a header bar h2 (border-b px-6 py-4) and a
      grid body (gap-5 p-6 sm:grid-cols-2). Compact variant used by leads/form:
      <section class="card space-y-4 p-6"> with the h2 inline. Pick one per page, do not mix.
    - Permission-limited fields: <fieldset @disabled(...)> for a whole section, or @disabled on one
      field plus a lock hint (x-icon lock + text-xs text-muted). Never hide a value the user may read.
    - Hints: text-xs text-muted under the field. Monospace + inputmode for codes (tax ID, SKU).
    - Money input: text + inputmode="decimal" (never type=number for money) next to a currency select.
    - Action row at the end: Cancel (.btn-secondary link) + Save (.btn-primary, wire:loading.attr="disabled"
      wire:target="save"). It is NOT sticky in the panel today.
    - Side <aside> (lg:grid-cols-[1fr_20rem]) for live helpers such as duplicate detection (aria-live="polite").
--}}
<div class="max-w-5xl space-y-6">
    <a href="{{ $this->isEditing() ? route('widgets.show', $widgetId) : route('widgets.index') }}" wire:navigate class="link text-sm">&larr; {{ $this->isEditing() ? __('widgets.back_to_widget') : __('widgets.back') }}</a>

    @if ($errors->any())
        <div class="rounded-md border border-brand-600 bg-brand-50 px-4 py-3 text-sm text-brand-800" role="alert">
            <p class="flex items-center gap-2 font-semibold"><x-icon name="warning" class="size-4" /> {{ __('widgets.fix_errors') }}</p>
        </div>
    @endif

    <form wire:submit="save" class="grid gap-6 lg:grid-cols-[1fr_20rem]" novalidate>
        <div class="space-y-6">
            {{-- Section: basic fields --}}
            <section class="card" aria-labelledby="general-heading">
                <h2 id="general-heading" class="border-b border-line px-6 py-4 text-base font-semibold text-ink">{{ __('widgets.sections.general') }}</h2>
                <fieldset @disabled(! $this->canEditGeneral()) class="grid gap-5 p-6 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label for="name" class="form-label">{{ __('widgets.fields.name') }}</label>
                        <input wire:model.live.debounce.400ms="name" id="name" type="text" autocomplete="off" class="form-input" maxlength="255">
                        @error('name') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="type" class="form-label">{{ __('widgets.fields.type') }}</label>
                        <select wire:model="type" id="type" class="form-input">
                            @foreach ($types as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('type') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="tax_id" class="form-label">{{ __('widgets.fields.tax_id') }}</label>
                        <input wire:model.live.debounce.400ms="tax_id" id="tax_id" type="text" inputmode="numeric" class="form-input font-mono" maxlength="32" @disabled($this->isTaxIdLocked())>
                        @if ($this->isTaxIdLocked())
                            <p class="mt-1 flex items-center gap-1 text-xs text-muted"><x-icon name="lock" class="size-3.5" /> {{ __('widgets.tax_id_locked_hint') }}</p>
                        @else
                            <p class="mt-1 text-xs text-muted">{{ __('widgets.tax_id_hint') }}</p>
                        @endif
                        @error('tax_id') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="sm:col-span-2">
                        <label for="notes" class="form-label">{{ __('widgets.fields.notes') }} <span class="font-normal text-muted">({{ __('common.optional') }})</span></label>
                        <textarea wire:model="notes" id="notes" rows="3" class="form-input" maxlength="5000"></textarea>
                        @error('notes') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                </fieldset>
            </section>

            {{-- Section: commercial (money, date, owner with lock) --}}
            <section class="card" aria-labelledby="commercial-heading">
                <h2 id="commercial-heading" class="border-b border-line px-6 py-4 text-base font-semibold text-ink">{{ __('widgets.sections.commercial') }}</h2>
                <div class="grid gap-5 p-6 sm:grid-cols-2">
                    <div>
                        <label for="amount" class="form-label">{{ __('widgets.fields.amount') }}</label>
                        <div class="flex gap-2">
                            <input wire:model="amount" id="amount" type="text" inputmode="decimal" class="form-input text-right tabular-nums" maxlength="30">
                            <select wire:model="currency" class="form-input w-24" aria-label="{{ __('widgets.fields.currency') }}">
                                @foreach ($currencies as $code)
                                    <option value="{{ $code }}">{{ $code }}</option>
                                @endforeach
                            </select>
                        </div>
                        @error('amount') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="due_on" class="form-label">{{ __('widgets.fields.due_on') }}</label>
                        <input wire:model="due_on" id="due_on" type="date" class="form-input">
                        @error('due_on') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    <div class="sm:col-span-2">
                        <label for="owner_id" class="form-label">{{ __('widgets.fields.owner') }}</label>
                        <select wire:model="owner_id" id="owner_id" class="form-input" @disabled(! $this->canChangeOwner())>
                            @foreach ($this->owners as $ownerOption)
                                <option value="{{ $ownerOption->id }}" wire:key="o-{{ $ownerOption->id }}">{{ $ownerOption->name }}</option>
                            @endforeach
                        </select>
                        @unless ($this->canChangeOwner())
                            <p class="mt-1 flex items-center gap-1 text-xs text-muted"><x-icon name="lock" class="size-3.5" /> {{ __('widgets.owner_locked') }}</p>
                        @endunless
                        @error('owner_id') <p class="form-error">{{ $message }}</p> @enderror
                    </div>

                    {{-- Checkbox with a description (leads/form BANT pattern) --}}
                    <label class="flex items-start gap-2 text-sm text-ink sm:col-span-2">
                        <input wire:model="is_priority" type="checkbox" class="mt-0.5 size-4 accent-brand-600">
                        <span><span class="font-medium">{{ __('widgets.fields.is_priority') }}</span><span class="block text-xs text-muted">{{ __('widgets.is_priority_hint') }}</span></span>
                    </label>
                </div>
            </section>

            {{-- Section: search-and-pick + line rows (leads/form items pattern) --}}
            <section class="card" aria-labelledby="items-heading">
                <h2 id="items-heading" class="border-b border-line px-6 py-4 text-base font-semibold text-ink">{{ __('widgets.sections.items') }}</h2>
                <div class="space-y-3 p-6">
                    <div>
                        <label for="item-search" class="form-label">{{ __('widgets.fields.items') }}</label>
                        <input wire:model.live.debounce.300ms="itemSearch" id="item-search" type="search" placeholder="{{ __('widgets.item_search') }}" class="form-input" autocomplete="off">
                        @if ($this->itemResults->isNotEmpty())
                            <ul class="mt-1 max-h-60 divide-y divide-line overflow-y-auto rounded-md border border-line" role="listbox" aria-label="{{ __('widgets.fields.items') }}">
                                @foreach ($this->itemResults as $result)
                                    <li wire:key="item-r-{{ $result->id }}">
                                        <button type="button" wire:click="addItem({{ $result->id }})" class="flex w-full items-center justify-between gap-3 px-3 py-2 text-left text-sm hover:bg-brand-50/40">
                                            <span class="text-ink">{{ $result->name }}</span>
                                            <span class="font-mono text-xs text-muted">{{ $result->sku }}</span>
                                        </button>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>

                    @if ($items === [])
                        <p class="text-sm text-muted">{{ __('widgets.no_items') }}</p>
                    @else
                        <div class="overflow-x-auto">
                            {{-- Inner table: no silver header; muted uppercase th. --}}
                            <table class="min-w-full divide-y divide-line text-sm">
                                <thead class="text-left text-xs text-muted uppercase">
                                    <tr>
                                        <th scope="col" class="py-2">{{ __('widgets.fields.item') }}</th>
                                        <th scope="col" class="w-32 py-2">{{ __('widgets.fields.quantity') }}</th>
                                        <th scope="col" class="w-10 py-2"><span class="sr-only">{{ __('common.actions') }}</span></th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-line">
                                    @foreach ($items as $index => $row)
                                        <tr wire:key="widget-item-{{ $row['item_id'] }}">
                                            <td class="py-2 pr-3 break-words text-ink">{{ $row['name'] }} <span class="font-mono text-xs text-muted">{{ $row['sku'] }}</span></td>
                                            <td class="py-2 pr-3">
                                                <div class="flex items-center gap-1">
                                                    <input wire:model="items.{{ $index }}.quantity" type="text" inputmode="decimal" class="form-input py-1 text-right tabular-nums" aria-label="{{ __('widgets.fields.quantity') }}: {{ $row['name'] }}">
                                                    <span class="text-xs text-muted">{{ $row['unit'] }}</span>
                                                </div>
                                                @error('items.'.$index.'.quantity') <p class="form-error">{{ $message }}</p> @enderror
                                            </td>
                                            <td class="py-2 text-right">
                                                <button type="button" wire:click="removeItem({{ $index }})" class="text-muted hover:text-brand-700" aria-label="{{ __('common.remove') }}: {{ $row['name'] }}"><x-icon name="close" class="size-4" /></button>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </section>

            <div class="flex justify-end gap-3">
                <a href="{{ $this->isEditing() ? route('widgets.show', $widgetId) : route('widgets.index') }}" wire:navigate class="btn btn-secondary">{{ __('common.cancel') }}</a>
                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save" data-action="save-widget">
                    {{ $this->isEditing() ? __('common.save') : __('widgets.create') }}
                </button>
            </div>
        </div>

        {{-- Live helper aside (duplicates, hints). Remove if the form has nothing to show here. --}}
        <aside class="space-y-4" aria-labelledby="duplicates-heading">
            <div class="card">
                <h2 id="duplicates-heading" class="border-b border-line px-4 py-3 text-sm font-semibold text-ink">{{ __('widgets.duplicates.title') }}</h2>
                <div class="p-4" aria-live="polite">
                    @if ($this->duplicates->isEmpty())
                        <p class="flex items-center gap-2 text-sm text-muted"><x-icon name="check" class="size-4" /> {{ __('widgets.duplicates.none') }}</p>
                    @else
                        <p class="mb-3 flex items-center gap-2 text-sm font-medium text-brand-700"><x-icon name="warning" class="size-4" /> {{ __('widgets.duplicates.found') }}</p>
                        <ul class="space-y-3">
                            @foreach ($this->duplicates as $duplicate)
                                <li wire:key="dup-{{ $duplicate->id }}" class="text-sm">
                                    @can('view', $duplicate)
                                        <a href="{{ route('widgets.show', $duplicate) }}" wire:navigate class="link">{{ $duplicate->name }}</a>
                                    @else
                                        <span class="font-medium text-ink">{{ $duplicate->name }}</span>
                                    @endcan
                                    @if ($duplicate->trashed())
                                        <x-badge tone="outline">{{ __('common.archived') }}</x-badge>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
        </aside>
    </form>
</div>
