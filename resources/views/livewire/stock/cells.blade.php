<div class="space-y-6">
    @php($canManage = auth()->user()->can('manage', \App\Models\WarehouseCell::class))

    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <p class="text-sm text-muted">{{ __('cells.intro') }}</p>
        <div class="flex shrink-0 flex-wrap gap-2">
            @if ($warehouse !== '')
                <a href="{{ route('cells.labels', array_filter(['warehouse' => $warehouse, 'search' => trim($search)])) }}" class="btn btn-secondary" data-cell-labels-link><x-icon name="printer" class="size-4" /> {{ __('cells.actions.print_labels') }}</a>
            @endif
            @can('move', \App\Models\WarehouseCell::class)
                <a href="{{ route('cells.move', array_filter(['warehouse' => $warehouse])) }}" wire:navigate class="btn btn-secondary">{{ __('cells.move.title') }}</a>
            @endcan
            @if ($canManage && $warehouse !== '')
                <button type="button" wire:click="$toggle('adding')" class="btn btn-primary" data-add-cells><x-icon name="plus" class="size-4" /> {{ __('cells.add.button') }}</button>
            @endif
        </div>
    </div>

    <x-flash />

    @if ($this->warehouses->isEmpty())
        <div class="card"><x-empty-state :title="__('cells.errors.no_warehouse')" icon="archive" /></div>
    @else
        @if ($adding && $canManage)
            <form wire:submit="addCells" class="card space-y-3 p-5" novalidate data-add-cells-form>
                <div>
                    <label for="cells-codes" class="form-label">{{ __('cells.add.label') }}</label>
                    <textarea wire:model="codes" id="cells-codes" rows="5" class="form-input font-mono" placeholder="A-01-01&#10;A-01-02" aria-describedby="cells-codes-hint"></textarea>
                    <p id="cells-codes-hint" class="mt-1 text-xs text-muted">{{ __('cells.add.hint', ['max' => \App\Services\Stock\CellStorage::CODE_MAX]) }}</p>
                    @error('codes') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" wire:click="$set('adding', false)" class="btn btn-secondary">{{ __('common.cancel') }}</button>
                    <button type="submit" class="btn btn-primary">{{ __('cells.add.submit') }}</button>
                </div>
            </form>
        @endif

        @if ($added !== null)
            <div class="card space-y-1 p-4 text-sm text-ink" role="status" data-cells-added>
                <p class="font-semibold">{{ __('cells.add.created', ['count' => count($added['created'])]) }}</p>
                @if ($added['existing'] !== [])
                    <p>{{ __('cells.add.existing') }} <span class="font-mono">{{ implode(', ', $added['existing']) }}</span></p>
                @endif
                @if ($added['invalid'] !== [])
                    <p class="text-brand-700">{{ __('cells.add.invalid') }} <span class="font-mono">{{ implode(', ', $added['invalid']) }}</span></p>
                @endif
            </div>
        @endif

        <div class="card">
            <div class="grid gap-3 border-b border-line p-4 sm:grid-cols-[1fr_2fr]" role="search">
                <select wire:model.live="warehouse" class="form-input" aria-label="{{ __('stock.fields.warehouse') }}" data-cell-warehouse>
                    @foreach ($this->warehouses as $option)
                        <option value="{{ $option->id }}">{{ $option->name }}</option>
                    @endforeach
                </select>
                <input wire:model.live.debounce.300ms="search" type="search" placeholder="{{ __('cells.search_placeholder') }}" class="form-input font-mono" aria-label="{{ __('common.search') }}">
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-line text-sm">
                    <thead class="bg-sidebar text-left text-xs font-semibold tracking-wide text-sidebar-text uppercase">
                        <tr>
                            <th scope="col" class="px-4 py-3">{{ __('cells.fields.code') }}</th>
                            <th scope="col" class="px-4 py-3">{{ __('cells.fields.note') }}</th>
                            <th scope="col" class="px-4 py-3">{{ __('common.status') }}</th>
                            <th scope="col" class="px-4 py-3 text-right">{{ __('cells.fields.serial_units') }}</th>
                            <th scope="col" class="px-4 py-3 text-right">{{ __('cells.fields.other_items') }}</th>
                            @if ($canManage)
                                <th scope="col" class="px-4 py-3"><span class="sr-only">{{ __('common.actions') }}</span></th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line bg-surface">
                        @forelse ($this->cells as $cell)
                            <tr wire:key="cell-{{ $cell->id }}" class="hover:bg-brand-50/40" data-cell-row="{{ $cell->code }}">
                                <td class="px-4 py-3 whitespace-nowrap"><a href="{{ route('cells.show', $cell) }}" wire:navigate class="font-mono font-medium text-ink hover:text-brand-700 hover:underline">{{ $cell->code }}</a></td>
                                <td class="px-4 py-3 text-ink">
                                    @if ($canManage && $editingId === $cell->id)
                                        <form wire:submit="saveNote" class="flex flex-wrap items-center gap-2" novalidate>
                                            <input wire:model="note" type="text" maxlength="255" class="form-input min-w-40 flex-1" aria-label="{{ __('cells.fields.note') }}">
                                            <button type="submit" class="btn btn-primary btn-sm">{{ __('common.save') }}</button>
                                            <button type="button" wire:click="cancelNote" class="btn btn-secondary btn-sm">{{ __('common.cancel') }}</button>
                                        </form>
                                        @error('note') <p class="form-error">{{ $message }}</p> @enderror
                                    @else
                                        {{ $cell->note ?? '—' }}
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    @if ($cell->is_active)
                                        <x-badge tone="dark" icon="check">{{ __('cells.status.on') }}</x-badge>
                                    @else
                                        <x-badge tone="outline">{{ __('cells.status.off') }}</x-badge>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right text-ink tabular-nums">{{ $cell->serials_count }}</td>
                                <td class="px-4 py-3 text-right text-ink tabular-nums">{{ $cell->stocked_items_count }}</td>
                                @if ($canManage)
                                    <td class="px-4 py-3 text-right whitespace-nowrap">
                                        <button type="button" wire:click="editNote({{ $cell->id }})" class="btn btn-secondary btn-sm" data-edit-note>{{ __('cells.actions.edit_note') }}</button>
                                        <button type="button" wire:click="toggle({{ $cell->id }})" class="btn btn-secondary btn-sm" data-toggle-cell>{{ $cell->is_active ? __('cells.actions.switch_off') : __('cells.actions.switch_on') }}</button>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="{{ $canManage ? 6 : 5 }}" class="p-0"><x-empty-state :title="__('cells.empty')" icon="archive" /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($this->cells->hasPages())
                <div class="border-t border-line p-4">{{ $this->cells->links() }}</div>
            @endif
        </div>

        <section class="card" data-unplaced>
            <div class="border-b border-line p-4">
                <h2 class="font-semibold text-ink">{{ __('cells.unplaced.title') }}</h2>
                <p class="mt-1 text-sm text-muted">{{ __('cells.unplaced.hint') }}</p>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-line text-sm">
                    <thead class="bg-sidebar text-left text-xs font-semibold tracking-wide text-sidebar-text uppercase">
                        <tr>
                            <th scope="col" class="px-4 py-3">{{ __('stock.fields.item') }}</th>
                            <th scope="col" class="px-4 py-3 text-right">{{ __('cells.fields.on_hand') }}</th>
                            <th scope="col" class="px-4 py-3 text-right">{{ __('cells.fields.in_cells') }}</th>
                            <th scope="col" class="px-4 py-3 text-right">{{ __('cells.fields.difference') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line bg-surface">
                        @forelse (array_slice($this->unplaced, 0, 200) as $row)
                            <tr wire:key="unplaced-{{ $row['item']->id }}">
                                <td class="px-4 py-3 text-ink">{{ $row['item']->name }} <span class="block font-mono text-xs text-muted">{{ $row['item']->sku }}</span></td>
                                <td class="px-4 py-3 text-right text-ink tabular-nums">{{ $row['on_hand'] }}</td>
                                <td class="px-4 py-3 text-right text-ink tabular-nums">{{ $row['in_cells'] }}</td>
                                <td class="px-4 py-3 text-right font-semibold tabular-nums {{ str_starts_with($row['unplaced'], '-') ? 'text-brand-700' : 'text-ink' }}">{{ $row['unplaced'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="p-0"><x-empty-state :title="__('cells.unplaced.empty')" icon="check" /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if (count($this->unplaced) > 200)
                <p class="border-t border-line p-4 text-sm text-muted">{{ __('cells.unplaced.more', ['shown' => 200, 'total' => count($this->unplaced)]) }}</p>
            @endif
        </section>
    @endif
</div>
