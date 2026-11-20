{{--
    TEMPLATE: list page (index). Mirrors livewire/leads/index, livewire/offers/index, livewire/stock/serials.
    Copy to resources/views/livewire/{module}/index.blade.php and replace:
        widgets / Widget / widget  ->  your module (lang file, model, route prefix)
    Every visible string is a translation key in lang/{uz,ru,en}/widgets.php (or common.php for shared words).

    Livewire class (app/Livewire/Widgets/Index.php), pattern from App\Livewire\Leads\Index:

        #[Layout('layouts.app')]
        class Index extends Component
        {
            use WithPagination;

            #[Url(except: '')]
            public string $search = '';

            #[Url(except: '')]
            public string $status = '';

            #[Url(except: '')]
            public string $owner = '';            // '' = anyone, 'mine', or a user id

            public function mount(): void
            {
                $this->authorize('viewAny', Widget::class);
            }

            public function updated(string $property): void
            {
                if (in_array($property, ['search', 'status', 'owner'], true)) {
                    $this->resetPage();
                }
            }

            public function resetFilters(): void
            {
                $this->reset(['search', 'status', 'owner']);
                $this->resetPage();
            }

            #[Computed]
            public function widgets(): LengthAwarePaginator
            {
                return Widget::query()->visibleTo(auth()->user())->with([...])->...->paginate(config('crm.per_page'));
            }

            public function render(): View
            {
                return view('livewire.widgets.index', ['statuses' => WidgetStatus::options()])
                    ->title(__('widgets.title'));
            }
        }

    Rules applied below:
    - Page stack space-y-6: intro + primary action row, <x-flash />, one .card holding filters + table + pagination.
    - Filter bar: role="search", every control has a label (sr-only when the placeholder/first option
      already says what it is). Search uses wire:model.live.debounce.300ms; selects wire:model.live.
      Visible small labels (text-xs text-muted) only for fields whose meaning is not obvious (date ranges).
    - Loading: the table wrapper dims (wire:loading.class="opacity-60") for the filter/paging targets.
    - Table: thead bg-sidebar (silver) uppercase xs; rows hover:bg-brand-50/40; wire:key on every row.
      The record number links to the detail page (font-mono). Secondary columns hide below md/lg
      (hidden md:table-cell); the wrapper scrolls horizontally on small screens (overflow-x-auto).
    - Money: text-right whitespace-nowrap tabular-nums, formatted by the model ($model->money(...)->format()).
      Dates: ->translatedFormat(\App\Enums\Locale::current()->dateFormat()). Missing values: an em dash.
    - Status: domain badge component (text + icon), never colour alone.
    - Empty: <x-empty-state> inside a full-width cell, with the create action when allowed.
    - Permission: create button under @can; the route/mount authorizes viewAny, the query scopes visibility.
    - Long text: max-w-xs + truncate in the main text column; break-words elsewhere.
    - Bulk actions: the panel has none today. Do not add checkboxes/bulk bars without a spec.
--}}
<div class="space-y-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <p class="text-sm text-muted">{{ __('widgets.intro') }}</p>
        @can('create', \App\Models\Widget::class)
            <a href="{{ route('widgets.create') }}" wire:navigate class="btn btn-primary shrink-0">
                <x-icon name="plus" class="size-4" /> {{ __('widgets.new') }}
            </a>
        @endcan
    </div>

    <x-flash />

    <div class="card">
        {{-- Filters. Grid columns: one track per control; search gets 2fr. --}}
        <div class="grid gap-3 border-b border-line p-4 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_auto_auto] lg:items-end" role="search">
            <div>
                <label for="search" class="sr-only">{{ __('common.search') }}</label>
                <input wire:model.live.debounce.300ms="search" id="search" type="search" placeholder="{{ __('widgets.search_placeholder') }}" class="form-input">
            </div>
            <div>
                <label for="status-filter" class="sr-only">{{ __('common.status') }}</label>
                <select wire:model.live="status" id="status-filter" class="form-input">
                    <option value="">{{ __('common.all_statuses') }}</option>
                    @foreach ($statuses as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="owner-filter" class="sr-only">{{ __('widgets.fields.owner') }}</label>
                <select wire:model.live="owner" id="owner-filter" class="form-input">
                    <option value="">{{ __('widgets.filters.any_owner') }}</option>
                    <option value="mine">{{ __('widgets.filters.mine') }}</option>
                    @foreach ($this->owners as $ownerOption)
                        <option value="{{ $ownerOption->id }}" wire:key="owner-{{ $ownerOption->id }}">{{ $ownerOption->name }}</option>
                    @endforeach
                </select>
            </div>
            {{-- Checkbox filter (e.g. "stale only"). --}}
            <label class="flex items-center gap-2 text-sm text-ink lg:pb-2">
                <input wire:model.live="overdue" type="checkbox" class="size-4 accent-brand-600">
                {{ __('widgets.filters.overdue') }}
            </label>
            <button type="button" wire:click="resetFilters" class="btn btn-secondary">{{ __('common.reset_filters') }}</button>
        </div>

        <div class="overflow-x-auto" wire:loading.class="opacity-60" wire:target="search,status,owner,overdue,resetFilters,gotoPage,nextPage,previousPage">
            <table class="min-w-full divide-y divide-line text-sm">
                <thead class="bg-sidebar text-left text-xs font-semibold tracking-wide text-sidebar-text uppercase">
                    <tr>
                        <th scope="col" class="px-4 py-3">{{ __('widgets.fields.number') }}</th>
                        <th scope="col" class="px-4 py-3">{{ __('widgets.fields.customer') }}</th>
                        <th scope="col" class="px-4 py-3">{{ __('common.status') }}</th>
                        <th scope="col" class="px-4 py-3 text-right">{{ __('widgets.fields.total') }}</th>
                        <th scope="col" class="hidden px-4 py-3 md:table-cell">{{ __('widgets.fields.owner') }}</th>
                        <th scope="col" class="hidden px-4 py-3 lg:table-cell">{{ __('widgets.fields.updated') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line bg-surface">
                    @forelse ($this->widgets as $widget)
                        <tr wire:key="widget-{{ $widget->id }}" class="hover:bg-brand-50/40">
                            <td class="px-4 py-3 whitespace-nowrap">
                                <a href="{{ route('widgets.show', $widget) }}" wire:navigate class="font-mono font-medium text-ink hover:text-brand-700 hover:underline">{{ $widget->number }}</a>
                            </td>
                            <td class="max-w-xs px-4 py-3">
                                <span class="block truncate font-medium text-ink">{{ $widget->customer?->name }}</span>
                                @if ($widget->customer?->tax_id)
                                    <span class="block font-mono text-xs text-muted">{{ $widget->customer->tax_id }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <div class="flex flex-wrap gap-1">
                                    <x-widgets.status-badge :status="$widget->status" />
                                    @if ($widget->isOverdue())
                                        <x-badge tone="danger-outline" icon="clock" data-overdue>{{ __('widgets.overdue') }}</x-badge>
                                    @endif
                                </div>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap tabular-nums text-ink">{{ $widget->money($widget->gross_minor)->format() }}</td>
                            <td class="hidden px-4 py-3 whitespace-nowrap text-ink md:table-cell">{{ $widget->owner?->name ?? '—' }}</td>
                            <td class="hidden px-4 py-3 whitespace-nowrap text-muted lg:table-cell">{{ $widget->updated_at?->translatedFormat(\App\Enums\Locale::current()->dateFormat()) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="p-0">
                                <x-empty-state :title="__('widgets.empty')" :description="__('widgets.empty_hint')" icon="items">
                                    @can('create', \App\Models\Widget::class)
                                        <a href="{{ route('widgets.create') }}" wire:navigate class="btn btn-primary"><x-icon name="plus" class="size-4" /> {{ __('widgets.new') }}</a>
                                    @endcan
                                </x-empty-state>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Livewire's paginator view (Tailwind), only when there is more than one page. --}}
        @if ($this->widgets->hasPages())
            <div class="border-t border-line p-4">{{ $this->widgets->links() }}</div>
        @endif
    </div>
</div>
