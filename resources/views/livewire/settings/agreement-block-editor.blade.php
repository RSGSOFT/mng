<div class="space-y-6">
    @php($block = $this->block)
    <a href="{{ route('settings.agreement-blocks') }}" wire:navigate class="link text-sm">&larr; {{ __('agreements.blocks.back') }}</a>

    <x-flash />

    <header class="card space-y-4 p-5">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0">
                <p class="font-mono text-sm text-muted">{{ $block->code }}</p>
                <h2 class="text-xl font-semibold break-words text-ink">{{ $block->displayName(app()->getLocale()) }}</h2>
                @unless ($block->is_active) <x-badge tone="outline">{{ __('agreements.blocks.inactive') }}</x-badge> @endunless
            </div>
            <button type="button" wire:click="toggleActive" class="btn btn-secondary btn-sm" data-action="toggle-block">{{ $block->is_active ? __('agreements.templates.deactivate') : __('agreements.templates.activate') }}</button>
        </div>
        <form wire:submit="saveBlock" class="grid gap-4 border-t border-line pt-4 sm:grid-cols-[1fr_1fr_auto] sm:items-end" novalidate>
            <div>
                <label for="blk-kind" class="form-label">{{ __('agreements.blocks.kind') }}</label>
                <select wire:model="kind" id="blk-kind" class="form-input">
                    @foreach ($kinds as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
                @error('kind') <p class="form-error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="blk-position" class="form-label">{{ __('agreements.blocks.position') }}</label>
                <input wire:model="position" id="blk-position" type="number" min="0" max="9999" class="form-input">
                @error('position') <p class="form-error">{{ $message }}</p> @enderror
            </div>
            <button type="submit" class="btn btn-secondary" wire:loading.attr="disabled">{{ __('common.save') }}</button>
        </form>
    </header>

    <div x-data="tabList" @keydown="onKey" role="tablist" aria-label="{{ __('agreements.blocks.languages') }}" class="flex gap-1 border-b border-line">
        @foreach ($locales as $option)
            <button type="button" role="tab" aria-selected="{{ $locale === $option->value ? 'true' : 'false' }}" wire:click="switchLocale('{{ $option->value }}')" wire:key="loc-{{ $option->value }}"
                    @class(['-mb-px border-b-2 px-4 py-2.5 text-sm font-semibold', 'border-brand-600 text-ink' => $locale === $option->value, 'border-transparent text-muted hover:text-ink' => $locale !== $option->value])>{{ $option->label() }}</button>
        @endforeach
    </div>

    <div class="grid gap-6 lg:grid-cols-[2fr_1fr]">
        <section class="card space-y-4 p-5" aria-labelledby="variants-title">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h3 id="variants-title" class="font-semibold text-ink">{{ __('agreements.blocks.variants') }}</h3>
                <button type="button" wire:click="newVariant" class="btn btn-secondary btn-sm" data-action="new-variant"><x-icon name="plus" class="size-4" /> {{ __('agreements.blocks.new_variant') }}</button>
            </div>
            <p class="text-xs text-muted">{{ __('agreements.blocks.variants_help') }}</p>

            <ul class="divide-y divide-line" data-variants>
                @forelse ($this->variants as $item)
                    <li class="flex flex-wrap items-center justify-between gap-3 py-3 text-sm" wire:key="variant-{{ $item->id }}">
                        <div class="min-w-0">
                            <p class="font-medium break-words text-ink"><span class="font-mono text-xs text-muted">{{ $item->position }}.</span> {{ $item->name }}</p>
                            <div class="mt-1 flex flex-wrap gap-2">
                                @if ($item->is_default) <x-badge tone="dark" icon="star">{{ __('agreements.blocks.default') }}</x-badge> @endif
                                @unless ($item->is_active) <x-badge tone="outline">{{ __('agreements.blocks.inactive') }}</x-badge> @endunless
                            </div>
                        </div>
                        <div class="flex shrink-0 flex-wrap gap-2">
                            @if (! $item->is_default && $item->is_active)
                                <button type="button" wire:click="makeDefault({{ $item->id }})" class="btn btn-secondary btn-sm">{{ __('agreements.blocks.make_default') }}</button>
                            @endif
                            <button type="button" wire:click="toggleVariant({{ $item->id }})" class="btn btn-secondary btn-sm">{{ $item->is_active ? __('agreements.templates.deactivate') : __('agreements.templates.activate') }}</button>
                            <button type="button" wire:click="editVariant({{ $item->id }})" class="btn btn-secondary btn-sm">{{ __('agreements.blocks.edit_variant') }}</button>
                        </div>
                    </li>
                @empty
                    <li><x-empty-state :title="__('agreements.blocks.no_variants_in_language')" icon="agreements" /></li>
                @endforelse
            </ul>

            @if ($editing !== 0)
                <form wire:submit="saveVariant" class="space-y-4 rounded-md border-2 border-brand-600 p-4" novalidate data-variant-form>
                    <h4 class="font-semibold text-ink">{{ $editing === -1 ? __('agreements.blocks.new_variant') : __('agreements.blocks.edit_variant') }}</h4>
                    <div class="grid gap-4 sm:grid-cols-[2fr_1fr]">
                        <div>
                            <label for="v-name" class="form-label">{{ __('agreements.blocks.variant_name') }}</label>
                            <input wire:model="variant.name" id="v-name" type="text" class="form-input">
                            <p class="mt-1 text-xs text-muted">{{ __('agreements.blocks.variant_name_help') }}</p>
                            @error('variant.name') <p class="form-error">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="v-position" class="form-label">{{ __('agreements.blocks.variant_position') }}</label>
                            <input wire:model="variant.position" id="v-position" type="number" min="1" max="999" class="form-input">
                            <p class="mt-1 text-xs text-muted">{{ __('agreements.blocks.variant_position_help') }}</p>
                            @error('variant.position') <p class="form-error">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <div>
                        <label for="v-title" class="form-label">{{ __('agreements.blocks.variant_title') }} @unless ($block->kind->isNumbered()) <span class="text-xs font-normal text-muted">({{ __('common.optional') }})</span> @endunless</label>
                        <input wire:model="variant.title" id="v-title" type="text" class="form-input">
                        @error('variant.title') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="v-body" class="form-label">{{ __('agreements.blocks.variant_body') }}</label>
                        <textarea wire:model.live.debounce.800ms="variant.body" id="v-body" rows="14" class="form-input text-sm" data-variant-body></textarea>
                        <p class="mt-1 text-xs text-muted">{{ $block->kind->isNumbered() ? __('agreements.blocks.body_help_numbered') : __('agreements.blocks.body_help_plain') }}</p>
                        @error('variant.body') <p class="form-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="flex flex-wrap gap-x-6 gap-y-2">
                        <label class="flex items-center gap-2 text-sm text-ink"><input type="checkbox" wire:model="variant.is_default" class="size-4 accent-brand-600"> {{ __('agreements.blocks.is_default') }}</label>
                        <label class="flex items-center gap-2 text-sm text-ink"><input type="checkbox" wire:model="variant.is_active" class="size-4 accent-brand-600"> {{ __('agreements.blocks.is_active') }}</label>
                    </div>
                    @if ($this->lint !== [])
                        <ul class="space-y-1 rounded-md border border-brand-600 bg-brand-50 px-3 py-2 text-sm text-brand-800" role="alert" data-lint>
                            @foreach ($this->lint as $problem)
                                <li wire:key="lint-{{ $loop->index }}">{{ __('agreements.validation.template_'.$problem['key'], $problem['params']) }}</li>
                            @endforeach
                        </ul>
                    @endif
                    <div class="flex justify-end gap-2">
                        <button type="button" wire:click="closeVariant" class="btn btn-secondary">{{ __('common.cancel') }}</button>
                        <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" data-action="save-variant">{{ __('common.save') }}</button>
                    </div>
                </form>
            @endif
        </section>

        <aside class="card p-5">
            <h3 class="font-semibold text-ink">{{ __('agreements.templates.variables') }}</h3>
            <p class="mt-1 text-xs text-muted">{{ __('agreements.templates.variables_help') }}</p>
            <ul class="mt-3 space-y-1 text-xs">
                @foreach ($variableKeys as $key)
                    <li wire:key="var-{{ $key }}"><code class="font-mono text-ink">{{ "\u{7B}\u{7B} ".$key." \u{7D}\u{7D}" }}</code> <span class="text-muted">{{ __('agreements.variables.'.str_replace('.', '_', $key)) }}</span></li>
                @endforeach
            </ul>
        </aside>
    </div>
</div>
