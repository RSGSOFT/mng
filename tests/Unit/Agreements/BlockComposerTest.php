<?php

namespace Tests\Unit\Agreements;

use App\Services\Agreements\BlockComposer;
use App\Services\Agreements\TemplateRenderer;
use App\Services\Agreements\TemplateSanitizer;
use Tests\TestCase;

/**
 * Agreement constructor: section and point numbering, the goods table point, plain blocks, the
 * second-language fallback and the text lint.
 */
class BlockComposerTest extends TestCase
{
    private function composer(): BlockComposer
    {
        return new BlockComposer(new TemplateRenderer(new TemplateSanitizer));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function block(string $code, string $kind, ?string $title, string $body, array $overrides = []): array
    {
        return ['code' => $code, 'kind' => $kind, 'title' => $title, 'variant_id' => 1, 'variant_name' => $code, 'body' => $body, 'edited' => false, 'i18n' => [], ...$overrides];
    }

    public function test_numbered_blocks_get_running_section_and_point_numbers_and_plain_blocks_take_none(): void
    {
        $html = $this->composer()->compose([
            $this->block('preamble', 'plain', null, "Preamble line one\nline two"),
            $this->block('subject', 'numbered', 'SUBJECT', "First point.\n\nSecond point."),
            $this->block('note', 'plain', 'NOTE', 'Unnumbered note.'),
            $this->block('payment', 'numbered', 'PAYMENT', 'Pay on time.'),
        ], 'en');

        $this->assertStringContainsString('<p>Preamble line one<br>line two</p>', $html);
        $this->assertStringContainsString('<h2>1. SUBJECT</h2>', $html);
        $this->assertStringContainsString('<p>1.1. First point.</p>', $html);
        $this->assertStringContainsString('<p>1.2. Second point.</p>', $html);
        $this->assertStringContainsString('<h2>NOTE</h2>', $html);
        $this->assertStringContainsString('<p>Unnumbered note.</p>', $html);
        $this->assertStringContainsString('<h2>2. PAYMENT</h2>', $html);
        $this->assertStringContainsString('<p>2.1. Pay on time.</p>', $html);
    }

    public function test_the_goods_table_point_is_printed_without_a_number_and_numbering_continues_after_it(): void
    {
        $html = $this->composer()->compose([
            $this->block('subject', 'numbered', 'SUBJECT', "Goods are listed below.\n\nList of goods:\n\n{{ order.lines_table }}\n\n\n\nGoods are new."),
        ], 'en');

        $this->assertStringContainsString('<p>1.2. List of goods:</p>'."\n".'{{ order.lines_table }}'."\n".'<p>1.3. Goods are new.</p>', $html);
        $this->assertStringNotContainsString('1.4.', $html);
    }

    public function test_numbers_follow_when_a_block_is_removed(): void
    {
        $blocks = [
            $this->block('subject', 'numbered', 'SUBJECT', 'A.'),
            $this->block('payment', 'numbered', 'PAYMENT', 'B.'),
            $this->block('delivery', 'numbered', 'DELIVERY', "C.\n\nD."),
        ];
        unset($blocks[1]);

        $html = $this->composer()->compose(array_values($blocks), 'en');

        $this->assertStringContainsString('<h2>2. DELIVERY</h2>', $html);
        $this->assertStringContainsString('<p>2.2. D.</p>', $html);
        $this->assertStringNotContainsString('PAYMENT', $html);
    }

    public function test_second_language_uses_the_frozen_translation_unless_the_block_was_edited_by_hand(): void
    {
        $translated = $this->block('payment', 'numbered', 'ОПЛАТА', 'Предоплата.', ['i18n' => ['uz' => ['title' => 'TO‘LOV', 'body' => 'Oldindan to‘lov.']]]);

        $this->assertStringContainsString('<h2>1. TO‘LOV</h2>', $this->composer()->compose([$translated], 'uz'));
        $this->assertStringContainsString('<p>1.1. Oldindan to‘lov.</p>', $this->composer()->compose([$translated], 'uz'));
        $this->assertStringContainsString('1. ОПЛАТА', $this->composer()->compose([$translated], 'ru'));
        $this->assertStringContainsString('1.1. Предоплата.', $this->composer()->compose([$translated], 'en'), 'No translation: the primary text.');
        $this->assertStringContainsString('1.1. Предоплата.', $this->composer()->compose([[...$translated, 'edited' => true]], 'uz'), 'Edited by hand: the primary text.');
    }

    public function test_block_text_passes_the_template_lint(): void
    {
        $keys = fn (?string $title, string $body): array => array_column($this->composer()->lintText($title, $body), 'key');

        $this->assertSame([], $keys('PAYMENT', 'Total {{ order.total }} <strong>net</strong>.'));
        $this->assertContains('unknown_placeholders', $keys('PAYMENT', '{{ customer.password }}'));
        $this->assertContains('unsafe_markup', $keys('PAYMENT', '<script>alert(1)</script>'));
        $this->assertContains('unsafe_markup', $keys('<b>PAYMENT</b>', 'Text.'));
        $this->assertContains('undeclared_clauses', $keys('PAYMENT', '{{#clause:nda}}x{{/clause}}'));
        $this->assertSame(['blocks_empty'], array_column($this->composer()->lint([]), 'key'));
    }
}
