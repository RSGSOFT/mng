<?php

namespace App\Livewire\Assistant;

use App\Enums\AssistantRunPurpose;
use App\Enums\KbArticleKind;
use App\Enums\KbArticleStatus;
use App\Enums\Locale;
use App\Models\AssistantRun;
use App\Models\KbArticle;
use App\Services\Assistant\KbDraftWriter;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Telegram assistant > Knowledge base: the articles the bot answers from, filtered by status,
 * kind and language. Only published articles are given to the assistant; publish, archive and
 * delete (soft) happen here, writing happens in KbArticleForm. Gate `manageAssistantKnowledge`.
 * "Draft with AI" (Spec 03 section 25.11) takes a topic and a kind, shows articles on a similar
 * subject, and queues a draft in three languages; the user's recent requests are listed with
 * "writing..." (polling), a link to the Uzbek draft, or a failure.
 */
#[Layout('layouts.app')]
class KbArticles extends Component
{
    public const LIMIT = 300;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $kind = '';

    #[Url(except: '')]
    public string $locale = '';

    /** "Draft with AI" panel open. */
    public bool $drafting = false;

    public string $draftTopic = '';

    /** Requested kind; empty lets the model choose. */
    public string $draftKind = '';

    public function mount(): void
    {
        $this->authorize('manageAssistantKnowledge');
    }

    /**
     * Articles on a similar subject to the typed topic, shown before the draft is started.
     *
     * @return Collection<int, KbArticle>
     */
    #[Computed]
    public function similar(): Collection
    {
        return mb_strlen(trim($this->draftTopic)) >= 4 ? app(KbDraftWriter::class)->similar($this->draftTopic) : collect();
    }

    /**
     * The user's topic drafts of the last 24 hours, newest first.
     *
     * @return Collection<int, AssistantRun>
     */
    #[Computed]
    public function myDrafts(): Collection
    {
        return AssistantRun::query()->where('purpose', AssistantRunPurpose::KbDraft->value)->where('subject_type', 'kb_topic')
            ->where('user_id', auth()->id())->where('created_at', '>=', now()->subDay())->latest('id')->limit(5)->get();
    }

    public function draft(KbDraftWriter $writer): void
    {
        $this->authorize('manageAssistantKnowledge');
        $this->validate([
            'draftTopic' => ['required', 'string', 'min:4', 'max:'.KbDraftWriter::MAX_TOPIC],
            'draftKind' => ['nullable', Rule::enum(KbArticleKind::class)],
        ], [], ['draftTopic' => __('kb.drafts.topic'), 'draftKind' => __('kb.fields.kind')]);

        $result = $writer->request(auth()->user(), null, trim($this->draftTopic), KbArticleKind::tryFrom($this->draftKind));
        unset($this->myDrafts);

        if ($result instanceof AssistantRun) {
            $this->reset('draftTopic', 'draftKind', 'drafting');
            session()->flash('status', __('kb.drafts.queued'));

            return;
        }

        session()->flash('error', __('kb.drafts.not_started.'.$result));
    }

    /**
     * @return Collection<int, KbArticle>
     */
    #[Computed]
    public function articles(): Collection
    {
        $term = trim($this->search);
        $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $term).'%';

        return KbArticle::query()
            ->when(KbArticleStatus::tryFrom($this->status) !== null, fn ($query) => $query->where('status', $this->status))
            ->when(KbArticleKind::tryFrom($this->kind) !== null, fn ($query) => $query->where('kind', $this->kind))
            ->when(Locale::tryFrom($this->locale) !== null, fn ($query) => $query->where('locale', $this->locale))
            ->when($term !== '', fn ($query) => $query->where('title', 'like', $like))
            ->orderByDesc('updated_at')->orderByDesc('id')->limit(self::LIMIT)->get();
    }

    public function publish(int $id): void
    {
        $this->authorize('manageAssistantKnowledge');

        $article = KbArticle::query()->findOrFail($id);

        if (KbArticle::hasOpenPlaceholder($article->title, $article->body, $article->keywords)) {
            session()->flash('error', __('kb.articles.placeholder_left'));

            return;
        }

        $article->update([
            'status' => KbArticleStatus::Published, 'published_at' => now(), 'published_by' => auth()->id(), 'updated_by' => auth()->id(),
        ]);

        unset($this->articles);
        session()->flash('status', __('kb.articles.published'));
    }

    public function archive(int $id): void
    {
        $this->authorize('manageAssistantKnowledge');

        KbArticle::query()->findOrFail($id)->update(['status' => KbArticleStatus::Archived, 'updated_by' => auth()->id()]);

        unset($this->articles);
        session()->flash('status', __('kb.articles.archived'));
    }

    public function delete(int $id): void
    {
        $this->authorize('manageAssistantKnowledge');

        KbArticle::query()->findOrFail($id)->delete();

        unset($this->articles);
        session()->flash('status', __('kb.articles.deleted'));
    }

    public function render(KbDraftWriter $writer): View
    {
        return view('livewire.assistant.kb-articles', [
            'statuses' => KbArticleStatus::cases(),
            'kinds' => KbArticleKind::cases(),
            'locales' => Locale::cases(),
            'draftsAvailable' => $writer->available(),
        ])->title(__('kb.articles.title'));
    }
}
