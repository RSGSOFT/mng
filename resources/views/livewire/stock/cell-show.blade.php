<div class="space-y-6">
    @php
        $cell = $this->cell;
        $dateTimeFormat = \App\Enums\Locale::current()->dateTimeFormat();
        $timezone = (string) config('orders.timezone');
    @endphp

    <a href="{{ route('cells.index', ['warehouse' => $cell->warehouse_id]) }}" wire:navigate class="link text-sm">&larr; {{ __('cells.show.back') }}</a>

    <x-flash />

    <header class="card p-6">
        <p class="text-sm text-muted">{{ $cell->warehouse?->name }}</p>
        <h2 class="font-mono text-2xl font-semibold tracking-tight text-ink">{{ $cell->code }}</h2>
        <div class="mt-3">
            @if ($cell->is_active)
                <x-badge tone="dark" icon="check">{{ __('cells.status.on') }}</x-badge>
            @else
                <x-badge tone="outline">{{ __('cells.status.off') }}</x-badge>
            @endif
        </div>
        @if ($cell->note)
            <p class="mt-4 border-t border-line pt-4 text-sm text-ink">{{ $cell->note }}</p>
        @endif
        <div class="mt-4 flex flex-wrap gap-2">
            <a href="{{ route('cells.labels', ['warehouse' => $cell->warehouse_id, 'cells' => [$cell->id]]) }}" class="btn btn-secondary"><x-icon name="printer" class="size-4" /> {{ __('cells.actions.print_label') }}</a>
        </div>
    </header>

    <section class="card" data-cell-serials>
        <h3 class="border-b border-line p-4 font-semibold text-ink">{{ __('cells.show.serials') }} ({{ $this->serials->count() }})</h3>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-line text-sm">
                <thead class="bg-sidebar text-left text-xs font-semibold tracking-wide text-sidebar-text uppercase">
                    <tr>
                        <th scope="col" class="px-4 py-3">{{ __('stock.fields.serial') }}</th>
                        <th scope="col" class="px-4 py-3">{{ __('stock.fields.item') }}</th>
                        <th scope="col" class="px-4 py-3">{{ __('common.status') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line bg-surface">
                    @forelse ($this->serials as $serial)
                        <tr wire:key="cs-{{ $serial->id }}">
                            <td class="px-4 py-3">
                                @can('view', $serial)
                                    <a href="{{ route('serials.show', $serial) }}" wire:navigate class="font-mono font-medium text-ink hover:text-brand-700 hover:underline">{{ $serial->serial_normalized }}</a>
                                @else
                                    <span class="font-mono">{{ $serial->serial_normalized }}</span>
                                @endcan
                            </td>
                            <td class="px-4 py-3 text-ink">{{ $serial->item?->name }} <span class="block font-mono text-xs text-muted">{{ $serial->item?->sku }}</span></td>
                            <td class="px-4 py-3">@php([$tone, $icon] = $serial->status->badge())<x-badge :tone="$tone" :icon="$icon">{{ $serial->status->label() }}</x-badge></td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="p-0"><x-empty-state :title="__('cells.show.serials_empty')" icon="items" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="card" data-cell-quantities>
        <h3 class="border-b border-line p-4 font-semibold text-ink">{{ __('cells.show.quantities') }}</h3>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-line text-sm">
                <thead class="bg-sidebar text-left text-xs font-semibold tracking-wide text-sidebar-text uppercase">
                    <tr>
                        <th scope="col" class="px-4 py-3">{{ __('stock.fields.item') }}</th>
                        <th scope="col" class="px-4 py-3 text-right">{{ __('stock.fields.quantity') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line bg-surface">
                    @forelse ($this->stocks as $stock)
                        <tr wire:key="cq-{{ $stock->id }}">
                            <td class="px-4 py-3 text-ink">{{ $stock->item?->name }} <span class="block font-mono text-xs text-muted">{{ $stock->item?->sku }}</span></td>
                            <td class="px-4 py-3 text-right text-ink tabular-nums">{{ \App\Support\Quantity::trimmed((string) $stock->quantity) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="2" class="p-0"><x-empty-state :title="__('cells.show.quantities_empty')" icon="items" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="card" data-cell-movements>
        <div class="border-b border-line p-4">
            <h3 class="font-semibold text-ink">{{ __('cells.show.movements') }}</h3>
            <p class="mt-1 text-sm text-muted">{{ __('cells.show.movements_hint', ['count' => \App\Livewire\Stock\CellShow::MOVEMENT_LIMIT]) }}</p>
        </div>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-line text-sm">
                <thead class="bg-sidebar text-left text-xs font-semibold tracking-wide text-sidebar-text uppercase">
                    <tr>
                        <th scope="col" class="px-4 py-3">{{ __('cells.fields.when') }}</th>
                        <th scope="col" class="px-4 py-3">{{ __('cells.fields.who') }}</th>
                        <th scope="col" class="px-4 py-3">{{ __('stock.fields.item') }}</th>
                        <th scope="col" class="px-4 py-3">{{ __('stock.fields.serial') }}</th>
                        <th scope="col" class="px-4 py-3">{{ __('cells.fields.from_to') }}</th>
                        <th scope="col" class="px-4 py-3 text-right">{{ __('stock.fields.quantity') }}</th>
                        <th scope="col" class="px-4 py-3">{{ __('cells.fields.reason') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line bg-surface">
                    @forelse ($this->movements as $movement)
                        <tr wire:key="cm-{{ $movement->id }}">
                            <td class="px-4 py-3 whitespace-nowrap text-ink"><time datetime="{{ $movement->created_at?->toIso8601String() }}">{{ $movement->created_at?->setTimezone($timezone)->translatedFormat($dateTimeFormat) }}</time></td>
                            <td class="px-4 py-3 text-ink">{{ $movement->causer?->name ?? __('activity.system') }}</td>
                            <td class="px-4 py-3 text-ink">{{ $movement->item?->name }}</td>
                            <td class="px-4 py-3 font-mono text-ink">{{ $movement->serial?->serial_normalized ?? '—' }}</td>
                            <td class="px-4 py-3 font-mono whitespace-nowrap text-ink">{{ $movement->fromCell?->code ?? '—' }} &rarr; {{ $movement->toCell?->code ?? '—' }}</td>
                            <td class="px-4 py-3 text-right text-ink tabular-nums">{{ \App\Support\Quantity::trimmed((string) $movement->quantity) }}</td>
                            <td class="px-4 py-3 text-ink">{{ in_array($movement->reason, ['placed', 'moved', 'picked', 'removed'], true) ? __('cells.reasons.'.$movement->reason) : $movement->reason }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="p-0"><x-empty-state :title="__('cells.show.movements_empty')" icon="clock" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
