<?php

namespace Tests\Feature\Agreements;

use App\Actions\Agreements\ManageAgreementBlocks;
use App\Actions\Agreements\ManageAgreementTemplates;
use App\Enums\AgreementBlockKind;
use App\Enums\AgreementKind;
use App\Enums\TemplateStatus;
use App\Livewire\Settings\AgreementBlockEditor;
use App\Livewire\Settings\AgreementBlocks;
use App\Livewire\Settings\AgreementTemplateEditor;
use App\Models\AgreementBlock;
use App\Models\AgreementBlockVariant;
use App\Models\AgreementTemplateVersion;
use App\Models\User;
use App\Services\Agreements\Exceptions\AgreementActionException;
use Database\Seeders\AgreementBlockSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use LogicException;
use Tests\Concerns\BuildsAgreementBlocks;
use Tests\TestCase;

/**
 * Agreement constructor, settings side: the block library (Settings > Agreement blocks), the
 * default-variant rule, block-based template versions and the seeded default content.
 */
class AgreementBlockLibraryTest extends TestCase
{
    use BuildsAgreementBlocks, RefreshDatabase;

    private User $finance;

    protected function setUp(): void
    {
        parent::setUp();
        $this->finance = User::factory()->financist()->create();
    }

    public function test_finance_creates_a_block_and_its_variants_on_the_settings_screens(): void
    {
        Livewire::actingAs($this->finance)->test(AgreementBlocks::class)
            ->set('creating', true)
            ->set('code', 'Payment Terms')
            ->call('create')
            ->assertHasErrors('code')
            ->set('code', 'payment')
            ->set('kind', 'numbered')
            ->call('create')
            ->assertHasNoErrors()
            ->assertRedirect();

        $block = AgreementBlock::query()->where('code', 'payment')->sole();
        $this->assertSame(AgreementBlockKind::Numbered, $block->kind);

        Livewire::actingAs($this->finance)->test(AgreementBlockEditor::class, ['block' => $block])
            ->call('switchLocale', 'ru')
            ->call('newVariant')
            ->set('variant.name', 'Предоплата')
            ->set('variant.body', 'Предоплата 100%: {{ order.total }}.')
            ->call('saveVariant')
            ->assertHasErrors('variant.title')
            ->set('variant.title', 'ОПЛАТА')
            ->set('variant.body', 'Пароль: {{ customer.password }}')
            ->assertSee(__('agreements.validation.template_unknown_placeholders', ['keys' => 'customer.password']))
            ->call('saveVariant')
            ->assertSee(__('agreements.validation.template_unknown_placeholders', ['keys' => 'customer.password']))
            ->set('variant.body', 'Предоплата 100%: {{ order.total }}.')
            ->call('saveVariant')
            ->assertHasNoErrors()
            ->assertSet('editing', 0)
            ->assertSee('Предоплата');

        $variant = $block->variants()->sole();
        $this->assertSame(['ru', 'ОПЛАТА', true, true], [$variant->locale, $variant->title, $variant->is_default, $variant->is_active]);

        $this->actingAs($this->finance)->get(route('settings.agreement-blocks'))->assertOk()->assertSee('ОПЛАТА')->assertSee('payment');
        $this->actingAs($this->finance)->get(route('dashboard'))->assertSee(__('nav.settings_agreement_blocks'));
    }

    public function test_only_users_who_manage_templates_reach_the_block_library(): void
    {
        $block = AgreementBlock::factory()->create();

        foreach ([User::factory()->accountant()->create(), User::factory()->operator()->create()] as $user) {
            $this->actingAs($user)->get(route('settings.agreement-blocks'))->assertForbidden();
            $this->actingAs($user)->get(route('settings.agreement-blocks.edit', $block))->assertForbidden();
            Livewire::actingAs($user)->test(AgreementBlocks::class)->assertForbidden();
            Livewire::actingAs($user)->test(AgreementBlockEditor::class, ['block' => $block])->assertForbidden();
        }

        $this->actingAs(User::factory()->manager()->create())->get(route('settings.agreement-blocks.edit', $block))->assertOk();
    }

