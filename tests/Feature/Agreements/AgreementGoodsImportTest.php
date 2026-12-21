<?php

namespace Tests\Feature\Agreements;

use App\Actions\Agreements\GenerateAgreement;
use App\Actions\Agreements\ImportAgreementLines;
use App\Actions\Agreements\SendAgreement;
use App\Actions\Orders\ConfirmOrder;
use App\Enums\AgreementChannel;
use App\Enums\AgreementKind;
use App\Enums\Locale;
use App\Livewire\Agreements\GoodsTable;
use App\Models\ActivityLog;
use App\Models\Agreement;
use App\Models\Customer;
use App\Models\User;
use App\Services\Agreements\AgreementRenderer;
use App\Services\Agreements\AgreementValidator;
use App\Services\Agreements\Exceptions\AgreementActionException;
use App\Services\Agreements\GoodsTableReader;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Concerns\BuildsAgreementBlocks;
use Tests\Concerns\BuildsOrders;
use Tests\TestCase;

/**
 * Agreement constructor: the goods table of a draft from an Excel file. Upload, column mapping,
 * import, replace and remove on the agreement page; totals, VAT and the amount in words in the
 * variables snapshot; the table on the print page.
 */
class AgreementGoodsImportTest extends TestCase
{
    use BuildsAgreementBlocks, BuildsOrders, RefreshDatabase;

    private User $accountant;

