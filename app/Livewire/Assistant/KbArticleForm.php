<?php

namespace App\Livewire\Assistant;

use App\Enums\KbArticleKind;
use App\Enums\KbArticleStatus;
use App\Enums\Locale;
use App\Models\KbArticle;
use App\Models\KbGap;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Telegram assistant > Knowledge base > article: write or edit one article in one language, save
 * it as a draft or publish it. Opened from an unanswered question (`?gap=ID`) the form starts with
 * the question as the title and, once saved, marks that question as answered by this article. An
 * existing draft opened with `?gap=ID` (a "Draft with AI" result) answers the question on publish.
 */
#[Layout('layouts.app')]
class KbArticleForm extends Component
{
    #[Locked]
    public ?int $articleId = null;

    #[Locked]
    public ?int $gapId = null;

    public string $gapQuestion = '';

    public string $kind = 'faq';

    public string $locale = 'uz';

    public string $audience = KbArticle::AUDIENCE_CUSTOMER;

    public string $title = '';

    public string $body = '';

    public string $keywords = '';

    public string $valid_until = '';

    public string $status = 'draft';

    public function mount(?KbArticle $article = null): void
    {
        $this->authorize('manageAssistantKnowledge');

        if ($article?->exists) {
            $this->articleId = $article->id;
            // A draft written for an unanswered question is opened with ?gap=ID: publishing it answers the question.
            $gap = KbGap::query()->where('status', KbGap::STATUS_OPEN)->find((int) request()->query('gap'));
            $this->gapId = $gap?->id;
            $this->gapQuestion = (string) $gap?->question;
            $this->kind = $article->kind->value;
            $this->locale = (string) $article->locale;
            $this->audience = (string) $article->audience;
            $this->title = (string) $article->title;
            $this->body = (string) $article->body;
            $this->keywords = (string) $article->keywords;
            $this->valid_until = (string) $article->valid_until?->toDateString();
            $this->status = $article->status->value;

            return;
        }

        $this->locale = Locale::current()->value;
        $gap = KbGap::query()->where('status', KbGap::STATUS_OPEN)->find((int) request()->query('gap'));

        if ($gap !== null) {
            $this->gapId = $gap->id;
            $this->gapQuestion = (string) $gap->question;
            $this->title = mb_substr(trim((string) $gap->question), 0, 255);
            $this->locale = Locale::tryFrom((string) $gap->locale)?->value ?? $this->locale;
        }
    }

    public function isEditing(): bool
    {
        return $this->articleId !== null;
    }

    public function saveDraft(): void
    {
        $this->store(KbArticleStatus::Draft);
    }

    public function publish(): void
    {
        $this->store(KbArticleStatus::Published);
    }

    protected function store(KbArticleStatus $status): void
    {
        $this->authorize('manageAssistantKnowledge');

        $this->validate([
            'kind' => ['required', Rule::enum(KbArticleKind::class)],
            'locale' => ['required', Rule::enum(Locale::class)],
            'audience' => ['required', Rule::in([KbArticle::AUDIENCE_CUSTOMER, KbArticle::AUDIENCE_INTERNAL])],
            'title' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:60000'],
            'keywords' => ['nullable', 'string', 'max:2000'],
            'valid_until' => ['nullable', 'date'],
        ], [], [
            'kind' => __('kb.fields.kind'), 'locale' => __('kb.fields.locale'), 'audience' => __('kb.fields.audience'), 'title' => __('kb.fields.title'),
            'body' => __('kb.fields.body'), 'keywords' => __('kb.fields.keywords'), 'valid_until' => __('kb.fields.valid_until'),
        ]);

        if ($status === KbArticleStatus::Published && KbArticle::hasOpenPlaceholder($this->title, $this->body, $this->keywords)) {
            throw ValidationException::withMessages(['body' => __('kb.articles.placeholder_left')]);
        }

        DB::transaction(function () use ($status): void {
            $article = $this->articleId === null ? new KbArticle(['created_by' => auth()->id()]) : KbArticle::query()->findOrFail($this->articleId);

            $article->fill([
                'kind' => $this->kind, 'locale' => $this->locale, 'audience' => $this->audience, 'title' => trim($this->title), 'body' => trim($this->body),
                'keywords' => trim($this->keywords) !== '' ? trim($this->keywords) : null, 'valid_until' => $this->valid_until !== '' ? $this->valid_until : null,
                'status' => $status, 'updated_by' => auth()->id(),
            ]);

            if ($status === KbArticleStatus::Published && ($article->published_at === null || $article->getOriginal('status') !== KbArticleStatus::Published)) {
                $article->fill(['published_at' => now(), 'published_by' => auth()->id()]);
            }

            $article->save();

            // A new article answers its question when saved (as before); an existing draft (e.g. drafted
            // with AI) answers it only when it is published, so the question stays open meanwhile.
            if ($this->gapId !== null && ($this->articleId === null || $status === KbArticleStatus::Published)) {
                KbGap::query()->whereKey($this->gapId)->where('status', KbGap::STATUS_OPEN)->update([
                    'status' => KbGap::STATUS_ANSWERED, 'kb_article_id' => $article->id, 'resolved_by' => auth()->id(), 'resolved_at' => now(),
                ]);
            }
        });

        session()->flash('status', $status === KbArticleStatus::Published ? __('kb.articles.published') : __('kb.articles.saved_draft'));
        $this->redirectRoute($this->gapId !== null ? 'assistant.gaps' : 'assistant.articles', navigate: true);
    }

    public function render(): View
    {
        return view('livewire.assistant.kb-article-form', [
            'kinds' => KbArticleKind::cases(),
            'locales' => Locale::cases(),
            'audiences' => [KbArticle::AUDIENCE_CUSTOMER, KbArticle::AUDIENCE_INTERNAL],
        ])->title($this->isEditing() ? __('kb.articles.edit_title') : __('kb.articles.create_title'));
    }
}
