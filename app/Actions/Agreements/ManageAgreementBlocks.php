<?php

namespace App\Actions\Agreements;

use App\Enums\AgreementBlockKind;
use App\Models\AgreementBlock;
use App\Models\AgreementBlockVariant;
use App\Models\User;
use App\Services\Agreements\BlockComposer;
use App\Services\Agreements\Exceptions\AgreementActionException;
use Illuminate\Support\Facades\DB;

/**
 * The block library of the agreement constructor (Settings > Agreement blocks): blocks and their
 * variants per language. A variant's text passes the same lint as a template body. Each block has
 * exactly one default variant per language among its active variants: the first variant becomes
 * the default, choosing a new default clears the old one, and the default cannot be switched off
 * while another active variant could take its place. Library edits never change existing
 * agreements, which keep a frozen copy.
 */
class ManageAgreementBlocks
{
    public function __construct(protected BlockComposer $composer) {}

    public function createBlock(string $code, AgreementBlockKind $kind, User $user): AgreementBlock
    {
        if (AgreementBlock::query()->where('code', $code)->exists()) {
            throw new AgreementActionException('block_code_taken', ['code' => $code]);
        }

        return AgreementBlock::query()->create([
            'code' => $code,
            'kind' => $kind,
            'position' => (int) AgreementBlock::query()->max('position') + 1,
            'is_active' => true,
        ]);
    }

    /**
     * @param  array{kind?: AgreementBlockKind, position?: int, is_active?: bool}  $data
     */
    public function updateBlock(AgreementBlock $block, array $data, User $user): AgreementBlock
    {
        $block->fill(array_intersect_key($data, array_flip(['kind', 'position', 'is_active'])))->save();

        return $block;
    }

    /**
     * Creates a variant (no `$variant`) or updates one.
     *
     * @param  array{locale: string, name: string, title?: string|null, body: string, position?: int|null, is_default?: bool, is_active?: bool}  $data
     */
    public function saveVariant(AgreementBlock $block, ?AgreementBlockVariant $variant, array $data, User $user): AgreementBlockVariant
    {
        if ($variant !== null && $variant->block_id !== $block->id) {
            throw new AgreementActionException('block_variant_foreign');
        }

        $title = $block->kind->isNumbered() ? trim((string) ($data['title'] ?? '')) : (trim((string) ($data['title'] ?? '')) ?: null);

        if ($block->kind->isNumbered() && $title === '') {
            throw new AgreementActionException('block_title_required');
        }

        $problems = $this->composer->lintText($title, $data['body']);

        if (trim($data['body']) === '') {
            $problems[] = ['key' => 'blocks_empty', 'params' => []];
        }

        if ($problems !== []) {
            throw new AgreementActionException('block_invalid', ['problems' => implode('; ', array_map(fn (array $error): string => __('agreements.validation.template_'.$error['key'], $error['params']), $problems))]);
        }

        return DB::transaction(function () use ($block, $variant, $data, $title): AgreementBlockVariant {
            $variant ??= new AgreementBlockVariant(['block_id' => $block->id, 'locale' => $data['locale'], 'is_default' => false]);
            $position = $data['position'] ?? ($variant->exists ? $variant->position : (int) $block->variants()->where('locale', $data['locale'])->max('position') + 1);

            $variant->fill([
                'locale' => $data['locale'],
                'name' => trim($data['name']),
                'title' => $title,
                'body' => trim(str_replace("\r\n", "\n", $data['body'])),
                'position' => max(1, (int) $position),
                'is_active' => (bool) ($data['is_active'] ?? true),
            ])->save();

            if ($data['is_default'] ?? false) {
                $variant->is_default = true;
            }

            $this->settleDefault($block, $variant->locale, $variant->is_default && $variant->is_active ? $variant : null);

            return $variant->fresh();
        });
    }

    public function makeDefault(AgreementBlockVariant $variant, User $user): AgreementBlockVariant
    {
        if (! $variant->is_active) {
            throw new AgreementActionException('block_default_inactive');
        }

        return DB::transaction(function () use ($variant): AgreementBlockVariant {
            $this->settleDefault($variant->block, $variant->locale, $variant);

            return $variant->fresh();
        });
    }

    public function setVariantActive(AgreementBlockVariant $variant, bool $active, User $user): AgreementBlockVariant
    {
        return DB::transaction(function () use ($variant, $active): AgreementBlockVariant {
            $variant->forceFill(['is_active' => $active])->save();
            $this->settleDefault($variant->block, $variant->locale, null);

            return $variant->fresh();
        });
    }

    /**
     * Leaves exactly one default among the active variants of a block and language: the preferred
     * one, else the current default if it is still active, else the first active variant.
     */
    protected function settleDefault(AgreementBlock $block, string $locale, ?AgreementBlockVariant $preferred): void
    {
        $variants = AgreementBlockVariant::query()->where('block_id', $block->id)->where('locale', $locale)->orderBy('position')->orderBy('id')->lockForUpdate()->get();
        $active = $variants->where('is_active', true);
        $default = $preferred !== null ? $active->firstWhere('id', $preferred->id) : null;
        $default ??= $active->firstWhere('is_default', true) ?? $active->first();

        foreach ($variants as $variant) {
            $isDefault = $default !== null && $variant->id === $default->id;

            if ($variant->is_default !== $isDefault) {
                $variant->forceFill(['is_default' => $isDefault])->save();
            }
        }
    }
}
