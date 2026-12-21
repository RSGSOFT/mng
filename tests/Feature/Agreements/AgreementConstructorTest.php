<?php

namespace Tests\Feature\Agreements;

use App\Actions\Agreements\GenerateAgreement;
use App\Actions\Agreements\ManageAgreementBlocks;
use App\Actions\Agreements\ReissueAgreement;
use App\Actions\Agreements\ReviewAgreement;
use App\Actions\Agreements\SendAgreement;
use App\Actions\Agreements\UpdateAgreementBlocks;
use App\Actions\Agreements\UpdateAgreementDraft;
use App\Enums\AgreementChannel;
use App\Enums\AgreementKind;
use App\Enums\AgreementStatus;
use App\Enums\Locale;
use App\Livewire\Agreements\BlocksEditor;
use App\Livewire\Agreements\Show;
use App\Livewire\Customers\Finance;
use App\Models\ActivityLog;
use App\Models\Agreement;
use App\Models\AgreementBlock;
use App\Models\AgreementTemplate;
use App\Models\Customer;
use App\Models\User;
use App\Services\Agreements\AgreementRenderer;
use App\Services\Agreements\Exceptions\AgreementActionException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsAgreementBlocks;
use Tests\Concerns\BuildsOrders;
use Tests\TestCase;

/**
 * Agreement constructor on one agreement: a draft generated from a block-based template keeps a
 * frozen copy of its blocks; the accountant swaps variants, edits by hand, resets, removes, adds
 * and moves blocks while it is a draft; numbering follows; the print page shows the result.
 */
class AgreementConstructorTest extends TestCase
{
    use BuildsAgreementBlocks, BuildsOrders, RefreshDatabase;

    private User $accountant;

    private Customer $customer;

