<?php

namespace App\Livewire\Settings;

use App\Actions\Agreements\ManageAgreementBlocks;
use App\Enums\AgreementBlockKind;
use App\Enums\Locale;
use App\Models\AgreementBlock;
use App\Models\AgreementTemplate;
use App\Services\Agreements\Exceptions\AgreementActionException;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Settings > Agreement blocks (agreement constructor): the library of blocks that templates are
 * built from, with the number of variants per language; create a block, then write its variants.
 * Same permission as agreement templates.
 */
#[Layout('layouts.app')]
class AgreementBlocks extends Component
{
    public bool $creating = false;

    public string $code = '';

    public string $kind = 'numbered';

    public function mount(): void
    {
        $this->authorize('manage', AgreementTemplate::class);
    }

    /**
     * @return Collection<int, AgreementBlock>
     */
    #[Computed]
    public function blocks(): Collection
    {
        return AgreementBlock::query()->with('variants')->orderBy('position')->orderBy('id')->get();
    }

    public function create(ManageAgreementBlocks $manage): void
    {
        $this->authorize('manage', AgreementTemplate::class);
        $this->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[a-z][a-z0-9_]*$/', 'unique:agreement_blocks,code'],
            'kind' => ['required', 'in:'.implode(',', array_column(AgreementBlockKind::cases(), 'value'))],
        ], ['code.regex' => __('agreements.blocks.code_invalid')], [
            'code' => __('agreements.blocks.code'),
            'kind' => __('agreements.blocks.kind'),
        ]);

        try {
            $block = $manage->createBlock($this->code, AgreementBlockKind::from($this->kind), auth()->user());
        } catch (AgreementActionException $exception) {
            session()->flash('error', $exception->getMessage());

            return;
        }

        session()->flash('status', __('agreements.blocks.created'));
        $this->redirectRoute('settings.agreement-blocks.edit', $block, navigate: true);
    }

    public function render(): View
    {
        return view('livewire.settings.agreement-blocks', [
            'kinds' => AgreementBlockKind::options(),
            'locales' => Locale::cases(),
        ])->title(__('agreements.blocks.title'));
    }
}
