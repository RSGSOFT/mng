<?php

namespace Tests\Concerns;

use App\Actions\Agreements\ManageAgreementBlocks;
use App\Actions\Agreements\ManageAgreementTemplates;
use App\Enums\AgreementBlockKind;
use App\Enums\AgreementKind;
use App\Enums\UserRole;
use App\Models\AgreementBlock;
use App\Models\AgreementBlockVariant;
use App\Models\AgreementTemplate;
use App\Models\User;
use App\Services\Reports\ReportExporter;
use Illuminate\Http\UploadedFile;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Agreement constructor fixtures: a small block library made through the real Actions, block-based
 * templates, and Excel goods files written with OpenSpout.
 */
trait BuildsAgreementBlocks
{
    /** @var list<string> */
    protected array $templateBlockCodes = ['preamble', 'subject', 'payment', 'delivery', 'signatures'];

    /**
     * Library: preamble and signatures (plain), subject with the goods table, payment with two
     * Russian variants and an Uzbek translation of the first, delivery, and a spare warranty block.
     */
    protected function seedBlockLibrary(): void
    {
        $this->libraryBlock('preamble', AgreementBlockKind::Plain, [
            ['name' => 'Преамбула', 'body' => "Договор № {{ agreement.number }}\n\n{{ company.legal_name }} и {{ customer.legal_name }} заключили договор."],
        ]);
        $this->libraryBlock('subject', AgreementBlockKind::Numbered, [
            ['name' => 'Поставка', 'title' => 'ПРЕДМЕТ', 'body' => "Поставщик передает товары.\n\nПеречень товаров:\n\n{{ order.lines_table }}\n\nТовар новый."],
        ]);
        $this->libraryBlock('payment', AgreementBlockKind::Numbered, [
            ['name' => 'Предоплата', 'title' => 'ОПЛАТА', 'body' => 'Предоплата 100%: {{ order.total }} ({{ order.total_in_words }}).'],
            ['name' => 'Отсрочка', 'title' => 'ОПЛАТА', 'body' => "Оплата в течение 10 дней после отгрузки.\n\nАванс не требуется.", 'position' => 2],
            ['locale' => 'uz', 'name' => 'Oldindan to‘lov', 'title' => 'TO‘LOV', 'body' => '100% oldindan to‘lov.'],
        ]);
        $this->libraryBlock('delivery', AgreementBlockKind::Numbered, [
            ['name' => 'Самовывоз', 'title' => 'ПОСТАВКА', 'body' => 'Самовывоз со склада.'],
        ]);
        $this->libraryBlock('warranty', AgreementBlockKind::Numbered, [
            ['name' => 'Гарантия 12 месяцев', 'title' => 'ГАРАНТИЯ', 'body' => 'Гарантия 12 месяцев.'],
        ]);
        $this->libraryBlock('signatures', AgreementBlockKind::Plain, [
            ['name' => 'Подписи', 'title' => 'ПОДПИСИ СТОРОН', 'body' => 'Продавец: {{ signatory.name }}'],
        ]);
    }

    /**
     * @param  list<array{name: string, body: string, title?: string, locale?: string, position?: int, is_default?: bool}>  $variants
     */
    protected function libraryBlock(string $code, AgreementBlockKind $kind, array $variants): AgreementBlock
    {
        $manage = app(ManageAgreementBlocks::class);
        $user = $this->libraryManager();
        $block = $manage->createBlock($code, $kind, $user);

        foreach ($variants as $variant) {
            $manage->saveVariant($block, null, ['locale' => 'ru', 'position' => 1, ...$variant], $user);
        }

        return $block;
    }

    /**
     * A published block-based template (the given languages) made of `$codes`.
     *
     * @param  list<string>|null  $codes
     * @param  list<string>  $locales
     */
    protected function blockTemplate(AgreementKind $kind, ?array $codes = null, array $locales = ['ru'], ?string $code = null): AgreementTemplate
    {
        $manage = app(ManageAgreementTemplates::class);
        $user = $this->libraryManager();
        $template = $manage->create($code ?? 'blocks-'.$kind->value, 'Block template '.$kind->value, $kind, $user);

        foreach ($locales as $locale) {
            $manage->publish($manage->saveDraft($template, $locale, '', [], $codes ?? $this->templateBlockCodes), $user);
        }

        return $template;
    }

    protected function variant(string $code, string $name): AgreementBlockVariant
    {
        return AgreementBlockVariant::query()->where('name', $name)->whereRelation('block', 'code', $code)->sole();
    }

    protected function libraryManager(): User
    {
        return User::query()->withRole(UserRole::Financist)->first() ?? User::factory()->financist()->create();
    }

    /**
     * An .xlsx upload with the given rows on its first sheet (strings stay text, numbers stay numbers).
     *
     * @param  list<list<string|int|float|null>>  $rows
     */
    protected function goodsFile(array $rows, string $name = 'goods.xlsx'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'goods').'.xlsx';
        $writer = new Writer;
        $writer->openToFile($path);

        foreach ($rows as $row) {
            $writer->addRow(ReportExporter::xlsxRow($row));
        }

        $writer->close();
        $content = (string) file_get_contents($path);
        @unlink($path);

        return UploadedFile::fake()->createWithContent($name, $content);
    }

    /**
     * The owner's sample table: the header of the accounting export and one row.
     *
     * @return list<list<string|int|float|null>>
     */
    protected function sampleGoodsRows(): array
    {
        return [
            ['№', 'Наименование товаров (работ, услуг)', 'Ед.', 'Кол-во', 'Цена', 'Стоимость поставки', 'НДС Ставка', 'НДС Сумма', 'Стоим. поставки с учетом НДС'],
            ['1', 'Кассовый прилавок МИНИ 1500', 'шт', '2', "3\u{00A0}437\u{00A0}500,00", "6\u{00A0}875\u{00A0}000,00", '12%', "825\u{00A0}000,00", "7\u{00A0}700\u{00A0}000,00"],
            ['', 'Итого', '', '', '', "6\u{00A0}875\u{00A0}000,00", '', "825\u{00A0}000,00", "7\u{00A0}700\u{00A0}000,00"],
        ];
    }
}
