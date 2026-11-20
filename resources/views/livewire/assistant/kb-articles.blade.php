<div class="space-y-6" data-kb-articles
    @if ($this->myDrafts->contains(fn ($run) => in_array($run->status, [\App\Enums\AssistantRunStatus::Queued, \App\Enums\AssistantRunStatus::Running], true))) wire:poll.5s @endif>
    <div class="flex flex-wrap items-start justify-between gap-3">
        <p class="text-sm text-muted">{{ __('kb.articles.intro') }}</p>
        <div class="flex flex-wrap gap-2">
            <button type="button" wire:click="$toggle('drafting')" class="btn btn-secondary" data-action="draft-with-ai" aria-expanded="{{ $drafting ? 'true' : 'false' }}" aria-controls="kb-draft-panel" @disabled(! $draftsAvailable) @if (! $draftsAvailable) title="{{ __('kb.drafts.unavailable') }}" @endif>{{ __('kb.drafts.button') }}</button>
            <a href="{{ route('assistant.articles.create') }}" wire:navigate class="btn btn-primary" data-action="create-article">{{ __('kb.articles.create') }}</a>
        </div>
    </div>

    <x-flash />

    @unless ($draftsAvailable)
        <p class="text-sm text-muted" data-drafts-unavailable>{{ __('kb.drafts.unavailable') }}</p>
    @endunless

    @if ($drafting && $draftsAvailable)
        <form wire:submit="draft" id="kb-draft-panel" class="card space-y-3 p-4" novalidate data-draft-panel>
            <h2 class="font-semibold text-ink">{{ __('kb.drafts.confirm_title') }}</h2>
            <p class="text-sm text-muted">{{ __('kb.drafts.review_hint') }}</p>
            <div>
                <label for="draft-topic" class="form-label">{{ __('kb.drafts.topic') }}</label>
                <textarea wire:model.live.debounce.500ms="draftTopic" id="draft-topic" rows="2" maxlength="{{ \App\Services\Assistant\KbDraftWriter::MAX_TOPIC }}" class="form-input" aria-describedby="draft-topic-hint"></textarea>
                <p id="draft-topic-hint" class="mt-1 text-xs text-muted">{{ __('kb.drafts.topic_hint') }}</p>
                @error('draftTopic') <p class="form-error">{{ $message }}</p> @enderror
            </div>
            @if ($this->similar->isNotEmpty())
                <div class="text-sm" data-similar>
                    <p class="text-ink">{{ __('kb.drafts.similar') }}</p>
                    <ul class="mt-1 list-disc ps-5">
                        @foreach ($this->similar as $article)
                            <li wire:key="similar-{{ $article->id }}"><a href="{{ route('assistant.articles.edit', $article) }}" wire:navigate class="link">{{ $article->title }}</a> <span class="text-muted">({{ $article->locale }}, {{ __('kb.statuses.'.$article->status->value) }})</span></li>
                        @endforeach
                    </ul>
                </div>
            @endif
            <div class="flex flex-wrap items-end gap-3">
                <div>
                    <label for="draft-kind" class="form-label">{{ __('kb.fields.kind') }}</label>
                    <select wire:model="draftKind" id="draft-kind" class="form-input">
                        <option value="">{{ __('kb.drafts.kind_auto') }}</option>
                        @foreach ($kinds as $case)
                            <option value="{{ $case->value }}">{{ __('kb.kinds.'.$case->value) }}</option>
                        @endforeach
                    </select>
                    @error('draftKind') <p class="form-error">{{ $message }}</p> @enderror
                </div>
                <button type="submit" class="btn btn-primary" data-action="confirm-draft">{{ __('kb.drafts.start') }}</button>
            </div>
        </form>
    @endif

    @if ($this->myDrafts->isNotEmpty())
        <section class="card space-y-2 p-4" aria-labelledby="kb-my-drafts" data-my-drafts>
            <h2 id="kb-my-drafts" class="font-semibold text-ink">{{ __('kb.drafts.mine') }}</h2>
            <ul class="space-y-2">
                @foreach ($this->myDrafts as $run)
                    <li wire:key="draft-run-{{ $run->id }}" class="flex flex-wrap items-baseline gap-2">
                        <span class="text-muted">{{ $run->created_at?->translatedFormat(\App\Enums\Locale::current()->dateTimeFormat()) }}</span>
                        @include('livewire.assistant.partials.kb-draft-status', ['run' => $run, 'gapId' => null])
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <div class="card flex flex-wrap items-end gap-4 p-4">
        <div class="min-w-48 flex-1">
            <label for="kb-search" class="form-label">{{ __('kb.articles.search') }}</label>
            <input wire:model.live.debounce.300ms="search" id="kb-search" type="search" class="form-input">
        </div>
        <div>
            <label for="kb-status" class="form-label">{{ __('common.status') }}</label>
            <select wire:model.live="status" id="kb-status" class="form-input">
                <option value="">{{ __('common.all') }}</option>
                @foreach ($statuses as $case)
                    <option value="{{ $case->value }}">{{ __('kb.statuses.'.$case->value) }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="kb-kind" class="form-label">{{ __('kb.fields.kind') }}</label>
            <select wire:model.live="kind" id="kb-kind" class="form-input">
                <option value="">{{ __('common.all') }}</option>
                @foreach ($kinds as $case)
                    <option value="{{ $case->value }}">{{ __('kb.kinds.'.$case->value) }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="kb-locale" class="form-label">{{ __('kb.fields.locale') }}</label>
            <select wire:model.live="locale" id="kb-locale" class="form-input">
                <option value="">{{ __('common.all') }}</option>
                @foreach ($locales as $case)
                    <option value="{{ $case->value }}">{{ $case->label() }}</option>
                @endforeach
            </select>
        </div>
    </div>

    <div class="card overflow-x-auto">
        <table class="min-w-full divide-y divide-line text-sm" data-kb-table>
            <thead class="bg-sidebar text-left text-xs font-semibold tracking-wide text-sidebar-text uppercase">
                <tr>
                    <th scope="col" class="px-4 py-3">{{ __('kb.fields.title') }}</th>
                    <th scope="col" class="px-4 py-3">{{ __('kb.fields.kind') }}</th>
                    <th scope="col" class="px-4 py-3">{{ __('kb.fields.locale') }}</th>
                    <th scope="col" class="px-4 py-3">{{ __('kb.fields.audience') }}</th>
                    <th scope="col" class="px-4 py-3">{{ __('common.status') }}</th>
                    <th scope="col" class="px-4 py-3">{{ __('kb.fields.valid_until') }}</th>
                    <th scope="col" class="px-4 py-3"><span class="sr-only">{{ __('common.actions') }}</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-line bg-surface">
                @forelse ($this->articles as $article)
                    <tr wire:key="kb-{{ $article->id }}" data-article="{{ $article->id }}">
                        <td class="px-4 py-3"><a href="{{ route('assistant.articles.edit', $article) }}" wire:navigate class="link">{{ $article->title }}</a></td>
                        <td class="px-4 py-3">{{ __('kb.kinds.'.$article->kind->value) }}</td>
                        <td class="px-4 py-3">{{ \App\Enums\Locale::tryFrom((string) $article->locale)?->label() ?? $article->locale }}</td>
                        <td class="px-4 py-3">{{ __('kb.audiences.'.$article->audience) }}</td>
                        <td class="px-4 py-3">
                            <x-badge :tone="$article->status === \App\Enums\KbArticleStatus::Published ? 'dark' : 'outline'" data-article-status>{{ __('kb.statuses.'.$article->status->value) }}</x-badge>
                            @if ($article->valid_until !== null && $article->valid_until->isBefore(today())) <x-badge tone="danger-outline">{{ __('kb.articles.expired') }}</x-badge>@endif
                        </td>
                        <td class="px-4 py-3 text-muted">{{ $article->valid_until?->translatedFormat(\App\Enums\Locale::current()->dateFormat()) ?? '—' }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <a href="{{ route('assistant.articles.edit', $article) }}" wire:navigate class="btn btn-secondary btn-sm">{{ __('common.edit') }}</a>
                            @if ($article->status !== \App\Enums\KbArticleStatus::Published)
                                <button type="button" wire:click="publish({{ $article->id }})" class="btn btn-secondary btn-sm" data-action="publish-article">{{ __('kb.articles.publish') }}</button>
                            @endif
                            @if ($article->status !== \App\Enums\KbArticleStatus::Archived)
                                <button type="button" wire:click="archive({{ $article->id }})" class="btn btn-secondary btn-sm" data-action="archive-article">{{ __('kb.articles.archive') }}</button>
                            @endif
                            <button type="button" wire:click="delete({{ $article->id }})" wire:confirm="{{ __('kb.articles.confirm_delete') }}" class="btn btn-danger-outline btn-sm" data-action="delete-article">{{ __('common.remove') }}</button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="p-0"><x-empty-state :title="__('kb.articles.empty')" icon="catalog" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
