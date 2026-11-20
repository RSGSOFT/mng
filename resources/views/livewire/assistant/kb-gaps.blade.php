<div class="space-y-6" data-kb-gaps
    @if ($this->drafts->contains(fn ($run) => in_array($run->status, [\App\Enums\AssistantRunStatus::Queued, \App\Enums\AssistantRunStatus::Running], true))) wire:poll.5s @endif>
    <p class="text-sm text-muted">{{ __('kb.gaps.intro') }}</p>

    <x-flash />

    @unless ($draftsAvailable)
        <p class="text-sm text-muted" data-drafts-unavailable>{{ __('kb.drafts.unavailable') }}</p>
    @endunless

    @if ($draftGapId !== null)
        <section class="card space-y-3 p-4" aria-labelledby="draft-confirm" data-draft-confirm="{{ $draftGapId }}">
            <h2 id="draft-confirm" class="font-semibold text-ink">{{ __('kb.drafts.confirm_title') }}</h2>
            <p class="text-sm text-muted">{{ __('kb.drafts.review_hint') }}</p>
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
                </div>
                <button type="button" wire:click="confirmDraft" class="btn btn-primary" data-action="confirm-draft" @disabled(! $draftsAvailable)>{{ __('kb.drafts.start') }}</button>
                <button type="button" wire:click="cancelDraft" class="btn btn-secondary">{{ __('common.cancel') }}</button>
            </div>
        </section>
    @endif

    <div class="card overflow-x-auto">
        <table class="min-w-full divide-y divide-line text-sm" data-kb-gaps-table>
            <thead class="bg-sidebar text-left text-xs font-semibold tracking-wide text-sidebar-text uppercase">
                <tr>
                    <th scope="col" class="px-4 py-3">{{ __('kb.gaps.question') }}</th>
                    <th scope="col" class="px-4 py-3">{{ __('kb.fields.locale') }}</th>
                    <th scope="col" class="px-4 py-3 text-right">{{ __('kb.gaps.occurrences') }}</th>
                    <th scope="col" class="px-4 py-3">{{ __('kb.gaps.first_asked') }}</th>
                    <th scope="col" class="px-4 py-3">{{ __('kb.drafts.column') }}</th>
                    <th scope="col" class="px-4 py-3"><span class="sr-only">{{ __('common.actions') }}</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-line bg-surface">
                @forelse ($this->gaps as $gap)
                    <tr wire:key="gap-{{ $gap->id }}" data-gap="{{ $gap->id }}">
                        <td class="px-4 py-3 whitespace-pre-line text-ink">{{ $gap->question }}</td>
                        <td class="px-4 py-3">{{ \App\Enums\Locale::tryFrom((string) $gap->locale)?->label() ?? '—' }}</td>
                        <td class="px-4 py-3 text-right tabular-nums">{{ $gap->occurrences }}</td>
                        <td class="px-4 py-3 text-muted">{{ $gap->created_at?->translatedFormat(\App\Enums\Locale::current()->dateTimeFormat()) ?? '—' }}</td>
                        <td class="px-4 py-3">
                            @if ($this->drafts->has($gap->id))
                                @include('livewire.assistant.partials.kb-draft-status', ['run' => $this->drafts->get($gap->id), 'gapId' => $gap->id])
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <button type="button" wire:click="startDraft({{ $gap->id }})" class="btn btn-secondary btn-sm" data-action="draft-with-ai" @disabled(! $draftsAvailable) @if (! $draftsAvailable) title="{{ __('kb.drafts.unavailable') }}" @endif>{{ __('kb.drafts.button') }}</button>
                            <a href="{{ route('assistant.articles.create', ['gap' => $gap->id]) }}" wire:navigate class="btn btn-secondary btn-sm" data-action="write-article">{{ __('kb.gaps.write_article') }}</a>
                            <button type="button" wire:click="dismiss({{ $gap->id }})" wire:confirm="{{ __('kb.gaps.confirm_dismiss') }}" class="btn btn-danger-outline btn-sm" data-action="dismiss-gap">{{ __('kb.gaps.dismiss') }}</button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="p-0"><x-empty-state :title="__('kb.gaps.empty')" icon="check" /></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
