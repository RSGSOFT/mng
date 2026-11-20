<?php

namespace App\Services\Agreements;

use App\Enums\AgreementBlockKind;
use App\Models\AgreementBlock;
use App\Models\AgreementBlockVariant;
use App\Services\Agreements\Exceptions\AgreementActionException;

/**
 * The agreement constructor's text engine. A block body is plain text for accountants: points are
 * separated by a blank line and a single line break stays a line break. `compose()` turns the
 * frozen blocks of an agreement into the template HTML that TemplateRenderer then sanitizes and
 * fills with the variables snapshot:
 *
 *  - a numbered block takes the next section number N: heading "N. TITLE", points "N.M. text";
 *  - a plain block (preamble, requisites) takes no number and its points are plain paragraphs;
 *  - a point that is only `{{ order.lines_table }}` (the goods table), or that starts with a
 *    block-level tag (h1-h4, table, ul, ol, div, p, hr, blockquote), is printed as it is and gets
 *    no number, so numbering stays continuous around the table.
 *
 * Second language: each frozen block carries `i18n` (the same variant in the other languages,
 * copied when the block was taken from the library). A block that was edited by hand, or has no
 * translation, prints its primary text in every language.
 *
 * @phpstan-type FrozenBlock array{code: string, kind: string, title: string|null, variant_id: int|null, variant_name: string|null, body: string, edited: bool, i18n?: array<string, array{title: string|null, body: string}>}
 */
class BlockComposer
{
    public const GOODS_TABLE_POINT = '/^\{\{\s*order\.lines_table\s*\}\}$/';

    protected const RAW_POINT = '/^<(h[1-4]|table|ul|ol|div|p|hr|blockquote)\b/i';

    public function __construct(protected TemplateRenderer $renderer) {}

    /**
     * The frozen copy of a library variant that an agreement keeps.
     *
     * @return FrozenBlock
     */
    public function entry(AgreementBlock $block, AgreementBlockVariant $variant): array
    {
        $translations = AgreementBlockVariant::query()
            ->where('block_id', $block->id)
            ->where('position', $variant->position)
            ->where('locale', '!=', $variant->locale)
            ->where('is_active', true)
            ->orderBy('id')
            ->get()
            ->mapWithKeys(fn (AgreementBlockVariant $other): array => [$other->locale => ['title' => $other->title, 'body' => $other->body]])
            ->all();

        return [
            'code' => $block->code,
            'kind' => $block->kind->value,
            'title' => $variant->title,
            'variant_id' => $variant->id,
            'variant_name' => $variant->name,
            'body' => $variant->body,
            'edited' => false,
            'i18n' => $translations,
        ];
    }

    /**
     * Frozen blocks for a list of block codes: the default variant of each in the language.
     *
     * @param  list<string>  $codes
     * @return list<FrozenBlock>
     */
    public function freeze(array $codes, string $locale): array
    {
        $blocks = AgreementBlock::query()->whereIn('code', $codes)->where('is_active', true)->get()->keyBy('code');
        $entries = [];

        foreach ($codes as $code) {
            $block = $blocks->get($code);
            $variant = $block?->defaultVariant($locale);

            if ($block === null || $variant === null) {
                throw new AgreementActionException('block_unavailable', ['code' => $code]);
            }

            $entries[] = $this->entry($block, $variant);
        }

        return $entries;
    }

    /**
     * Problems of a block list used by a template version: unknown or inactive blocks and blocks
     * without an active variant in the language.
     *
     * @param  list<string>  $codes
     * @return list<array{key: string, params: array<string, string>}>
     */
    public function lintCodes(array $codes, string $locale): array
    {
        if ($codes === []) {
            return [['key' => 'blocks_empty', 'params' => []]];
        }

        $errors = [];

        if (count($codes) !== count(array_unique($codes))) {
            $errors[] = ['key' => 'blocks_duplicate', 'params' => []];
        }

        $blocks = AgreementBlock::query()->whereIn('code', $codes)->get()->keyBy('code');
        $missing = [];
        $untranslated = [];

        foreach (array_unique($codes) as $code) {
            $block = $blocks->get($code);

            if ($block === null || ! $block->is_active) {
                $missing[] = $code;
            } elseif ($block->defaultVariant($locale) === null) {
                $untranslated[] = $code;
            }
        }

        if ($missing !== []) {
            $errors[] = ['key' => 'blocks_missing', 'params' => ['codes' => implode(', ', $missing)]];
        }

        if ($untranslated !== []) {
            $errors[] = ['key' => 'blocks_no_variant', 'params' => ['codes' => implode(', ', $untranslated)]];
        }

        return $errors;
    }

