{{--
    COMPONENT: <x-empty-state>. REFERENCE MIRROR of resources/views/components/empty-state.blade.php (already in the app).

    Use for: empty list, no search results, empty tab, empty timeline, "no access to this section".
        In a table:   <tr><td colspan="N" class="p-0"><x-empty-state ... /></td></tr>
        In a list:    <li><x-empty-state ... /></li>
        In a card:    directly inside the .card / tab panel.

        <x-empty-state :title="__('widgets.empty')" :description="__('widgets.empty_hint')" icon="items">
            @can('create', \App\Models\Widget::class)
                <a href="{{ route('widgets.create') }}" wire:navigate class="btn btn-primary"><x-icon name="plus" class="size-4" /> {{ __('widgets.new') }}</a>
            @endcan
        </x-empty-state>

    icon: any name from components/icon.blade.php (items, leads, offers, orders, agreements, customers,
    contact, clock, lock, archive, warning, ...). For a permission-denied block use icon="lock" and a
    title such as __('widgets.no_access'); for small inline empties (sub-lists in a side card) the panel
    uses a plain <p class="text-sm text-muted"> instead.
--}}
@props(['title', 'description' => null, 'icon' => 'items'])

<div {{ $attributes->merge(['class' => 'flex flex-col items-center px-6 py-10 text-center']) }}>
    <span class="mb-3 grid size-12 place-items-center rounded-full bg-sidebar text-ink" aria-hidden="true">
        <x-icon :name="$icon" class="size-6" />
    </span>
    <p class="text-base font-semibold text-ink">{{ $title }}</p>
    @if ($description)
        <p class="mt-1 max-w-md text-sm text-muted">{{ $description }}</p>
    @endif
    @if (! $slot->isEmpty())
        <div class="mt-4">{{ $slot }}</div>
    @endif
</div>
