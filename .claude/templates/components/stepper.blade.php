{{--
    PROPOSED, NOT IN THE PANEL. No page in resources/views renders a Lead -> Offer -> Order -> Agreement
    stepper today; the chain is shown as linked numbers + status badges (leads/show "Offers" card,
    orders/show header: offer link + order, payment and agreement badges). Do not add this to a page
    without a spec; if approved, create resources/views/components/workflow-stepper.blade.php from it.

    Usage:
        <x-workflow-stepper :steps="[
            ['label' => __('nav.leads'),      'state' => 'done',    'href' => route('leads.show', $lead),   'meta' => $lead->number],
            ['label' => __('nav.offers'),     'state' => 'done',    'href' => route('offers.show', $offer), 'meta' => $offer->displayNumber()],
            ['label' => __('nav.orders'),     'state' => 'current', 'href' => null,                         'meta' => $order->number],
            ['label' => __('nav.agreements'), 'state' => 'todo',    'href' => null,                         'meta' => null],
        ]" />
    Only pass href when the user may view the record (@can).

    States are text + icon + style (never colour alone): done = check icon, dark circle;
    current = red circle, aria-current="step", bold label; todo = outline circle, muted label.
    The state word is announced via sr-only text (keys workflow.step_done / step_current / step_todo).
    Vertical on mobile, horizontal from sm.
--}}
@props(['steps'])

<nav aria-label="{{ __('workflow.progress') }}" {{ $attributes }}>
    <ol class="flex flex-col gap-3 sm:flex-row sm:items-center sm:gap-0">
        @foreach ($steps as $step)
            @php($state = $step['state'] ?? 'todo')
            <li class="flex items-center gap-3 sm:flex-1" @if ($state === 'current') aria-current="step" @endif>
                <span @class([
                    'grid size-8 shrink-0 place-items-center rounded-full text-xs font-semibold',
                    'bg-ink text-white' => $state === 'done',
                    'bg-brand-600 text-white' => $state === 'current',
                    'border border-line-strong bg-surface text-muted' => $state === 'todo',
                ]) aria-hidden="true">
                    @if ($state === 'done') <x-icon name="check" class="size-4" /> @else {{ $loop->iteration }} @endif
                </span>
                <span class="min-w-0">
                    @if (! empty($step['href']))
                        <a href="{{ $step['href'] }}" wire:navigate class="block truncate text-sm font-semibold text-ink hover:text-brand-700 hover:underline">{{ $step['label'] }}</a>
                    @else
                        <span @class(['block truncate text-sm', 'font-semibold text-ink' => $state !== 'todo', 'text-muted' => $state === 'todo'])>{{ $step['label'] }}</span>
                    @endif
                    @if (! empty($step['meta'])) <span class="block font-mono text-xs text-muted">{{ $step['meta'] }}</span> @endif
                    <span class="sr-only">{{ __('workflow.step_'.$state) }}</span>
                </span>
                @unless ($loop->last)
                    <span class="mx-3 hidden h-px flex-1 bg-line sm:block" aria-hidden="true"></span>
                @endunless
            </li>
        @endforeach
    </ol>
</nav>
