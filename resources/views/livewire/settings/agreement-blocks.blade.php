<div class="space-y-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
        <p class="text-sm text-muted">{{ __('agreements.blocks.intro') }}</p>
        <button type="button" wire:click="$toggle('creating')" class="btn btn-primary shrink-0"><x-icon name="plus" class="size-4" /> {{ __('agreements.blocks.new') }}</button>
    </div>

    <x-flash />

    @if ($creating)
        <form wire:submit="create" class="card grid gap-4 p-5 sm:grid-cols-2" novalidate>
            <div>
                <label for="b-code" class="form-label">{{ __('agreements.blocks.code') }}</label>
                <input wire:model="code" id="b-code" type="text" class="form-input font-mono" placeholder="payment">
                @error('code') <p class="form-error">{{ $message }}</p> @enderror
            </div>
            <div>
                <label for="b-kind" class="form-label">{{ __('agreements.blocks.kind') }}</label>
                <select wire:model="kind" id="b-kind" class="form-input">
                    @foreach ($kinds as $value => $label)
                        <option value="{{ $value }}">{{ $label }}</option>
                    @endforeach
                </select>
                @error('kind') <p class="form-error">{{ $message }}</p> @enderror
            </div>
            <div class="flex justify-end gap-2 sm:col-span-2">
                <button type="button" wire:click="$set('creating', false)" class="btn btn-secondary">{{ __('common.cancel') }}</button>
                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled">{{ __('common.save') }}</button>
            </div>
        </form>
    @endif

    <div class="card overflow-x-auto">
        <table class="min-w-full divide-y divide-line text-sm" data-agreement-blocks>
            <thead class="bg-sidebar text-left text-xs font-semibold tracking-wide text-sidebar-text uppercase">
                <tr>
                    <th scope="col" class="px-4 py-3">{{ __('agreements.blocks.block') }}</th>
                    <th scope="col" class="hidden px-4 py-3 md:table-cell">{{ __('agreements.blocks.kind') }}</th>
                    @foreach ($locales as $locale)
                        <th scope="col" class="px-4 py-3">{{ $locale->label() }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody class="divide-y divide-line bg-surface">
                @forelse ($this->blocks as $block)
                    <tr wire:key="block-{{ $block->id }}" class="hover:bg-brand-50/40">
                        <td class="px-4 py-3">
                            <a href="{{ route('settings.agreement-blocks.edit', $block) }}" wire:navigate class="font-medium break-words text-ink hover:text-brand-700 hover:underline">{{ $block->displayName(app()->getLocale()) }}</a>
                            <span class="block font-mono text-xs text-muted">{{ $block->code }}</span>
                            @unless ($block->is_active) <x-badge tone="outline">{{ __('agreements.blocks.inactive') }}</x-badge> @endunless
                        </td>
                        <td class="hidden px-4 py-3 text-ink md:table-cell">{{ $block->kind->label() }}</td>
                        @foreach ($locales as $locale)
                            @php($count = $block->variants->where('locale', $locale->value)->where('is_active', true)->count())
                            <td class="px-4 py-3 whitespace-nowrap">
                                @if ($count > 0)
                                    <x-badge tone="dark" icon="check">{{ trans_choice('agreements.blocks.variants_count', $count, ['count' => $count]) }}</x-badge>
                                @else
                                    <span class="text-xs font-semibold text-brand-700">{{ __('agreements.blocks.no_variants') }}</span>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="{{ 2 + count($locales) }}" class="p-0"><x-empty-state :title="__('agreements.blocks.empty')" :description="__('agreements.blocks.empty_hint')" icon="agreements" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