    public function test_each_language_of_a_block_has_exactly_one_default_among_active_variants(): void
    {
        $manage = app(ManageAgreementBlocks::class);
        $block = $manage->createBlock('payment', AgreementBlockKind::Numbered, $this->finance);
        $data = fn (string $name, array $extra = []): array => ['locale' => 'ru', 'name' => $name, 'title' => 'ОПЛАТА', 'body' => 'Текст.', ...$extra];

        $first = $manage->saveVariant($block, null, $data('Первый'), $this->finance);
        $second = $manage->saveVariant($block, null, $data('Второй'), $this->finance);
        $uzbek = $manage->saveVariant($block, null, $data('Birinchi', ['locale' => 'uz']), $this->finance);

        $this->assertSame([true, false, true], [$first->is_default, $second->is_default, $uzbek->is_default], 'The first variant of a language is its default.');
        $this->assertSame([1, 2], [$first->position, $second->position]);

        $manage->makeDefault($second, $this->finance);
        $this->assertSame([false, true, true], [$first->fresh()->is_default, $second->fresh()->is_default, $uzbek->fresh()->is_default]);

        $manage->saveVariant($block, $second->fresh(), $data('Второй', ['is_default' => false]), $this->finance);
        $this->assertTrue($second->fresh()->is_default, 'The default cannot simply be switched off.');

        $manage->setVariantActive($second->fresh(), false, $this->finance);
        $this->assertSame([true, false], [$first->fresh()->is_default, $second->fresh()->is_default], 'An inactive variant hands the default over.');
        $this->assertSame($first->id, $block->defaultVariant('ru')?->id);

        $this->expectExceptionObject(new AgreementActionException('block_default_inactive'));
        $manage->makeDefault($second->fresh(), $this->finance);
    }

    public function test_a_variant_with_unsafe_text_or_without_a_heading_is_refused(): void
    {
        $manage = app(ManageAgreementBlocks::class);
        $block = $manage->createBlock('payment', AgreementBlockKind::Numbered, $this->finance);

        foreach ([['title' => 'ОПЛАТА', 'body' => '<script>alert(1)</script>'], ['title' => 'ОПЛАТА', 'body' => '   ']] as $text) {
            try {
                $manage->saveVariant($block, null, ['locale' => 'ru', 'name' => 'Вариант', ...$text], $this->finance);
                $this->fail('The variant must be refused.');
            } catch (AgreementActionException $exception) {
                $this->assertSame('block_invalid', $exception->key);
            }
        }

        $this->assertSame(0, AgreementBlockVariant::query()->count());

        $this->expectExceptionObject(new AgreementActionException('block_title_required'));
        $manage->saveVariant($block, null, ['locale' => 'ru', 'name' => 'Вариант', 'title' => '', 'body' => 'Текст.'], $this->finance);
    }

