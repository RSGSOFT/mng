<div class="space-y-6" data-kb-article-form>
    <a href="{{ route($gapId !== null ? 'assistant.gaps' : 'assistant.articles') }}" wire:navigate class="link text-sm">&larr; {{ $gapId !== null ? __('kb.gaps.back') : __('kb.articles.back') }}</a>

    <x-flash />

    <form wire:submit="saveDraft" class="card" novalidate>
        <div class="flex items-center justify-between border-b border-line px-6 py-4">
            <h2 class="text-base font-semibold text-ink">{{ __('kb.articles.details') }}</h2>
            @if ($this->isEditing())
                <x-badge :tone="$status === 'published' ? 'dark' : 'outline'">{{ __('kb.statuses.'.$status) }}</x-badge>
            @endif
        </div>

        <div class="space-y-5 p-6">
            @if ($gapId !== null)
                <div class="rounded-md border border-line bg-neutral-50 px-4 py-3 text-sm text-ink" data-gap-question>
                    <p class="text-xs font-semibold text-muted uppercase">{{ __('kb.gaps.answering') }}</p>
                    <p class="mt-1 whitespace-pre-line">{{ $gapQuestion }}</p>
                </div>
            @endif

            <div class="grid gap-5 sm:grid-cols-3">
                <div>
                    <label for="kb-form-kind" class="form-label">{{ __('kb.fields.kind') }} <x-required-mark /></label>
                    <select wire:model="kind" id="kb-form-kind" class="form-input">
                        @foreach ($kinds as $case)
                            <option value="{{ $case->value }}">{{ __('kb.kinds.'.$case->value) }}</option>
                        @endforeach
                    </select>
                    @error('kind') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="kb-form-locale" class="form-label">{{ __('kb.fields.locale') }} <x-required-mark /></label>
                    <select wire:model="locale" id="kb-form-locale" class="form-input">
                        @foreach ($locales as $case)
                            <option value="{{ $case->value }}">{{ $case->label() }}</option>
                        @endforeach
                    </select>
                    @error('locale') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="kb-form-audience" class="form-label">{{ __('kb.fields.audience') }} <x-required-mark /></label>
                    <select wire:model="audience" id="kb-form-audience" class="form-input" aria-describedby="kb-form-audience-hint">
                        @foreach ($audiences as $value)
                            <option value="{{ $value }}">{{ __('kb.audiences.'.$value) }}</option>
                        @endforeach
                    </select>
                    <p id="kb-form-audience-hint" class="mt-1 text-xs text-muted">{{ __('kb.hints.audience') }}</p>
                    @error('audience') <p class="form-error">{{ $message }}</p> @enderror
                </div>
            </div>

            <div>
                <label for="kb-form-title" class="form-label">{{ __('kb.fields.title') }} <x-required-mark /></label>
                <input wire:model="title" id="kb-form-title" type="text" maxlength="255" class="form-input">
                @error('title') <p class="form-error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="kb-form-body" class="form-label">{{ __('kb.fields.body') }} <x-required-mark /></label>
                <textarea wire:model="body" id="kb-form-body" rows="12" class="form-input" aria-describedby="kb-form-body-hint"></textarea>
                <p id="kb-form-body-hint" class="mt-1 text-xs text-muted">{{ __('kb.hints.body') }}</p>
                @error('body') <p class="form-error">{{ $message }}</p> @enderror
            </div>

            <div class="grid gap-5 sm:grid-cols-3">
                <div class="sm:col-span-2">
                    <label for="kb-form-keywords" class="form-label">{{ __('kb.fields.keywords') }}</label>
                    <input wire:model="keywords" id="kb-form-keywords" type="text" maxlength="2000" class="form-input" aria-describedby="kb-form-keywords-hint">
                    <p id="kb-form-keywords-hint" class="mt-1 text-xs text-muted">{{ __('kb.hints.keywords') }}</p>
                    @error('keywords') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="kb-form-valid-until" class="form-label">{{ __('kb.fields.valid_until') }}</label>
                    <input wire:model="valid_until" id="kb-form-valid-until" type="date" class="form-input" aria-describedby="kb-form-valid-until-hint">
                    <p id="kb-form-valid-until-hint" class="mt-1 text-xs text-muted">{{ __('kb.hints.valid_until') }}</p>
                    @error('valid_until') <p class="form-error">{{ $message }}</p> @enderror
                </div>
            </div>
        </div>

        <div class="flex flex-wrap justify-end gap-3 border-t border-line bg-neutral-50 px-6 py-4">
            <a href="{{ route($gapId !== null ? 'assistant.gaps' : 'assistant.articles') }}" wire:navigate class="btn btn-secondary">{{ __('common.cancel') }}</a>
            <button type="submit" class="btn btn-secondary" wire:loading.attr="disabled" data-action="save-draft">{{ __('kb.articles.save_draft') }}</button>
            <button type="button" wire:click="publish" class="btn btn-primary" wire:loading.attr="disabled" data-action="publish-article">{{ __('kb.articles.publish') }}</button>
        </div>
    </form>
</div>
