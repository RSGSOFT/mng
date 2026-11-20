<section class="card p-5" aria-labelledby="constructor-title" data-blocks-editor>
    <h3 id="constructor-title" class="font-semibold text-ink">{{ __('agreements.constructor.title') }}</h3>
    <p class="mt-1 text-xs text-muted">{{ __('agreements.constructor.help') }}</p>

    @if ($error !== '')
        <p class="mt-3 rounded-md border border-brand-600 bg-brand-50 px-3 py-2 text-sm text-brand-800" role="alert" data-blocks-error>{{ $error }}</p>
    @endif

    <ol class="mt-4 divide-y divide-line rounded-md border border-line" wire:loading.class="opacity-60">
        @forelse ($this->rows as $row)
            @php($variants = $this->library->get($row['code'])?->variants ?? collect())
            <li class="space-y-3 px-3 py-3" wire:key="blk-{{ $row['code'] }}" data-block="{{ $row['code'] }}">
                <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                    <div class="min-w-0">
                        <p class="font-medium break-words text-ink">
                            @if ($row['number'] !== null) <span class="tabular-nums">{{ $row['number'] }}.</span> @endif
                            {{ $row['title'] ?: ($row['variant_name'] ?: $row['code']) }}
                        </p>
                        <div class="mt-1 flex flex-wrap items-center gap-2 text-xs text-muted">
                            <span>{{ $row['numbered'] ? __('agreements.block_kinds.numbered') : __('agreements.block_kinds.plain') }}</span>
                            @if ($row['variant_name']) <span>· {{ __('agreements.constructor.from_variant', ['name' => $row['variant_name']]) }}</span> @endif
                            @if ($row['edited']) <x-badge tone="danger-outline" icon="warning" data-edited>{{ __('agreements.constructor.edited') }}</x-badge> @endif
                        </div>
                    </div>
                    <div class="flex shrink-0 flex-wrap items-center gap-2">
                        @if ($variants->count() > 1 || ($variants->count() === 1 && (string) $variants->first()->id !== (string) $row['variant_id']))
                            <label for="variant-{{ $row['code'] }}" class="sr-only">{{ __('agreements.constructor.variant') }}</label>
                            <select wire:model.live="variantChoice.{{ $row['code'] }}" id="variant-{{ $row['code'] }}" class="form-input w-auto max-w-xs py-1 text-sm">
                                @unless ($variants->contains('id', $row['variant_id']))
                                    <option value="{{ $row['variant_id'] }}">{{ $row['variant_name'] ?? '—' }}</option>
                                @endunless
                                @foreach ($variants as $variant)
                                    <option value="{{ $variant->id }}">{{ $variant->name }}</option>
                                @endforeach
                            </select>
                        @endif
                        <button type="button" wire:click="startEdit('{{ $row['code'] }}')" class="btn btn-secondary btn-sm" data-action="edit-block">{{ __('agreements.constructor.edit') }}</button>
                        @if ($row['edited'] && $variants->contains('id', $row['variant_id']))
                            <button type="button" wire:click="resetBlock('{{ $row['code'] }}')" wire:confirm="{{ __('agreements.constructor.reset_confirm') }}" class="btn btn-secondary btn-sm" data-action="reset-block">{{ __('agreements.constructor.reset') }}</button>
                        @endif
                        <button type="button" wire:click="moveUp('{{ $row['code'] }}')" class="btn btn-secondary btn-sm" @disabled($loop->first) aria-label="{{ __('agreements.constructor.move_up') }}"><x-icon name="chevron-down" class="size-4 rotate-180" /></button>
                        <button type="button" wire:click="moveDown('{{ $row['code'] }}')" class="btn btn-secondary btn-sm" @disabled($loop->last) aria-label="{{ __('agreements.constructor.move_down') }}"><x-icon name="chevron-down" class="size-4" /></button>
                        <button type="button" wire:click="removeBlock('{{ $row['code'] }}')" wire:confirm="{{ __('agreements.constructor.remove_confirm') }}" class="btn btn-danger-outline btn-sm" aria-label="{{ __('agreements.constructor.remove') }}"><x-icon name="close" class="size-4" /></button>
                    </div>
                </div>

                @if ($editing === $row['code'])
                    <form wire:submit="saveEdit" class="space-y-3 rounded-md border-2 border-brand-600 p-3" novalidate data-block-form>
                        <div>
                            <label for="edit-title-{{ $row['code'] }}" class="form-label">{{ __('agreements.blocks.variant_title') }} @unless ($row['numbered']) <span class="text-xs font-normal text-muted">({{ __('common.optional') }})</span> @endunless</label>
                            <input wire:model="draft.title" id="edit-title-{{ $row['code'] }}" type="text" class="form-input">
                            @error('draft.title') <p class="form-error">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="edit-body-{{ $row['code'] }}" class="form-label">{{ __('agreements.blocks.variant_body') }}</label>
                            <textarea wire:model="draft.body" id="edit-body-{{ $row['code'] }}" rows="10" class="form-input text-sm"></textarea>
                            <p class="mt-1 text-xs text-muted">{{ $row['numbered'] ? __('agreements.blocks.body_help_numbered') : __('agreements.blocks.body_help_plain') }}</p>
                            @error('draft.body') <p class="form-error">{{ $message }}</p> @enderror
                        </div>
                        <p class="text-xs text-muted">{{ __('agreements.constructor.edit_help') }}</p>
                        <div class="flex justify-end gap-2">
                            <button type="button" wire:click="cancelEdit" class="btn btn-secondary">{{ __('common.cancel') }}</button>
                            <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" data-action="save-block">{{ __('common.save') }}</button>
                        </div>
                    </form>
                @endif
            </li>
        @empty
            <li class="px-3 py-3 text-sm text-muted">{{ __('agreements.constructor.no_blocks') }}</li>
        @endforelse
    </ol>

    @php($addable = $this->library->reject(fn ($block) => in_array($block->code, array_column($this->rows, 'code'), true)))
    @if ($addable->isNotEmpty())
        <form wire:submit="addBlock" class="mt-4 flex flex-wrap items-end gap-2" novalidate>
            <div class="min-w-0 flex-1">
                <label for="add-block" class="form-label">{{ __('agreements.constructor.add_block') }}</label>
                <select wire:model="blockToAdd" id="add-block" class="form-input">
                    <option value="">—</option>
                    @foreach ($addable as $block)
                        <option value="{{ $block->code }}">{{ $block->displayName($this->agreement->document_locale) }}</option>
                    @endforeach
                </select>
                @error('blockToAdd') <p class="form-error">{{ $message }}</p> @enderror
            </div>
            <button type="submit" class="btn btn-secondary" wire:loading.attr="disabled" data-action="add-block"><x-icon name="plus" class="size-4" /> {{ __('agreements.constructor.add') }}</button>
        </form>
    @endif
</section>