    public function test_a_template_version_in_block_mode_is_linted_and_published(): void
    {
        $this->seedBlockLibrary();
        $template = app(ManageAgreementTemplates::class)->create('supply-blocks', 'Supply', AgreementKind::Order, $this->finance);
        AgreementBlock::query()->where('code', 'warranty')->update(['is_active' => false]);

        $editor = Livewire::actingAs($this->finance)->test(AgreementTemplateEditor::class, ['template' => $template])
            ->call('switchLocale', 'uz')
            ->call('setBlockMode', true)
            ->call('publish')
            ->assertHasErrors('blockCodes')
            ->set('blockToAdd', 'payment')->call('addBlock')
            ->set('blockToAdd', 'delivery')->call('addBlock')
            ->set('blockToAdd', 'payment')->call('addBlock')
            ->set('blockToAdd', 'warranty')->call('addBlock')
            ->assertSet('blockCodes', ['payment', 'delivery'])
            ->assertSee(__('agreements.validation.template_blocks_no_variant', ['codes' => 'delivery']))
            ->call('publish')
            ->assertSee(__('agreements.validation.template_blocks_no_variant', ['codes' => 'delivery']));

        $this->assertSame(TemplateStatus::Draft, $template->versions()->sole()->status, 'A block without a variant in the language blocks publishing.');

        $editor->call('switchLocale', 'ru')
            ->call('setBlockMode', true)
            ->set('blockToAdd', 'payment')->call('addBlock')
            ->set('blockToAdd', 'subject')->call('addBlock')
            ->set('blockToAdd', 'preamble')->call('addBlock')
            ->call('moveBlockUp', 2)
            ->call('moveBlockUp', 1)
            ->call('moveBlockDown', 1)
            ->assertSet('blockCodes', ['preamble', 'subject', 'payment'])
            ->call('removeBlock', 2)
            ->assertSet('blockCodes', ['preamble', 'subject'])
            ->call('publish')
            ->assertHasNoErrors()
            ->assertSet('blockMode', true);

        $version = $template->versions()->where('locale', 'ru')->sole();
        $this->assertSame([TemplateStatus::Published, ['preamble', 'subject'], ''], [$version->status, $version->blocks, $version->body]);
        $this->assertSame(hash('sha256', '|blocks:["preamble","subject"]'), $version->checksum, 'The checksum covers the block list.');

        $this->expectException(LogicException::class);
        $version->update(['blocks' => ['preamble']]);
    }

    public function test_an_inactive_block_blocks_publishing(): void
    {
        $this->seedBlockLibrary();
        $manage = app(ManageAgreementTemplates::class);
        $template = $manage->create('supply-blocks', 'Supply', AgreementKind::Order, $this->finance);
        $draft = $manage->saveDraft($template, 'ru', '', [], ['payment', 'warranty', 'ghost']);
        AgreementBlock::query()->where('code', 'warranty')->update(['is_active' => false]);

        try {
            $manage->publish($draft, $this->finance);
            $this->fail('Publishing must be refused.');
        } catch (AgreementActionException $exception) {
            $this->assertSame('template_invalid', $exception->key);
            $this->assertStringContainsString(__('agreements.validation.template_blocks_missing', ['codes' => 'warranty, ghost']), $exception->getMessage());
        }
    }

    public function test_the_seeded_library_builds_the_supply_agreement_template_in_russian_and_uzbek(): void
    {
        app(AgreementBlockSeeder::class)->run(app(ManageAgreementBlocks::class), app(ManageAgreementTemplates::class));
        app(AgreementBlockSeeder::class)->run(app(ManageAgreementBlocks::class), app(ManageAgreementTemplates::class));

        $this->assertSame(count(AgreementBlockSeeder::TEMPLATE_BLOCKS), AgreementBlock::query()->count(), 'Seeding twice adds nothing.');
        $this->assertSame(['100% предоплата', 'Оплата после отгрузки (в течение N банковских дней)'], AgreementBlock::query()->where('code', 'payment')->sole()->variants()->where('locale', 'ru')->pluck('name')->all());
        $this->assertSame(2, AgreementBlock::query()->where('code', 'delivery')->sole()->variants()->where('locale', 'uz')->count());

        foreach (['supply-prepayment' => AgreementKind::Order, 'supply-prepayment-customer' => AgreementKind::Framework] as $code => $kind) {
            $this->assertDatabaseHas('agreement_templates', ['code' => $code, 'kind' => $kind->value, 'name' => $code === 'supply-prepayment' ? 'Договор поставки (предоплата)' : 'Договор поставки (предоплата), без заказа']);
        }

        $this->assertSame(4, AgreementTemplateVersion::query()->where('status', TemplateStatus::Published)->whereNotNull('blocks')->count());
    }
}