    private AgreementTemplate $template;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCompany();
        $this->seedAgreementTemplates();
        $this->seedBlockLibrary();
        $this->accountant = User::factory()->accountant()->create();
        $this->customer = $this->agreementReadyCustomer(User::factory()->operator()->create());
        $this->template = $this->blockTemplate(AgreementKind::Framework);
    }

    /**
     * @param  array<string, mixed>  $options
     */
    private function generate(array $options = []): Agreement
    {
        return app(GenerateAgreement::class)->handle(AgreementKind::Framework, $this->customer, null, $this->accountant, ['template_id' => $this->template->id, 'locale' => 'ru', ...$options]);
    }

    private function text(Agreement $agreement, Locale $locale = Locale::Ru): string
    {
        return app(AgreementRenderer::class)->preview($agreement->fresh(), $locale);
    }

    private function blocks(): UpdateAgreementBlocks
    {
        return app(UpdateAgreementBlocks::class);
    }

    public function test_generation_freezes_the_default_variant_of_each_block(): void
    {
        $agreement = $this->generate();

        $this->assertSame($this->templateBlockCodes, array_column($agreement->blocks, 'code'));
        $payment = $agreement->blocks[2];
        $this->assertSame(['numbered', 'ОПЛАТА', 'Предоплата', false], [$payment['kind'], $payment['title'], $payment['variant_name'], $payment['edited']]);
        $this->assertSame($this->variant('payment', 'Предоплата')->id, $payment['variant_id']);
        $this->assertSame(['uz' => ['title' => 'TO‘LOV', 'body' => '100% oldindan to‘lov.']], $payment['i18n']);
        $this->assertFalse($agreement->is_non_standard);

        $html = $this->text($agreement);
        $this->assertStringContainsString('<p>Договор № '.$agreement->number.'</p>', $html);
        $this->assertStringContainsString('<h2>1. ПРЕДМЕТ</h2>', $html);
        $this->assertStringContainsString('<p>1.1. Поставщик передает товары.</p>', $html);
        $this->assertStringContainsString('<h2>2. ОПЛАТА</h2>', $html);
        $this->assertStringContainsString('<h2>3. ПОСТАВКА</h2>', $html);
        $this->assertStringContainsString('<h2>ПОДПИСИ СТОРОН</h2>', $html);
        $this->assertStringContainsString('Продавец: Bakhtiyor Karimov', $html);
        $this->assertStringNotContainsString('{{', $html);
    }

    public function test_generation_is_refused_when_a_block_has_no_variant_in_the_document_language(): void
    {
        AgreementBlock::query()->where('code', 'delivery')->update(['is_active' => false]);

        $this->expectExceptionObject(new AgreementActionException('block_unavailable', ['code' => 'delivery']));
        $this->generate();
    }

    public function test_later_library_edits_do_not_change_an_existing_agreement(): void
    {
        $agreement = $this->generate();
        $before = $this->text($agreement);

        app(ManageAgreementBlocks::class)->saveVariant(AgreementBlock::query()->where('code', 'payment')->sole(), $this->variant('payment', 'Предоплата'), [
            'locale' => 'ru', 'name' => 'Предоплата', 'title' => 'РАСЧЕТЫ', 'body' => 'Совсем другой текст.',
        ], $this->libraryManager());
        AgreementBlock::query()->where('code', 'delivery')->update(['is_active' => false]);

        $this->assertSame($before, $this->text($agreement));
        $this->assertStringContainsString('РАСЧЕТЫ', $this->text($this->generate(['template_id' => $this->blockTemplate(AgreementKind::Framework, ['payment'], code: 'second')->id])), 'A new agreement takes the new text.');
    }

    public function test_another_variant_replaces_the_block_and_points_are_renumbered(): void
    {
        $agreement = $this->generate();
        $this->blocks()->edit($agreement, $this->accountant, 'payment', 'ОПЛАТА', 'Правка вручную.');

        Livewire::actingAs($this->accountant)->test(BlocksEditor::class, ['agreementId' => $agreement->id])
            ->assertSee('data-edited', false)
            ->set('variantChoice.payment', (string) $this->variant('payment', 'Отсрочка')->id)
            ->assertSet('error', '')
            ->assertDispatched('agreement-updated')
            ->assertDontSee('data-edited', false);

        $payment = $agreement->fresh()->blocks[2];
        $this->assertSame(['Отсрочка', false, []], [$payment['variant_name'], $payment['edited'], $payment['i18n']]);
        $html = $this->text($agreement);
        $this->assertStringContainsString('<p>2.1. Оплата в течение 10 дней после отгрузки.</p>', $html);
        $this->assertStringContainsString('<p>2.2. Аванс не требуется.</p>', $html);
        $this->assertStringNotContainsString('Правка вручную', $html);
        $this->assertFalse($agreement->fresh()->is_non_standard, 'A library variant is a standard text.');
    }

    public function test_a_variant_of_another_block_or_an_inactive_one_is_refused(): void
    {
        $agreement = $this->generate();
        app(ManageAgreementBlocks::class)->setVariantActive($this->variant('payment', 'Отсрочка'), false, $this->libraryManager());

        foreach ([$this->variant('delivery', 'Самовывоз')->id, $this->variant('payment', 'Отсрочка')->id] as $variantId) {
            try {
                $this->blocks()->changeVariant($agreement, $this->accountant, 'payment', $variantId);
                $this->fail('The variant must be refused.');
            } catch (AgreementActionException $exception) {
                $this->assertSame('block_variant_unavailable', $exception->key);
            }
        }

        $this->assertSame('Предоплата', $agreement->fresh()->blocks[2]['variant_name']);
    }

    public function test_a_hand_edit_is_kept_for_this_agreement_needs_review_and_can_be_reset(): void
    {
        $agreement = $this->generate();

        Livewire::actingAs($this->accountant)->test(BlocksEditor::class, ['agreementId' => $agreement->id])
            ->call('startEdit', 'payment')
            ->assertSet('draft.body', 'Предоплата 100%: {{ order.total }} ({{ order.total_in_words }}).')
            ->set('draft.body', 'Пароль {{ customer.password }}')
            ->call('saveEdit')
            ->assertSee(__('agreements.validation.template_unknown_placeholders', ['keys' => 'customer.password']))
            ->assertSet('editing', 'payment')
            ->set('draft.title', 'РАСЧЕТЫ')
            ->set('draft.body', "Оплата по факту.\n\nБез пени.\n\nСверка ежемесячно.")
            ->call('saveEdit')
            ->assertSet('editing', '')
            ->assertSet('error', '')
            ->assertSee('data-edited', false)
            ->assertSee(__('agreements.constructor.from_variant', ['name' => 'Предоплата']));

        $agreement->refresh();
        $this->assertSame(['РАСЧЕТЫ', true, 'Предоплата', []], [$agreement->blocks[2]['title'], $agreement->blocks[2]['edited'], $agreement->blocks[2]['variant_name'], $agreement->blocks[2]['i18n']]);
        $this->assertSame([true, ['blocks_changed']], [$agreement->is_non_standard, $agreement->non_standard_reasons]);
        $this->assertStringContainsString('<p>2.3. Сверка ежемесячно.</p>', $this->text($agreement));
        $log = ActivityLog::query()->where('event', 'blocks_changed')->where('causer_id', $this->accountant->id)->sole();
        $this->assertSame(['edited', 'payment', $agreement->id], [$log->properties['action'], $log->properties['code'], $log->subject_id]);

        try {
            app(SendAgreement::class)->handle($agreement, $this->accountant, [AgreementChannel::Print]);
            $this->fail('A hand-edited agreement must be reviewed.');
        } catch (AgreementActionException $exception) {
            $this->assertSame('review_required', $exception->key);
        }

        Livewire::actingAs($this->accountant)->test(BlocksEditor::class, ['agreementId' => $agreement->id])->call('resetBlock', 'payment')->assertSet('error', '');

        $agreement->refresh();
        $this->assertSame(['ОПЛАТА', false, false], [$agreement->blocks[2]['title'], $agreement->blocks[2]['edited'], $agreement->is_non_standard]);
        $this->assertStringContainsString('2.1. Предоплата 100%', $this->text($agreement));
    }

    public function test_removing_adding_and_moving_blocks_keeps_the_numbers_right(): void
    {
        $agreement = $this->generate();

        $editor = Livewire::actingAs($this->accountant)->test(BlocksEditor::class, ['agreementId' => $agreement->id])
            ->call('removeBlock', 'payment')
            ->assertSet('error', '');

        $html = $this->text($agreement);
        $this->assertStringContainsString('<h2>2. ПОСТАВКА</h2>', $html);
        $this->assertStringContainsString('<p>2.1. Самовывоз со склада.</p>', $html);
        $this->assertStringNotContainsString('ОПЛАТА', $html);
        $this->assertSame(['blocks_changed'], $agreement->fresh()->non_standard_reasons, 'A removed block differs from the template.');

        $editor->set('blockToAdd', 'warranty')->call('addBlock')->assertSet('error', '')->assertSet('blockToAdd', '')
            ->set('blockToAdd', 'warranty')->call('addBlock')->assertSet('error', __('agreements.errors.block_already_added'))
            ->call('moveUp', 'warranty')
            ->call('moveUp', 'warranty')
            ->call('moveDown', 'preamble')
            ->call('moveUp', 'subject');

        $this->assertSame(['subject', 'preamble', 'warranty', 'delivery', 'signatures'], array_column($agreement->fresh()->blocks, 'code'));
        $html = $this->text($agreement);
        $this->assertStringContainsString('<h2>1. ПРЕДМЕТ</h2>', $html);
        $this->assertStringContainsString('<h2>2. ГАРАНТИЯ</h2>', $html);
        $this->assertStringContainsString('<p>2.1. Гарантия 12 месяцев.</p>', $html);
        $this->assertStringContainsString('<h2>3. ПОСТАВКА</h2>', $html);

        $editor->set('blockToAdd', 'payment')->call('addBlock')->call('removeBlock', 'warranty');
        $this->assertNull($agreement->fresh()->non_standard_reasons, 'The template blocks in another order are still standard.');
    }

    public function test_the_goods_table_point_takes_no_number(): void
    {
        $agreement = $this->generate();
        $html = $this->text($agreement);

        $this->assertMatchesRegularExpression('#<p>1\.2\. Перечень товаров:</p>\s*<p>1\.3\. Товар новый\.</p>#u', $html, 'Without rows the table point prints nothing and takes no number.');
        $this->assertStringNotContainsString('1.4.', $html);
    }

    public function test_blocks_are_locked_once_the_agreement_is_not_a_draft_and_open_again_after_a_reissue(): void
    {
        $agreement = $this->generate();
        app(SendAgreement::class)->handle($agreement, $this->accountant, [AgreementChannel::Print]);
        $sent = $this->text($agreement);

        foreach ([
            fn () => $this->blocks()->remove($agreement, $this->accountant, 'payment'),
            fn () => $this->blocks()->edit($agreement, $this->accountant, 'payment', 'X', 'Y'),
            fn () => $this->blocks()->changeVariant($agreement, $this->accountant, 'payment', $this->variant('payment', 'Отсрочка')->id),
            fn () => $this->blocks()->add($agreement, $this->accountant, 'warranty'),
            fn () => $this->blocks()->move($agreement, $this->accountant, 'payment', 1),
            fn () => $this->blocks()->reset($agreement, $this->accountant, 'payment'),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('A sent agreement cannot be changed.');
            } catch (AgreementActionException $exception) {
                $this->assertSame('not_editable', $exception->key);
            }
        }

        Livewire::actingAs($this->accountant)->test(BlocksEditor::class, ['agreementId' => $agreement->id])->call('removeBlock', 'payment')->assertForbidden();
        Livewire::actingAs($this->accountant)->test(Show::class, ['agreement' => $agreement->fresh()])->assertDontSee('data-blocks-editor', false);

        app(ReissueAgreement::class)->handle($agreement->fresh(), $this->accountant, 'Change payment terms');
        $this->blocks()->changeVariant($agreement, $this->accountant, 'payment', $this->variant('payment', 'Отсрочка')->id);
        $agreement->refresh();

        $this->assertSame([AgreementStatus::Draft, 2], [$agreement->status, $agreement->version]);
        $this->assertStringContainsString('Аванс не требуется', $this->text($agreement));
        $this->assertSame($sent, app(AgreementRenderer::class)->html($agreement, Locale::Ru, 1)['html'], 'The sent version keeps its stored text.');
    }

    public function test_users_without_the_prepare_ability_cannot_change_blocks(): void
    {
        $agreement = $this->generate();
        $owner = User::query()->findOrFail($this->customer->owner_id);

        $this->assertTrue($owner->can('view', $agreement));

        Livewire::actingAs($owner)->test(Show::class, ['agreement' => $agreement])->assertDontSee('data-blocks-editor', false)->assertDontSee('data-goods-table', false);

        $editor = fn () => Livewire::actingAs($owner)->test(BlocksEditor::class, ['agreementId' => $agreement->id]);
        $editor()->call('removeBlock', 'payment')->assertForbidden();
        $editor()->call('startEdit', 'payment')->assertForbidden();
        $editor()->set('blockToAdd', 'warranty')->call('addBlock')->assertForbidden();
        $editor()->set('variantChoice.payment', (string) $this->variant('payment', 'Отсрочка')->id)->assertForbidden();

        $this->assertSame($this->templateBlockCodes, array_column($agreement->fresh()->blocks, 'code'));
        $this->assertSame('Предоплата', $agreement->fresh()->blocks[2]['variant_name']);
    }

    public function test_the_agreement_page_and_the_print_page_show_the_composed_text(): void
    {
        $agreement = $this->generate();

        Livewire::actingAs($this->accountant)->test(Show::class, ['agreement' => $agreement])
            ->assertSee('data-blocks-editor', false)
            ->assertSee('data-goods-table', false)
            ->assertSee('1. ПРЕДМЕТ')
            ->assertSee('2.1. Предоплата 100%');

        $this->actingAs($this->accountant)->get(route('agreements.print', $agreement))
            ->assertOk()
            ->assertSee('1. ПРЕДМЕТ')
            ->assertSee('1.1. Поставщик передает товары.')
            ->assertSee('3. ПОСТАВКА')
            ->assertSee('ПОДПИСИ СТОРОН')
            ->assertSee(__('documents.agreement.draft_mark', [], 'ru'))
            ->assertDontSee('data-standard-requisites', false)
            ->assertDontSee('{{', false);

        $this->blocks()->remove($agreement, $this->accountant, 'signatures');

        $this->actingAs($this->accountant)->get(route('agreements.print', $agreement))
            ->assertOk()
            ->assertSee('data-standard-requisites', false);
    }

    public function test_the_second_language_prints_translated_blocks_and_falls_back_to_the_primary_text(): void
    {
        $agreement = $this->generate();
        app(UpdateAgreementDraft::class)->handle($agreement, ['secondary_locale' => 'uz']);

        $uzbek = $this->text($agreement, Locale::Uz);
        $this->assertStringContainsString('<h2>2. TO‘LOV</h2>', $uzbek);
        $this->assertStringContainsString('<p>2.1. 100% oldindan to‘lov.</p>', $uzbek);
        $this->assertStringContainsString('<h2>3. ПОСТАВКА</h2>', $uzbek, 'No Uzbek variant: the primary text.');

        $this->actingAs($this->accountant)->get(route('agreements.print', $agreement))
            ->assertOk()
            ->assertSee('2. ОПЛАТА')
            ->assertSee('2. TO‘LOV');

        $this->blocks()->edit($agreement, $this->accountant, 'payment', 'ОПЛАТА', 'Особые условия.');
        $this->assertStringContainsString('<p>2.1. Особые условия.</p>', $this->text($agreement, Locale::Uz));
    }

    public function test_review_and_sending_store_the_composed_text(): void
    {
        $agreement = $this->generate();
        $this->blocks()->edit($agreement, $this->accountant, 'delivery', 'ПОСТАВКА', 'Доставка до двери.');

        app(ReviewAgreement::class)->submit($agreement, $this->accountant);
        app(ReviewAgreement::class)->approve($agreement, User::factory()->financist()->create());
        app(SendAgreement::class)->handle($agreement->fresh(), $this->accountant, [AgreementChannel::Print]);

        $stored = $agreement->fresh()->renderedHtml('ru');
        $this->assertNotNull($stored);
        $this->assertStringContainsString('<p>3.1. Доставка до двери.</p>', $stored->html);
        $this->assertSame(hash('sha256', $stored->html), $stored->sha256);
    }

    public function test_the_template_can_be_chosen_when_a_customer_agreement_is_prepared(): void
    {
        $this->customer->forceFill(['preferred_locale' => 'ru'])->save();

        Livewire::actingAs($this->accountant)->test(Finance::class, ['customerId' => $this->customer->id])
            ->assertSee('data-agreement-template', false)
            ->set('agreementTemplateId', (string) $this->template->id)
            ->call('generateFramework')
            ->assertRedirect();

        $agreement = Agreement::query()->where('customer_id', $this->customer->id)->sole();
        $this->assertSame($this->template->id, $agreement->template_id);
        $this->assertTrue($agreement->isBlockBased());
    }

    public function test_single_body_templates_still_work_and_have_no_blocks(): void
    {
        $agreement = app(GenerateAgreement::class)->handle(AgreementKind::Framework, $this->customer, null, $this->accountant, ['locale' => 'ru']);

        $this->assertNull($agreement->blocks);
        $this->assertStringContainsString('Рамочный договор поставки', $this->text($agreement));

        Livewire::actingAs($this->accountant)->test(Show::class, ['agreement' => $agreement])
            ->assertDontSee('data-blocks-editor', false)
            ->assertSee('data-goods-table', false);

        $this->actingAs($this->accountant)->get(route('agreements.print', $agreement))->assertOk()->assertSee('data-standard-requisites', false);

        $this->expectExceptionObject(new AgreementActionException('not_block_based'));
        $this->blocks()->remove($agreement, $this->accountant, 'payment');
    }
}
