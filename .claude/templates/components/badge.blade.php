{{--
    COMPONENT: <x-badge>. REFERENCE MIRROR of resources/views/components/badge.blade.php (already in the app;
    do not copy). Use it directly, or through a domain wrapper (components/status-badge.blade.php).

    Usage:
        <x-badge tone="danger-outline" icon="clock">{{ __('leads.stale') }}</x-badge>
        @php([$tone, $icon] = $serial->status->badge())
        <x-badge :tone="$tone" :icon="$icon">{{ $serial->status->label() }}</x-badge>

    Tone vocabulary (the whole palette; do not invent new tones or colours):
        red             bg-brand-600 text-white            needs attention / negative end state (lost, failed, duplicate)
        dark            bg-ink text-white                  settled / positive end state (converted, invoiced, closed, primary contact)
        silver          bg-sidebar text-ink                neutral in-progress (contacted, confirmed, synced, reserved)
        outline         border line-strong, white          draft / new / secondary marker (new, cancelled, archived, origin)
        danger-outline  border brand-600, text brand-700   warning marker next to a status (stale, overdue, void requested)

    Rule: meaning is never colour alone. Always a text label; add an icon (x-icon name) when the
    same tone is shared by several states. Status enums expose badge(): array{0: string, 1: ?string}
    returning [tone, icon], and label() returning the translated text.
--}}
@props(['tone' => 'silver', 'icon' => null])

@php
    $tones = [
        'red' => 'bg-brand-600 text-white',
        'dark' => 'bg-ink text-white',
        'silver' => 'bg-sidebar text-ink',
        'outline' => 'border border-line-strong bg-surface text-ink',
        'danger-outline' => 'border border-brand-600 bg-surface text-brand-700',
    ];
@endphp
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-semibold whitespace-nowrap '.($tones[$tone] ?? $tones['silver'])]) }}>
    @if ($icon) <x-icon :name="$icon" class="size-3.5" /> @endif
    {{ $slot }}
</span>
