<div class="space-y-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <p class="text-sm text-muted">{{ __('cells.move.intro') }}</p>
        @can('viewAny', \App\Models\WarehouseCell::class)
            <a href="{{ route('cells.index', array_filter(['warehouse' => $warehouse])) }}" wire:navigate class="btn btn-secondary shrink-0">{{ __('cells.title') }}</a>
        @endcan
    </div>

    <x-flash />

    @if ($this->warehouses->isEmpty())
        <div class="card"><x-empty-state :title="__('cells.errors.no_warehouse')" icon="archive" /></div>
    @else
        <section class="card space-y-4 p-5" data-cell-scan>
            <div class="grid gap-4 sm:grid-cols-[1fr_2fr]">
                <div>
                    <label for="cm-warehouse" class="form-label">{{ __('stock.fields.warehouse') }}</label>
                    <select wire:model.live="warehouse" id="cm-warehouse" class="form-input">
                        @foreach ($this->warehouses as $option)
                            <option value="{{ $option->id }}">{{ $option->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="cm-scan" class="form-label">{{ __('cells.move.scan_label') }}</label>
                    <input wire:model="scanInput" wire:keydown.enter.prevent="scan" id="cm-scan" type="text" autocomplete="off" autocapitalize="characters" spellcheck="false" autofocus class="form-input font-mono text-lg" aria-describedby="cm-scan-hint" data-scan-input>
                    <p id="cm-scan-hint" class="mt-1 text-xs text-muted">{{ __('cells.move.scan_hint') }}</p>
                    @error('scanInput') <p class="form-error" role="alert" data-scan-error>{{ $message }}</p> @enderror
                </div>
            </div>

            <p class="rounded-md border border-line bg-surface p-3 text-sm text-ink" role="status" data-current-cell>
                @if ($this->cell)
                    {{ __('cells.move.current_cell') }} <span class="font-mono text-lg font-semibold">{{ $this->cell->code }}</span>@if ($this->cell->note) <span class="text-muted">· {{ $this->cell->note }}</span>@endif
                @else
                    {{ __('cells.move.no_cell') }}
                @endif
            </p>

            @if ($this->choices->isNotEmpty())
                <div class="rounded-md border border-brand-600 bg-brand-50 p-3 text-sm text-ink" role="alert" data-serial-choices>
                    <p class="font-semibold">{{ __('cells.move.choose', ['serial' => $pendingSerial]) }}</p>
                    <div class="mt-2 flex flex-wrap gap-2">
                        @foreach ($this->choices as $choice)
                            <button type="button" wire:click="placeChosen({{ $choice->id }})" wire:key="choice-{{ $choice->id }}" class="btn btn-secondary btn-sm">{{ $choice->item?->name }} ({{ $choice->item?->sku }})</button>
                        @endforeach
                    </div>
                </div>
            @endif

            <div>
                <h2 class="font-semibold text-ink">{{ __('cells.move.log') }}</h2>
                @if ($scans === [])
                    <p class="mt-1 text-sm text-muted">{{ __('cells.move.log_empty') }}</p>
                @else
                    <ol class="mt-2 divide-y divide-line text-sm" data-scan-log>
                        @foreach ($scans as $index => $scan)
                            <li class="flex flex-wrap items-baseline gap-x-3 gap-y-1 py-2" wire:key="scan-{{ count($scans) - $index }}">
                                @if ($scan['ok'])
                                    <x-badge tone="dark" icon="check">{{ __('cells.move.ok') }}</x-badge>
                                @else
                                    <x-badge tone="danger-outline" icon="warning">{{ __('cells.move.error') }}</x-badge>
                                @endif
                                <span class="font-mono font-medium text-ink">{{ $scan['serial'] }}</span>
                                @if ($scan['item'] !== '') <span class="text-muted">{{ $scan['item'] }}</span> @endif
                                <span class="text-ink">{{ $scan['message'] }}</span>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </div>
        </section>

        <section class="card space-y-4 p-5" data-cell-quantity>
            <div>
                <h2 class="font-semibold text-ink">{{ __('cells.move.quantity_title') }}</h2>
                <p class="mt-1 text-sm text-muted">{{ __('cells.move.quantity_hint') }}</p>
            </div>

            @if ($this->item)
                <div class="flex flex-wrap items-center gap-3 rounded-md border border-line bg-surface p-3 text-sm" data-chosen-item>
                    <span class="text-ink"><span class="font-semibold">{{ $this->item->name }}</span> <span class="font-mono text-xs text-muted">{{ $this->item->sku }}</span></span>
                    <button type="button" wire:click="clearItem" class="btn btn-secondary btn-sm">{{ __('cells.move.change_item') }}</button>
                    <span class="w-full text-muted">
                        {{ __('cells.move.lies_in') }}
                        @forelse ($this->itemCells as $row)
                            <span class="font-mono text-ink">{{ $row['cell']->code }}</span> ({{ $row['quantity'] }})@if (! $loop->last), @endif
                        @empty
                            {{ __('cells.move.lies_nowhere') }}
                        @endforelse
                    </span>
                </div>
            @else
                <div>
                    <label for="cm-item" class="form-label">{{ __('stock.fields.item') }}</label>
                    <input wire:model.live.debounce.300ms="itemSearch" wire:keydown.enter.prevent="findItem" id="cm-item" type="search" autocomplete="off" class="form-input" placeholder="{{ __('cells.move.item_placeholder') }}" data-item-search>
                    @error('itemSearch') <p class="form-error">{{ $message }}</p> @enderror
                    @if ($this->itemResults->isNotEmpty())
                        <ul class="mt-2 divide-y divide-line rounded-md border border-line text-sm" data-item-results>
                            @foreach ($this->itemResults as $result)
                                <li wire:key="item-{{ $result->id }}"><button type="button" wire:click="chooseItem({{ $result->id }})" class="flex w-full items-baseline justify-between gap-3 px-3 py-2 text-left text-ink hover:bg-brand-50/40"><span>{{ $result->name }}</span><span class="font-mono text-xs text-muted">{{ $result->sku }}</span></button></li>
                            @endforeach
                        </ul>
                    @elseif (mb_strlen(trim($itemSearch)) >= 2)
                        <p class="mt-2 text-sm text-muted">{{ __('cells.move.item_none') }}</p>
                    @endif
                </div>
            @endif

            <form wire:submit="putQuantity" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-[1fr_1fr_auto] lg:items-start" novalidate>
                <div>
                    <label for="cm-quantity" class="form-label">{{ __('stock.fields.quantity') }}</label>
                    <input wire:model="quantity" id="cm-quantity" type="text" inputmode="decimal" autocomplete="off" class="form-input tabular-nums">
                    @error('quantity') <p class="form-error" data-quantity-error>{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="cm-source" class="form-label">{{ __('cells.move.source_cell') }}</label>
                    <input wire:model="sourceCode" id="cm-source" type="text" autocomplete="off" class="form-input font-mono" aria-describedby="cm-source-hint">
                    <p id="cm-source-hint" class="mt-1 text-xs text-muted">{{ __('cells.move.source_hint') }}</p>
                    @error('sourceCode') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div class="flex flex-wrap gap-2 sm:col-span-2 lg:col-span-1 lg:pt-6">
                    <button type="submit" class="btn btn-primary" data-put-quantity>{{ __('cells.move.put') }}</button>
                    <button type="button" wire:click="takeQuantity" class="btn btn-secondary" data-take-quantity>{{ __('cells.move.take') }}</button>
                </div>
            </form>
        </section>
    @endif
</div>
