<?php

namespace App\Livewire\Assistant;

use App\Enums\AssistantRunPurpose;
use App\Enums\KbArticleKind;
use App\Models\AssistantRun;
use App\Models\KbArticle;
use App\Models\KbGap;
use App\Services\Assistant\KbDraftWriter;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Telegram assistant > Unanswered questions: questions the bot could not answer from the
 * knowledge base, most frequent first. "Write article" opens the article form prefilled with the
 * question (saving it resolves the gap); "Dismiss" closes a question that needs no article.
 * "Draft with AI" (Spec 03 section 25.11) first shows articles on a similar subject, then queues a
 * draft in three languages; the row shows "writing..." (polling) and then a link to the Uzbek draft
 * through the form with `?gap=ID`, so publishing it there answers the question.
 */
#[Layout('layouts.app')]
class KbGaps extends Component
{
    public const LIMIT = 300;

    /** The question whose "Draft with AI" confirmation is open. */
    #[Locked]
    public ?int $draftGapId = null;

    /** Requested kind; empty lets the model choose. */
    public string $draftKind = '';

    public function mount(): void
    {
        $this->authorize('manageAssistantKnowledge');
    }

    /**
     * @return Collection<int, KbGap>
     */
    #[Computed]
    public function gaps(): Collection
    {
        return KbGap::query()->where('status', KbGap::STATUS_OPEN)
            ->orderByDesc('occurrences')->orderByDesc('created_at')->orderByDesc('id')->limit(self::LIMIT)->get();
    }

    /**
     * Latest draft request per listed question.
     *
     * @return Collection<int, AssistantRun>
     */
    #[Computed]
    public function drafts(): Collection
    {
        return AssistantRun::query()->where('purpose', AssistantRunPurpose::KbDraft->value)->where('subject_type', 'kb_gap')
            ->whereIn('subject_id', $this->gaps->pluck('id'))->orderBy('id')->get()->keyBy('subject_id');
    }

    /**
     * @return Collection<int, KbArticle>
     */
    #[Computed]
    public function similar(): Collection
    {
        $gap = $this->draftGapId !== null ? $this->gaps->firstWhere('id', $this->draftGapId) : null;

        return $gap !== null ? app(KbDraftWriter::class)->similar((string) $gap->question) : collect();
    }

    public function dismiss(int $id): void
    {
        $this->authorize('manageAssistantKnowledge');

        KbGap::query()->where('status', KbGap::STATUS_OPEN)->findOrFail($id)->update([
            'status' => KbGap::STATUS_DISMISSED, 'resolved_by' => auth()->id(), 'resolved_at' => now(),
        ]);

        unset($this->gaps);
        session()->flash('status', __('kb.gaps.dismissed'));
    }

    public function startDraft(int $id): void
    {
        $this->authorize('manageAssistantKnowledge');
        $this->draftGapId = KbGap::query()->where('status', KbGap::STATUS_OPEN)->findOrFail($id)->id;
        $this->draftKind = '';
        unset($this->similar);
    }

    public function cancelDraft(): void
    {
        $this->draftGapId = null;
    }

    public function confirmDraft(KbDraftWriter $writer): void
    {
        $this->authorize('manageAssistantKnowledge');

        $gap = KbGap::query()->where('status', KbGap::STATUS_OPEN)->findOrFail((int) $this->draftGapId);
        $result = $writer->request(auth()->user(), $gap, null, KbArticleKind::tryFrom($this->draftKind));
        $this->draftGapId = null;
        unset($this->drafts);

        $result instanceof AssistantRun
            ? session()->flash('status', __('kb.drafts.queued'))
            : session()->flash('error', __('kb.drafts.not_started.'.$result));
    }

    public function render(KbDraftWriter $writer): View
    {
        return view('livewire.assistant.kb-gaps', [
            'draftsAvailable' => $writer->available(),
            'kinds' => KbArticleKind::cases(),
        ])->title(__('kb.gaps.title'));
    }
}
