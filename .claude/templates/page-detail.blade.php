{{--
    TEMPLATE: detail (show) page. Mirrors livewire/orders/show, livewire/customers/show, livewire/leads/show.
    Copy to resources/views/livewire/{module}/show.blade.php; replace widgets / Widget / widget.

    Livewire class:
        #[Layout('layouts.app')]
        - mount(Widget $widget): authorize('view'), keep the id; #[Computed] widget() reloads with relations.
        - public string $tab = 'lines';   (optionally #[Url] so a tab can be linked)
        - public string $panel = '';      openPanel(string $name) / closePanel(); one inline panel at a time.
        - every action method: $this->authorize(...) first, then the domain service/action,
          then session()->flash('status', __('widgets.flash.<action>')) and closePanel().
        - render(): ->title($widget->number) or ->title(__('widgets.title')).

    Layout of the page (space-y-6):
    1. Back link.          2. <x-flash />.          3. State banners (archived, deleted in 1C, holds).
    4. Header card: number (font-mono muted) + h2 record name (links to parent when allowed),
       badge row (status + secondary markers), action buttons (each under @can), key facts <dl>.
    5. Inline action panel (components/action-panel) for actions that need input (cancel reason, assign).
       One-click actions use wire:confirm with a translated question instead.
    6. Tabs (role="tablist", server-side $tab) or, for short records, a 2/3 + 1/3 grid with an <aside>
       (leads/show). Tab panel = .card.
    7. Timeline: <x-activity-log :entries="$this->activities" /> for change logs, or a custom <ol>
       (leads/show) when status transitions and notes must be merged.

    Rules: actions follow the workflow order, primary (red) for the next step, secondary for the rest,
    danger-outline for destructive/closing. Print opens /print in a new tab (target=_blank rel=noopener).
    Money right-aligned, whitespace-nowrap, tabular-nums; totals as a <dl> summary under the table.
--}}
<div class="space-y-6">
    @php
        $widget = $this->widget;
        $user = auth()->user();
        $dateFormat = \App\Enums\Locale::current()->dateFormat();
        $dateTimeFormat = \App\Enums\Locale::current()->dateTimeFormat();
        $tabs = ['lines' => __('widgets.tabs.lines'), 'details' => __('widgets.tabs.details'), 'activity' => __('activity.title')];
    @endphp

    <a href="{{ route('widgets.index') }}" wire:navigate class="link text-sm">&larr; {{ __('widgets.back') }}</a>

    <x-flash />

    {{-- State banners: neutral (archived) vs attention (red). Icon + text, role="status". --}}
    @if ($widget->trashed())
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-md border border-line-strong bg-surface px-4 py-3 text-sm text-ink" role="status">
            <span class="flex items-center gap-2"><x-icon name="archive" class="size-4" /> {{ __('widgets.archived_banner') }}</span>
            @can('restore', $widget)
                <button type="button" wire:click="restore" class="btn btn-dark btn-sm">{{ __('common.restore') }}</button>
            @endcan
        </div>
    @elseif ($widget->needsAttention())
        <div class="flex items-center gap-2 rounded-md border border-brand-600 bg-brand-50 px-4 py-3 text-sm text-brand-800" role="status">
            <x-icon name="warning" class="size-4 shrink-0" /> {{ __('widgets.attention_banner') }}
        </div>
    @endif

    <header class="card p-6">
        <div class="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
            <div class="min-w-0">
                <p class="font-mono text-sm text-muted">{{ $widget->number }}</p>
                <h2 class="text-2xl font-semibold tracking-tight break-words text-ink">
                    @can('view', $widget->customer)
                        <a href="{{ route('customers.show', $widget->customer) }}" wire:navigate class="hover:text-brand-700 hover:underline">{{ $widget->customer?->name }}</a>
                    @else
                        {{ $widget->customer?->name }}
                    @endcan
                </h2>
                <div class="mt-3 flex flex-wrap gap-2">
                    <x-widgets.status-badge :status="$widget->status" />
                    @if ($widget->isOverdue())
                        <x-badge tone="danger-outline" icon="clock">{{ __('widgets.overdue') }}</x-badge>
                    @endif
                </div>
            </div>

            <div class="flex shrink-0 flex-wrap gap-2" data-widget-actions>
                @can('approve', $widget)
                    <button type="button" wire:click="approve" wire:confirm="{{ __('widgets.confirm_approve') }}" wire:loading.attr="disabled" class="btn btn-primary" data-action="approve">{{ __('widgets.actions.approve') }}</button>
                @endcan
                @can('update', $widget)
                    <a href="{{ route('widgets.edit', $widget) }}" wire:navigate class="btn btn-secondary">{{ __('common.edit') }}</a>
                @endcan
                @can('print', $widget)
                    <a href="{{ route('widgets.print', $widget) }}" target="_blank" rel="noopener" class="btn btn-secondary"><x-icon name="printer" class="size-4" /> {{ __('widgets.actions.print') }}</a>
                @endcan
                @can('cancel', $widget)
                    <button type="button" wire:click="openPanel('cancel')" class="btn btn-danger-outline" data-action="cancel">{{ __('widgets.actions.cancel') }}</button>
                @endcan
            </div>
        </div>

        {{-- Key facts. dt: xs uppercase muted; dd: mt-1 ink. Money dd is font-semibold. --}}
        <dl class="mt-6 grid gap-x-6 gap-y-4 border-t border-line pt-6 text-sm sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <dt class="text-xs font-medium tracking-wide text-muted uppercase">{{ __('widgets.fields.total') }}</dt>
                <dd class="mt-1 font-semibold tabular-nums text-ink">{{ $widget->money($widget->gross_minor)->format() }}</dd>
                <dd class="text-xs text-muted">{{ __('widgets.net_vat', ['net' => $widget->money($widget->net_minor)->format(), 'vat' => $widget->money($widget->vat_minor)->format()]) }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium tracking-wide text-muted uppercase">{{ __('widgets.fields.owner') }}</dt>
                <dd class="mt-1 text-ink">{{ $widget->owner?->name ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium tracking-wide text-muted uppercase">{{ __('widgets.fields.due_on') }}</dt>
                <dd class="mt-1 text-ink">{{ $widget->due_on?->translatedFormat($dateFormat) ?? '—' }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium tracking-wide text-muted uppercase">{{ __('widgets.fields.created') }}</dt>
                <dd class="mt-1 text-ink">{{ $widget->created_at?->translatedFormat($dateTimeFormat) }}</dd>
            </div>
            @if ($widget->notes)
                <div class="sm:col-span-2 lg:col-span-4">
                    <dt class="text-xs font-medium tracking-wide text-muted uppercase">{{ __('widgets.fields.notes') }}</dt>
                    <dd class="mt-1 whitespace-pre-line break-words text-ink">{{ $widget->notes }}</dd>
                </div>
            @endif
        </dl>
    </header>

    {{-- Inline action panel (see components/action-panel.blade.php for the full pattern). --}}
    @if ($panel === 'cancel')
        <section class="card border-2 border-brand-600 p-5" aria-labelledby="panel-title" data-panel="cancel">
            <h3 id="panel-title" class="font-semibold text-ink">{{ __('widgets.panels.cancel') }}</h3>
            <div class="mt-4">
                <label for="p-reason" class="form-label">{{ __('widgets.fields.cancel_reason') }}</label>
                <textarea wire:model="reason" id="p-reason" rows="2" class="form-input" autofocus></textarea>
                @error('reason') <p class="form-error">{{ $message }}</p> @enderror
            </div>
            <div class="mt-4 flex justify-end gap-3">
                <button type="button" wire:click="closePanel" class="btn btn-secondary">{{ __('common.cancel') }}</button>
                <button type="button" wire:click="cancel" class="btn btn-danger-outline" wire:loading.attr="disabled" wire:target="cancel">{{ __('widgets.panels.confirm_cancel') }}</button>
            </div>
        </section>
    @endif

    <div>
        <div role="tablist" aria-label="{{ __('widgets.tabs.label') }}" class="flex gap-1 overflow-x-auto border-b border-line">
            @foreach ($tabs as $key => $label)
                <button type="button" role="tab" id="tab-{{ $key }}" aria-controls="panel-{{ $key }}" aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                        wire:click="$set('tab', '{{ $key }}')" wire:key="tab-{{ $key }}"
                        @class(['-mb-px border-b-2 px-4 py-2.5 text-sm font-semibold whitespace-nowrap', 'border-brand-600 text-ink' => $tab === $key, 'border-transparent text-muted hover:text-ink' => $tab !== $key])>
                    {{ $label }}
                    @if ($key === 'lines')
                        <span class="ml-1 rounded-full bg-sidebar px-1.5 text-xs text-ink">{{ $widget->lines->count() }}</span>
                    @endif
                </button>
            @endforeach
        </div>

        @if ($tab === 'lines')
            <section id="panel-lines" role="tabpanel" aria-labelledby="tab-lines" class="card mt-4 p-5">
                @if ($widget->lines->isEmpty())
                    <x-empty-state :title="__('widgets.no_lines')" icon="items" />
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-line text-sm" data-widget-lines>
                            <thead class="text-left text-xs font-semibold tracking-wide text-muted uppercase">
                                <tr>
                                    <th scope="col" class="py-2 pr-3">#</th>
                                    <th scope="col" class="py-2 pr-3">{{ __('widgets.lines.name') }}</th>
                                    <th scope="col" class="py-2 pr-3 text-right">{{ __('widgets.lines.quantity') }}</th>
                                    <th scope="col" class="py-2 pr-3 text-right">{{ __('widgets.lines.price') }}</th>
                                    <th scope="col" class="py-2 text-right">{{ __('widgets.lines.total') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-line">
                                @foreach ($widget->lines as $line)
                                    <tr wire:key="line-{{ $line->id }}">
                                        <td class="py-2 pr-3 align-top text-muted">{{ $loop->iteration }}</td>
                                        <td class="py-2 pr-3 align-top">
                                            <span class="break-words text-ink">{{ $line->name }}</span>
                                            <span class="block font-mono text-xs text-muted">{{ $line->sku }}</span>
                                        </td>
                                        <td class="py-2 pr-3 text-right align-top whitespace-nowrap tabular-nums">{{ \App\Support\Quantity::trimmed((string) $line->quantity) }} {{ $line->unit_name }}</td>
                                        <td class="py-2 pr-3 text-right align-top whitespace-nowrap tabular-nums">{{ $widget->money($line->unit_price_minor)->format() }}</td>
                                        <td class="py-2 text-right align-top whitespace-nowrap tabular-nums">{{ $widget->money($line->line_gross_minor)->format() }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    {{-- Totals summary (offers/builder pattern): label left, amount right, final row bold with a rule. --}}
                    <dl class="mt-4 ml-auto max-w-sm space-y-2 text-sm" data-widget-totals>
                        <div class="flex justify-between gap-3"><dt class="text-muted">{{ __('widgets.totals.net') }}</dt><dd class="tabular-nums text-ink">{{ $widget->money($widget->net_minor)->format() }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-muted">{{ __('widgets.totals.vat') }}</dt><dd class="tabular-nums text-ink">{{ $widget->money($widget->vat_minor)->format() }}</dd></div>
                        <div class="flex justify-between gap-3 border-t border-line pt-2 font-semibold"><dt class="text-ink">{{ __('widgets.totals.total') }}</dt><dd class="tabular-nums text-ink">{{ $widget->money($widget->gross_minor)->format() }}</dd></div>
                    </dl>
                @endif
            </section>
        @elseif ($tab === 'details')
            <section id="panel-details" role="tabpanel" aria-labelledby="tab-details" class="card mt-4">
                <dl class="grid gap-x-6 gap-y-4 p-6 text-sm sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ([
                        'tax_id' => $widget->customer?->tax_id,
                        'contact' => $widget->contact?->fullName(),
                        'delivery_address' => $widget->delivery_address,
                    ] as $field => $value)
                        <div wire:key="dt-{{ $field }}">
                            <dt class="text-xs font-medium tracking-wide text-muted uppercase">{{ __('widgets.fields.'.$field) }}</dt>
                            <dd class="mt-1 break-words text-ink">{{ filled($value) ? $value : '—' }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>
        @else
            <section id="panel-activity" role="tabpanel" aria-labelledby="tab-activity" class="card mt-4">
                <x-activity-log :entries="$this->activities" />
            </section>
        @endif
    </div>
</div>