    /**
     * Problems in the text of one block: the template lint (unknown placeholders, clauses, unsafe
     * markup) on the body, and a heading that must be plain text.
     *
     * @return list<array{key: string, params: array<string, string>}>
     */
    public function lintText(?string $title, string $body): array
    {
        $errors = $this->renderer->lint($body, []);
        $title = (string) $title;

        if ($title !== strip_tags($title) && ! in_array('unsafe_markup', array_column($errors, 'key'), true)) {
            $errors[] = ['key' => 'unsafe_markup', 'params' => []];
        }

        $unknown = array_values(array_diff($this->renderer->placeholders($title), AgreementVariables::KEYS));

        if ($unknown !== []) {
            $errors[] = ['key' => 'unknown_placeholders', 'params' => ['keys' => implode(', ', $unknown)]];
        }

        return $errors;
    }

    /**
     * Problems in the frozen blocks of an agreement, each reported once.
     *
     * @param  list<FrozenBlock>  $blocks
     * @return list<array{key: string, params: array<string, string>}>
     */
    public function lint(array $blocks): array
    {
        if ($blocks === []) {
            return [['key' => 'blocks_empty', 'params' => []]];
        }

        $errors = [];

        foreach ($blocks as $block) {
            foreach ($this->lintText($block['title'] ?? null, (string) ($block['body'] ?? '')) as $error) {
                $errors[$error['key'].'|'.implode('|', $error['params'])] = $error;
            }
        }

        return array_values($errors);
    }

    /**
     * The points of a body: parts separated by one or more blank lines.
     *
     * @return list<string>
     */
    public function points(string $body): array
    {
        $parts = preg_split('/\R[ \t]*(?:\R[ \t]*)+/u', trim(str_replace("\r\n", "\n", $body))) ?: [];

        return array_values(array_filter(array_map(trim(...), $parts), fn (string $part): bool => $part !== ''));
    }

    /**
     * Template HTML (placeholders not yet replaced) of the blocks in one language.
     *
     * @param  list<FrozenBlock>  $blocks
     */
    public function compose(array $blocks, string $locale): string
    {
        $html = '';
        $section = 0;

        foreach ($blocks as $block) {
            $text = $this->text($block, $locale);
            $numbered = ($block['kind'] ?? null) === AgreementBlockKind::Numbered->value;
            $title = trim((string) $text['title']);

            if ($numbered) {
                $section++;
                $html .= '<h2>'.$section.'. '.e($title)."</h2>\n";
            } elseif ($title !== '') {
                $html .= '<h2>'.e($title)."</h2>\n";
            }

            $point = 0;

            foreach ($this->points($text['body']) as $part) {
                if (preg_match(self::GOODS_TABLE_POINT, $part) === 1 || preg_match(self::RAW_POINT, $part) === 1) {
                    $html .= $part."\n";

                    continue;
                }

                $lines = implode('<br>', array_map(trim(...), preg_split('/\R/u', $part) ?: []));
                $html .= '<p>'.($numbered ? $section.'.'.(++$point).'. ' : '').$lines."</p>\n";
            }
        }

        return $html;
    }

    /**
     * Title and body of a frozen block in a language (see the class comment for the fallback).
     *
     * @param  FrozenBlock  $block
     * @return array{title: string|null, body: string}
     */
    public function text(array $block, string $locale): array
    {
        $translation = ($block['edited'] ?? false) ? null : ($block['i18n'][$locale] ?? null);

        return [
            'title' => $translation['title'] ?? ($translation !== null ? null : ($block['title'] ?? null)),
            'body' => (string) ($translation['body'] ?? $block['body'] ?? ''),
        ];
    }
}
