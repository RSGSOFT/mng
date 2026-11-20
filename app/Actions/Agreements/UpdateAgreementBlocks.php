<?php

namespace App\Actions\Agreements;

use App\Models\ActivityLog;
use App\Models\Agreement;
use App\Models\AgreementBlock;
use App\Models\AgreementBlockVariant;
use App\Models\User;
use App\Services\Agreements\BlockComposer;
use App\Services\Agreements\Exceptions\AgreementActionException;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * The agreement constructor on one draft: the accountant changes the frozen blocks of this
 * agreement only. A block is addressed by its code (a code appears once per agreement).
 *
 *  - changeVariant: another variant of the block from the library (replaces title and text);
 *  - edit: title and text typed by hand for this agreement (`edited`, the variant it came from stays shown);
 *  - reset: back to the current library text of its variant;
 *  - remove / add / move: the list itself; section and point numbers follow when the text is composed.
 *
 * Same rules as UpdateAgreementDraft: only while the agreement is a draft (after a re-issue the
 * draft is the next version, the sent text stays stored), the variables and the non-standard flags
 * are re-resolved after each change (hand-edited, added or removed blocks send the agreement to
 * review, see AgreementValidator::nonStandardReasons), and each change is written to the
 * agreement's activity log as `blocks_changed`.
 */
class UpdateAgreementBlocks
{
    public function __construct(protected GenerateAgreement $generate, protected BlockComposer $composer) {}

    public function changeVariant(Agreement $agreement, User $user, string $code, int $variantId): Agreement
    {
        return $this->change($agreement, $user, 'variant', $code, function (array $blocks) use ($code, $variantId): array {
            $index = $this->indexOf($blocks, $code);
            $blocks[$index] = $this->composer->entry(...$this->libraryVariant($code, $variantId));

            return $blocks;
        });
    }

    public function edit(Agreement $agreement, User $user, string $code, ?string $title, string $body): Agreement
    {
        return $this->change($agreement, $user, 'edited', $code, function (array $blocks) use ($code, $title, $body): array {
            $index = $this->indexOf($blocks, $code);
            $title = trim((string) $title) ?: null;
            $body = trim(str_replace("\r\n", "\n", $body));
            $problems = $this->composer->lintText($title, $body);

            if ($body === '') {
                $problems[] = ['key' => 'blocks_empty', 'params' => []];
            }

            if ($problems !== []) {
                throw new AgreementActionException('block_invalid', ['problems' => implode('; ', array_map(fn (array $error): string => __('agreements.validation.template_'.$error['key'], $error['params']), $problems))]);
            }

            if ($title === ($blocks[$index]['title'] ?? null) && $body === $blocks[$index]['body']) {
                return $blocks;
            }

            $blocks[$index] = [...$blocks[$index], 'title' => $title, 'body' => $body, 'edited' => true, 'i18n' => []];

            return $blocks;
        });
    }

    public function reset(Agreement $agreement, User $user, string $code): Agreement
    {
        return $this->change($agreement, $user, 'reset', $code, function (array $blocks) use ($code): array {
            $index = $this->indexOf($blocks, $code);
            $blocks[$index] = $this->composer->entry(...$this->libraryVariant($code, (int) ($blocks[$index]['variant_id'] ?? 0)));

            return $blocks;
        });
    }

    public function remove(Agreement $agreement, User $user, string $code): Agreement
    {
        return $this->change($agreement, $user, 'removed', $code, function (array $blocks) use ($code): array {
            unset($blocks[$this->indexOf($blocks, $code)]);

            return array_values($blocks);
        });
    }

    /** Adds a library block at the end (default variant of the document language, or the chosen one). */
    public function add(Agreement $agreement, User $user, string $code, ?int $variantId = null): Agreement
    {
        return $this->change($agreement, $user, 'added', $code, function (array $blocks, Agreement $agreement) use ($code, $variantId): array {
            if (in_array($code, array_column($blocks, 'code'), true)) {
                throw new AgreementActionException('block_already_added');
            }

            $blocks[] = $variantId !== null
                ? $this->composer->entry(...$this->libraryVariant($code, $variantId))
                : $this->composer->freeze([$code], $agreement->document_locale)[0];

            return $blocks;
        });
    }

    /** Moves a block one place up (-1) or down (+1); at the edge nothing changes. */
    public function move(Agreement $agreement, User $user, string $code, int $direction): Agreement
    {
        return $this->change($agreement, $user, 'moved', $code, function (array $blocks) use ($code, $direction): array {
            $index = $this->indexOf($blocks, $code);
            $target = $index + ($direction < 0 ? -1 : 1);

            if (! array_key_exists($target, $blocks)) {
                return $blocks;
            }

            [$blocks[$index], $blocks[$target]] = [$blocks[$target], $blocks[$index]];

            return $blocks;
        });
    }

    /**
     * @param  Closure(list<array<string, mixed>>, Agreement): list<array<string, mixed>>  $mutate
     */
    protected function change(Agreement $agreement, User $user, string $action, string $code, Closure $mutate): Agreement
    {
        return DB::transaction(function () use ($agreement, $user, $action, $code, $mutate): Agreement {
            $agreement = Agreement::query()->lockForUpdate()->findOrFail($agreement->id);

            if (! $agreement->status->isEditable()) {
                throw new AgreementActionException('not_editable');
            }

            if (! $agreement->isBlockBased()) {
                throw new AgreementActionException('not_block_based');
            }

            $before = $agreement->blocks;
            $after = $mutate($before, $agreement);

            if ($after === $before) {
                return $agreement;
            }

            $agreement->blocks = $after;
            $agreement->save();

            ActivityLog::query()->create([
                'subject_type' => $agreement->getMorphClass(),
                'subject_id' => $agreement->id,
                'causer_id' => $user->id,
                'event' => 'blocks_changed',
                'properties' => ['action' => $action, 'code' => $code, 'version' => $agreement->version],
            ]);

            return $this->generate->refresh($agreement);
        });
    }

    /**
     * @param  list<array<string, mixed>>  $blocks
     */
    protected function indexOf(array $blocks, string $code): int
    {
        $index = array_search($code, array_column($blocks, 'code'), true);

        if ($index === false) {
            throw new AgreementActionException('block_not_in_agreement', ['code' => $code]);
        }

        return (int) $index;
    }

    /**
     * An active variant of an active library block.
     *
     * @return array{0: AgreementBlock, 1: AgreementBlockVariant}
     */
    protected function libraryVariant(string $code, int $variantId): array
    {
        $block = AgreementBlock::query()->where('code', $code)->where('is_active', true)->first();
        $variant = $block === null ? null : AgreementBlockVariant::query()->whereKey($variantId)->where('block_id', $block->id)->where('is_active', true)->first();

        if ($block === null || $variant === null) {
            throw new AgreementActionException('block_variant_unavailable');
        }

        return [$block, $variant];
    }
}
