{{-- State of one "Draft with AI" request: writing, a link to the Uzbek draft (through the form, with ?gap= when started from a question), or a failure. --}}
@php
    $articleId = $run->result['article_ids'][0] ?? null;
    $pending = in_array($run->status, [\App\Enums\AssistantRunStatus::Queued, \App\Enums\AssistantRunStatus::Running], true);
@endphp
<div class="text-sm" data-draft-run="{{ $run->id }}" data-draft-state="{{ $pending ? 'writing' : ($run->status === \App\Enums\AssistantRunStatus::Succeeded && $articleId ? 'ready' : 'failed') }}" role="status">
    @if ($pending)
        <span class="inline-flex items-center gap-1 text-muted"><x-icon name="clock" class="size-4" /> {{ __('kb.drafts.writing') }}</span>
    @elseif ($run->status === \App\Enums\AssistantRunStatus::Succeeded && $articleId)
        <a href="{{ route('assistant.articles.edit', array_filter(['article' => $articleId, 'gap' => $gapId ?? null])) }}" wire:navigate class="link" data-action="open-draft">{{ __('kb.drafts.open') }}</a>
        @if (! empty($run->result['open_points']))
            <span class="block text-xs text-muted">{{ __('kb.drafts.open_points', ['count' => count($run->result['open_points'])]) }}</span>
        @endif
    @else
        <span class="text-brand-700">{{ __('kb.drafts.failed') }}</span>
    @endif
</div>
