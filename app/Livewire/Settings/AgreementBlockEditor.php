<?php

namespace App\Livewire\Settings;

use App\Actions\Agreements\ManageAgreementBlocks;
use App\Enums\AgreementBlockKind;
use App\Enums\Locale;
use App\Models\AgreementBlock;
use App\Models\AgreementBlockVariant;
use App\Models\AgreementTemplate;
use App\Services\Agreements\AgreementVariables;
use App\Services\Agreements\BlockComposer;
use App\Services\Agreements\Exceptions\AgreementActionException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * One block of the library (agreement constructor): its kind, order and state, and per language
 * the variants an accountant can choose from (name in the drop-down, section heading, points
 * separated by a blank line), with one default variant per language.
 */
#[Layout('layouts.app')]
class AgreementBlockEditor extends Component
{
    #[Locked]
    public int $blockId;

    #[Url(except: '')]
    public string $locale = '';

    public string $kind = 'numbered';

    public int|string $position = 0;

    /** 0 = closed, -1 = new variant, otherwise the variant being edited. */
    public int $editing = 0;

    /** @var array{name: string, title: string, body: string, position: int|string, is_default: bool, is_active: bool} */
    public array $variant = ['name' => '', 'title' => '', 'body' => '', 'position' => 1, 'is_default' => false, 'is_active' => true];

    public function mount(AgreementBlock $block): void
    {
        $this->authorize('manage', AgreementTemplate::class);
        $this->blockId = $block->id;
        $this->locale = Locale::fromAvailable($this->locale)?->value ?? Locale::default()->value;
        $this->kind = $block->kind->value;
        $this->position = $block->position;
    }

    #[Computed]
    public function block(): AgreementBlock
    {
        return AgreementBlock::query()->with('variants')->findOrFail($this->blockId);
    }

    /**
     * @return Collection<int, AgreementBlockVariant>
     */
    #[Computed]
    public function variants(): Collection
    {
        return $this->block->variants->where('locale', $this->locale)->values();
    }

    /**
     * @return list<array{key: string, params: array<string, string>}>
     */
    #[Computed]
    public function lint(): array
    {
        return $this->editing === 0 ? [] : app(BlockComposer::class)->lintText($this->variant['title'], $this->variant['body']);
    }

    public function switchLocale(string $locale): void
    {
        $this->locale = Locale::fromAvailable($locale)?->value ?? $this->locale;
        $this->closeVariant();
        unset($this->variants);
    }

    public function saveBlock(ManageAgreementBlocks $manage): void
    {
        $this->authorize('manage', AgreementTemplate::class);
        $this->validate([
            'kind' => ['required', 'in:'.implode(',', array_column(AgreementBlockKind::cases(), 'value'))],
            'position' => ['required', 'integer', 'min:0', 'max:9999'],
        ], [], ['kind' => __('agreements.blocks.kind'), 'position' => __('agreements.blocks.position')]);

        $manage->updateBlock($this->block, ['kind' => AgreementBlockKind::from($this->kind), 'position' => (int) $this->position], auth()->user());
        $this->refresh();
        session()->flash('status', __('agreements.blocks.saved'));
    }

    public function toggleActive(ManageAgreementBlocks $manage): void
    {
        $this->authorize('manage', AgreementTemplate::class);
        $manage->updateBlock($this->block, ['is_active' => ! $this->block->is_active], auth()->user());
        $this->refresh();
    }

    public function newVariant(): void
    {
        $this->authorize('manage', AgreementTemplate::class);
        $this->resetValidation();
        $this->editing = -1;
        $this->variant = ['name' => '', 'title' => '', 'body' => '', 'position' => (int) $this->variants->max('position') + 1, 'is_default' => $this->variants->isEmpty(), 'is_active' => true];
    }

    public function editVariant(int $variantId): void
    {
        $this->authorize('manage', AgreementTemplate::class);
        $variant = $this->variants->firstWhere('id', $variantId);

        if ($variant === null) {
            return;
        }

        $this->resetValidation();
        $this->editing = $variant->id;
        $this->variant = ['name' => $variant->name, 'title' => (string) $variant->title, 'body' => $variant->body, 'position' => $variant->position, 'is_default' => $variant->is_default, 'is_active' => $variant->is_active];
    }

    public function closeVariant(): void
    {
        $this->editing = 0;
        $this->resetValidation();
        unset($this->lint);
    }

    public function saveVariant(ManageAgreementBlocks $manage): void
    {
        $this->authorize('manage', AgreementTemplate::class);

        if ($this->editing === 0) {
            return;
        }

        $data = $this->validate([
            'variant.name' => ['required', 'string', 'max:255'],
            'variant.title' => [$this->block->kind->isNumbered() ? 'required' : 'nullable', 'string', 'max:255'],
            'variant.body' => ['required', 'string', 'max:100000'],
            'variant.position' => ['required', 'integer', 'min:1', 'max:999'],
            'variant.is_default' => ['boolean'],
            'variant.is_active' => ['boolean'],
        ], [], [
            'variant.name' => __('agreements.blocks.variant_name'),
            'variant.title' => __('agreements.blocks.variant_title'),
            'variant.body' => __('agreements.blocks.variant_body'),
            'variant.position' => __('agreements.blocks.variant_position'),
        ])['variant'];

        $existing = $this->editing > 0 ? $this->variants->firstWhere('id', $this->editing) : null;

        if ($this->editing > 0 && $existing === null) {
            $this->closeVariant();

            return;
        }

        try {
            $manage->saveVariant($this->block, $existing, [...$data, 'locale' => $this->locale, 'position' => (int) $data['position'], 'is_default' => (bool) $data['is_default'], 'is_active' => (bool) $data['is_active']], auth()->user());
        } catch (AgreementActionException $exception) {
            session()->flash('error', $exception->getMessage());

            return;
        }

        $this->refresh();
        $this->closeVariant();
        session()->flash('status', __('agreements.blocks.variant_saved'));
    }

    public function makeDefault(int $variantId, ManageAgreementBlocks $manage): void
    {
        $this->authorize('manage', AgreementTemplate::class);
        $this->onVariant($variantId, fn (AgreementBlockVariant $variant) => $manage->makeDefault($variant, auth()->user()));
    }

    public function toggleVariant(int $variantId, ManageAgreementBlocks $manage): void
    {
        $this->authorize('manage', AgreementTemplate::class);
        $this->onVariant($variantId, fn (AgreementBlockVariant $variant) => $manage->setVariantActive($variant, ! $variant->is_active, auth()->user()));
    }

    protected function onVariant(int $variantId, callable $action): void
    {
        $variant = $this->variants->firstWhere('id', $variantId);

        if ($variant === null) {
            return;
        }

        try {
            $action($variant);
        } catch (AgreementActionException $exception) {
            session()->flash('error', $exception->getMessage());
        }

        $this->refresh();
    }

    protected function refresh(): void
    {
        unset($this->block, $this->variants, $this->lint);
    }

    public function render(): View
    {
        return view('livewire.settings.agreement-block-editor', [
            'locales' => Locale::cases(),
            'kinds' => AgreementBlockKind::options(),
            'variableKeys' => AgreementVariables::KEYS,
        ])->title($this->block->displayName(Locale::current()->value));
    }
}
