<?php

namespace App\Livewire\Agreements;

use App\Actions\Agreements\UpdateAgreementBlocks;
use App\Enums\AgreementBlockKind;
use App\Models\Agreement;
use App\Models\AgreementBlock;
use App\Services\Agreements\Exceptions\AgreementActionException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The agreement constructor on the agreement page: the blocks of this draft in order, each with a
 * drop-down of its library variants, hand editing, reset to the variant, remove, move up or down,
 * and adding a block from the library. Every change goes through UpdateAgreementBlocks and tells
 * the page (`agreement-updated`) to refresh the preview, the value and the review flags.
 */
class BlocksEditor extends Component
{
    #[Locked]
    public int $agreementId;

    /** @var array<string, string> block code => chosen variant id (the drop-downs) */
    public array $variantChoice = [];

    /** Code of the block being edited by hand, or ''. */
    public string $editing = '';

    /** @var array{title: string, body: string} */
    public array $draft = ['title' => '', 'body' => ''];

    public string $blockToAdd = '';

    public string $error = '';

    public function mount(int $agreementId): void
    {
        $this->agreementId = $agreementId;
        $this->authorize('view', $this->agreement);
        $this->syncChoices();
    }

    #[Computed]
    public function agreement(): Agreement
    {
        return Agreement::query()->with(['customer', 'order'])->findOrFail($this->agreementId);
    }

    /**
     * Active library blocks with their active variants in the document language, keyed by code.
     *
     * @return Collection<string, AgreementBlock>
     */
    #[Computed]
    public function library(): Collection
    {
        $locale = $this->agreement->document_locale;

        return AgreementBlock::query()
            ->where('is_active', true)
            ->with(['variants' => fn ($query) => $query->where('locale', $locale)->where('is_active', true)])
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->filter(fn (AgreementBlock $block): bool => $block->variants->isNotEmpty())
            ->keyBy('code');
    }

    /**
     * The agreement's blocks with their section number (numbered blocks only).
     *
     * @return list<array{code: string, number: int|null, title: string|null, variant_id: int|null, variant_name: string|null, body: string, edited: bool, numbered: bool}>
     */
    #[Computed]
    public function rows(): array
    {
        $rows = [];
        $section = 0;

        foreach ($this->agreement->blocks ?? [] as $block) {
            $numbered = $block['kind'] === AgreementBlockKind::Numbered->value;
            $rows[] = [
                'code' => $block['code'],
                'number' => $numbered ? ++$section : null,
                'title' => $block['title'] ?? null,
                'variant_id' => $block['variant_id'] ?? null,
                'variant_name' => $block['variant_name'] ?? null,
                'body' => $block['body'],
                'edited' => (bool) ($block['edited'] ?? false),
                'numbered' => $numbered,
            ];
        }

        return $rows;
    }

    /** A drop-down changed: `variantChoice.<code>`. */
    public function updatedVariantChoice(mixed $value, string $code): void
    {
        $this->apply(fn (UpdateAgreementBlocks $update) => $update->changeVariant($this->agreement, auth()->user(), $code, (int) $value));
    }

    public function startEdit(string $code): void
    {
        $this->authorize('update', $this->agreement);
        $row = collect($this->rows)->firstWhere('code', $code);

        if ($row === null) {
            return;
        }

        $this->resetValidation();
        $this->error = '';
        $this->editing = $code;
        $this->draft = ['title' => (string) $row['title'], 'body' => $row['body']];
    }

    public function cancelEdit(): void
    {
        $this->editing = '';
        $this->resetValidation();
    }

    public function saveEdit(): void
    {
        $this->authorize('update', $this->agreement);
        $data = $this->validate([
            'draft.title' => ['nullable', 'string', 'max:255'],
            'draft.body' => ['required', 'string', 'max:100000'],
        ], [], ['draft.title' => __('agreements.blocks.variant_title'), 'draft.body' => __('agreements.blocks.variant_body')])['draft'];

        $code = $this->editing;

        if ($this->apply(fn (UpdateAgreementBlocks $update) => $update->edit($this->agreement, auth()->user(), $code, $data['title'], $data['body']))) {
            $this->editing = '';
        }
    }

    public function resetBlock(string $code): void
    {
        $this->apply(fn (UpdateAgreementBlocks $update) => $update->reset($this->agreement, auth()->user(), $code));
    }

    public function removeBlock(string $code): void
    {
        $this->apply(fn (UpdateAgreementBlocks $update) => $update->remove($this->agreement, auth()->user(), $code));
    }

    public function moveUp(string $code): void
    {
        $this->apply(fn (UpdateAgreementBlocks $update) => $update->move($this->agreement, auth()->user(), $code, -1));
    }

    public function moveDown(string $code): void
    {
        $this->apply(fn (UpdateAgreementBlocks $update) => $update->move($this->agreement, auth()->user(), $code, 1));
    }

    public function addBlock(): void
    {
        $this->validate(['blockToAdd' => ['required', 'string', 'max:40']], [], ['blockToAdd' => __('agreements.constructor.add_block')]);
        $code = $this->blockToAdd;

        if ($this->apply(fn (UpdateAgreementBlocks $update) => $update->add($this->agreement, auth()->user(), $code))) {
            $this->blockToAdd = '';
        }
    }

    /**
     * Authorizes, runs one constructor action and refreshes; false when a rule refused it.
     *
     * @param  callable(UpdateAgreementBlocks): Agreement  $action
     */
    protected function apply(callable $action): bool
    {
        $this->authorize('update', $this->agreement);
        $this->error = '';

        try {
            $action(app(UpdateAgreementBlocks::class));
        } catch (AgreementActionException $exception) {
            $this->error = $exception->getMessage();
            $this->refresh();

            return false;
        }

        $this->refresh();
        $this->dispatch('agreement-updated');

        return true;
    }

    protected function refresh(): void
    {
        unset($this->agreement, $this->library, $this->rows);
        $this->syncChoices();
    }

    protected function syncChoices(): void
    {
        $this->variantChoice = collect($this->rows)->mapWithKeys(fn (array $row): array => [$row['code'] => (string) ($row['variant_id'] ?? '')])->all();
    }

    public function render(): View
    {
        return view('livewire.agreements.blocks-editor');
    }
}
