{{--
    COMPONENT: <x-flash />. REFERENCE MIRROR of resources/views/components/flash.blade.php (already in the app).

    Place it once per page, right after the back link / intro row (and inside a modal if the modal
    performs actions). It renders session('status') (success / info) and session('error').

    In Livewire actions:
        session()->flash('status', __('widgets.flash.saved'));   // then redirect or let the component re-render
        session()->flash('error', __('widgets.flash.locked'));

    Success = white box with a red left rule (role="status"); error = red tinted box with a warning
    icon (role="alert"). Messages are always translated keys, never raw exception text.

    Other inline alerts used across pages (no component, copy the markup):
        Attention:  <div class="flex items-center gap-2 rounded-md border border-brand-600 bg-brand-50 px-4 py-3 text-sm text-brand-800" role="status"><x-icon name="warning" class="size-4 shrink-0" /> ...</div>
        Neutral:    <div class="flex items-center gap-2 rounded-md border border-line-strong bg-surface px-4 py-3 text-sm text-ink" role="status"><x-icon name="archive" class="size-4" /> ...</div>
        Hint row:   <p class="flex items-center gap-2 border-b border-line bg-neutral-50 px-6 py-2 text-sm text-muted"><x-icon name="warning" class="size-4" /> ...</p>
--}}
@if (session('status'))
    <div {{ $attributes->merge(['class' => 'rounded-md border border-line border-l-4 border-l-brand-600 bg-surface px-4 py-3 text-sm text-ink shadow-sm']) }} role="status">
        {{ session('status') }}
    </div>
@endif
@if (session('error'))
    <div {{ $attributes->merge(['class' => 'flex items-center gap-2 rounded-md border border-brand-600 bg-brand-50 px-4 py-3 text-sm text-brand-800 shadow-sm']) }} role="alert" data-flash-error>
        <x-icon name="warning" class="size-4 shrink-0" /> {{ session('error') }}
    </div>
@endif