    private User $rep;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('tmp-for-tests');
        $this->setUpCompany();
        $this->seedAgreementTemplates();
        $this->seedBlockLibrary();
        $this->accountant = User::factory()->accountant()->create();
        $this->rep = User::factory()->operator()->create();
        $this->customer = $this->agreementReadyCustomer($this->rep);
    }

    private function customerAgreement(): Agreement
    {
        return app(GenerateAgreement::class)->handle(AgreementKind::Framework, $this->customer, null, $this->accountant, [
            'template_id' => $this->blockTemplate(AgreementKind::Framework)->id, 'locale' => 'ru',
        ]);
    }

    public function test_the_accountant_imports_the_sample_table_without_an_order(): void
    {
        $agreement = $this->customerAgreement();

        Livewire::actingAs($this->accountant)->test(GoodsTable::class, ['agreementId' => $agreement->id])
            ->set('file', $this->goodsFile($this->sampleGoodsRows(), 'Счет 15.xlsx'))
            ->assertHasNoErrors()
            ->assertSet('mapping', ['name' => '1', 'unit' => '2', 'quantity' => '3', 'price' => '4', 'vat_rate' => '6', 'net' => '5', 'vat' => '7', 'gross' => '8'])
            ->assertSee('data-goods-mapping', false)
            ->assertSee('Кассовый прилавок МИНИ 1500')
            ->assertSee('data-goods-result', false)
            ->call('import')
            ->assertSet('error', '')
            ->assertSet('file', null)
            ->assertDispatched('agreement-updated')
            ->assertSee('data-goods-current', false)
            ->assertSee('Счет 15.xlsx');

        $agreement->refresh();
        $this->assertSame([770_000_000, 'UZS'], [$agreement->value_minor, $agreement->currency]);
        $this->assertSame(['Счет 15.xlsx', $this->accountant->id, []], [$agreement->lines['source']['file'], $agreement->lines['source']['imported_by'], $agreement->lines['source']['warnings']]);
        $this->assertSame(['Кассовый прилавок МИНИ 1500', 'шт', '2.000', 343_750_000, 687_500_000, 1200, 82_500_000, 770_000_000], array_values(array_intersect_key($agreement->lines['rows'][0], array_flip(['name', 'unit', 'quantity', 'price', 'net', 'vat_bp', 'vat', 'gross']))));

        $variables = $agreement->variables;
        $this->assertSame(['t' => 'money', 'a' => 770_000_000, 'c' => 'UZS'], $variables['order.total']);
        $this->assertSame(['t' => 'money', 'a' => 82_500_000, 'c' => 'UZS'], $variables['order.vat']);
        $this->assertSame(['t' => 'money', 'a' => 687_500_000, 'c' => 'UZS'], $variables['order.net']);
        $this->assertSame(['t' => 'words', 'a' => 770_000_000, 'c' => 'UZS'], $variables['order.total_in_words']);
        $this->assertSame('UZS', $variables['order.currency']);
        $this->assertCount(1, $variables['order.lines_table']['rows']);
        $this->assertSame([], app(AgreementValidator::class)->errors($agreement));
        $this->assertSame(1, ActivityLog::query()->where('event', 'lines_imported')->where('subject_id', $agreement->id)->where('causer_id', $this->accountant->id)->count());

        $html = app(AgreementRenderer::class)->preview($agreement, Locale::Ru);
        $this->assertMatchesRegularExpression('#<p>1\.2\. Перечень товаров:</p>\s*<table>.*Кассовый прилавок МИНИ 1500.*</table>\s*<p>1\.3\. Товар новый\.</p>#su', $html);
        $this->assertStringContainsString("2.1. Предоплата 100%: 7\u{00A0}700\u{00A0}000,00\u{00A0}UZS (", $html);

        $this->actingAs($this->accountant)->get(route('agreements.print', $agreement))
            ->assertOk()
            ->assertSee('Кассовый прилавок МИНИ 1500')
            ->assertSee("7\u{00A0}700\u{00A0}000,00\u{00A0}UZS");
    }

    public function test_the_mapping_can_be_corrected_and_a_missing_required_column_blocks_the_import(): void
    {
        $agreement = $this->customerAgreement();
        $file = $this->goodsFile([
            ['Позиция', 'Кол-во', 'Колонка А', 'Колонка Б'],
            ['Стол', 2, 100, '150,50'],
        ]);

        $page = Livewire::actingAs($this->accountant)->test(GoodsTable::class, ['agreementId' => $agreement->id])
            ->set('file', $file)
            ->assertSee(__('agreements.errors.goods_header_missing'))
            ->assertDontSee('data-goods-mapping', false);

        $this->assertNull($agreement->fresh()->lines);

        $page->set('file', $this->goodsFile([
            ['Наименование', 'Кол-во', 'Колонка А', 'Колонка Б'],
            ['Стол', 2, 100, '150,50'],
        ]))
            ->assertSet('mapping.price', '')
            ->assertSee(__('agreements.errors.goods_columns_required', ['columns' => __('agreements.goods.columns.price')]))
            ->call('import')
            ->assertSet('error', __('agreements.errors.goods_columns_required', ['columns' => __('agreements.goods.columns.price')]));

        $this->assertNull($agreement->fresh()->lines);

        $page->set('mapping.price', '3')
            ->assertSee('data-goods-result', false)
            ->call('import')
            ->assertSet('error', '');

        $this->assertSame([15_050, 30_100, 3_612, 33_712], array_values(array_intersect_key($agreement->fresh()->lines['rows'][0], array_flip(['price', 'net', 'vat', 'gross']))));
    }

    public function test_importing_again_replaces_the_table_and_it_can_be_removed(): void
    {
        $agreement = $this->customerAgreement();
        $reader = fn (array $rows): array => app(GoodsTableReader::class)->parse(
            ($sheet = app(GoodsTableReader::class)->sheet(($file = $this->goodsFile($rows))->getRealPath(), $file->getClientOriginalName())), $sheet['guesses'], 'UZS',
        );
        $import = app(ImportAgreementLines::class);

        $first = $reader($this->sampleGoodsRows());
        $import->handle($agreement, $this->accountant, $first['table'], 'first.xlsx', $first['warnings']);
        $second = $reader([['Наименование', 'Кол-во', 'Цена', 'НДС Сумма'], ['Стол', 1, 100, 15], ['Стул', 2, 50, '']]);
        $import->handle($agreement, $this->accountant, $second['table'], 'second.xlsx', $second['warnings']);

        $agreement->refresh();
        $this->assertSame(['Стол', 'Стул'], array_column($agreement->lines['rows'], 'name'));
        $this->assertSame([22_700, 'second.xlsx'], [$agreement->value_minor, $agreement->lines['source']['file']]);
        $this->assertSame([['row' => 2, 'field' => 'vat', 'file' => 1_500, 'calculated' => 1_200]], $agreement->lines['source']['warnings']);

        Livewire::actingAs($this->accountant)->test(GoodsTable::class, ['agreementId' => $agreement->id])
            ->assertSee('data-goods-warnings', false)
            ->call('removeTable')
            ->assertSet('error', '')
            ->assertDispatched('agreement-updated')
            ->assertDontSee('data-goods-current', false);

        $agreement->refresh();
        $this->assertNull($agreement->lines);
        $this->assertNull($agreement->value_minor);
        $this->assertArrayNotHasKey('order.lines_table', $agreement->variables);
        $this->assertSame(1, ActivityLog::query()->where('event', 'lines_removed')->where('subject_id', $agreement->id)->count());
    }

    public function test_imported_rows_take_precedence_over_the_order_lines(): void
    {
        $order = $this->simpleOrder($this->rep, '3', '10', $this->customer);
        app(ConfirmOrder::class)->handle($order, $this->rep);
        $order->refresh();
        $agreement = app(GenerateAgreement::class)->handle(AgreementKind::Order, $this->customer, $order, $this->accountant, ['locale' => 'ru']);
        $this->assertSame($order->gross_minor, $agreement->variables['order.total']['a']);

        Livewire::actingAs($this->accountant)->test(GoodsTable::class, ['agreementId' => $agreement->id])
            ->set('file', $this->goodsFile($this->sampleGoodsRows()))
            ->call('import')
            ->assertSet('error', '');

        $agreement->refresh();
        $this->assertSame(770_000_000, $agreement->variables['order.total']['a']);
        $this->assertSame('Кассовый прилавок МИНИ 1500', $agreement->variables['order.lines_table']['rows'][0]['name']);
        $this->assertSame($order->number, $agreement->variables['order.number'], 'The other order values stay.');
        $this->assertSame(770_000_000, $agreement->value_minor);
        $this->assertSame([], app(AgreementValidator::class)->errors($agreement), 'The value follows the table, not the order.');
        $this->assertStringContainsString('Кассовый прилавок МИНИ 1500', app(AgreementRenderer::class)->preview($agreement, Locale::Ru));

        app(ImportAgreementLines::class)->remove($agreement, $this->accountant);
        $agreement->refresh();
        $this->assertSame([$order->gross_minor, $order->gross_minor], [$agreement->value_minor, $agreement->variables['order.total']['a']]);
        $this->assertSame('Pump', $agreement->variables['order.lines_table']['rows'][0]['name']);
    }

    public function test_wrong_files_are_refused_with_a_translated_message(): void
    {
        $agreement = $this->customerAgreement();

        Livewire::actingAs($this->accountant)->test(GoodsTable::class, ['agreementId' => $agreement->id])
            ->set('file', UploadedFile::fake()->createWithContent('goods.csv', "Наименование;Кол-во;Цена\nСтол;1;100"))
            ->assertHasErrors('file')
            ->assertSee(__('agreements.errors.goods_file_format'))
            ->assertSet('file', null);

        Livewire::actingAs($this->accountant)->test(GoodsTable::class, ['agreementId' => $agreement->id])
            ->set('file', UploadedFile::fake()->createWithContent('goods.xlsx', 'not a spreadsheet'))
            ->assertSee(__('agreements.errors.goods_file_format'))
            ->call('import')
            ->assertSet('error', __('agreements.errors.goods_file_format'));

        config(['agreements.goods_import.max_rows' => 1]);

        Livewire::actingAs($this->accountant)->test(GoodsTable::class, ['agreementId' => $agreement->id])
            ->set('file', $this->goodsFile([['Наименование', 'Кол-во', 'Цена'], ['Стол', 1, 100], ['Стул', 1, 50]]))
            ->assertSee(__('agreements.errors.goods_too_many_rows', ['max' => 1]))
            ->call('import')
            ->assertSet('error', __('agreements.errors.goods_too_many_rows', ['max' => 1]));

        $this->assertNull($agreement->fresh()->lines);
    }

    public function test_the_table_is_locked_for_sent_agreements_and_for_users_who_cannot_prepare(): void
    {
        $agreement = $this->customerAgreement();
        $table = ['currency' => 'UZS', 'rows' => [['name' => 'Стол', 'unit' => 'шт', 'quantity' => '1.000', 'price' => 10_000, 'net' => 10_000, 'vat_bp' => 1200, 'vat_exempt' => false, 'vat' => 1_200, 'gross' => 11_200, 'option' => null]], 'net' => 10_000, 'vat' => 1_200, 'gross' => 11_200];

        $page = fn (User $user) => Livewire::actingAs($user)->test(GoodsTable::class, ['agreementId' => $agreement->id]);
        $page($this->rep)->set('file', $this->goodsFile($this->sampleGoodsRows()))->assertForbidden();
        $page($this->rep)->call('removeTable')->assertForbidden();
        $page($this->rep)->call('import')->assertForbidden();

        app(ImportAgreementLines::class)->handle($agreement, $this->accountant, $table, 'goods.xlsx');
        app(SendAgreement::class)->handle($agreement->fresh(), $this->accountant, [AgreementChannel::Print]);

        foreach ([
            fn () => app(ImportAgreementLines::class)->handle($agreement, $this->accountant, $table, 'again.xlsx'),
            fn () => app(ImportAgreementLines::class)->remove($agreement, $this->accountant),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('A sent agreement cannot be changed.');
            } catch (AgreementActionException $exception) {
                $this->assertSame('not_editable', $exception->key);
            }
        }

        $page($this->accountant)->call('removeTable')->assertForbidden();
        $this->assertSame('goods.xlsx', $agreement->fresh()->lines['source']['file']);
    }
}
