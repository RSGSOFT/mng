<?php

namespace Tests\Feature;

use App\Livewire\Help\Guide;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * In-app user guide (roadmap step 10): opens on the reader's role, every section is translated in
 * uz/ru/en, and links appear only for pages the reader may open.
 */
class GuideTest extends TestCase
{
    use RefreshDatabase;

    public function test_guide_opens_on_the_users_role_and_is_in_the_sidebar(): void
    {
        $stock = User::factory()->warehouseOperator()->create();

        $this->actingAs($stock)->get(route('dashboard'))->assertSee(route('guide'), false);

        Livewire::actingAs($stock)->test(Guide::class)
            ->assertSet('section', 'warehouse_operator')
            ->assertSee(__('guide.sections.warehouse_operator.steps.packaging.title'))
            ->assertSee(route('packaging.index'), false)
            ->set('section', 'admin')
            ->assertSee(__('guide.sections.admin.steps.setup.title'))
            ->assertDontSee(route('settings.setup'), false);
    }

    public function test_a_person_without_roles_starts_on_general_and_every_section_is_translated(): void
    {
        $staff = User::factory()->withoutRoles()->create();
        Livewire::actingAs($staff)->test(Guide::class, ['section' => 'nope'])->assertSet('section', 'general');

        foreach (['uz', 'ru', 'en'] as $locale) {
            foreach (Guide::SECTIONS as $section => $steps) {
                foreach (array_keys($steps) as $step) {
                    foreach (['title', 'text'] as $field) {
                        $key = "guide.sections.{$section}.steps.{$step}.{$field}";
                        $this->assertNotSame($key, __($key, [], $locale), "Missing {$locale} {$key}");
                    }
                }
            }
        }
    }

    public function test_cells_price_tags_price_checkers_and_assistant_steps_follow_the_role(): void
    {
        $stock = User::factory()->warehouseOperator()->create();

        Livewire::actingAs($stock)->test(Guide::class)
            ->assertSee(__('guide.sections.warehouse_operator.steps.receipt_serials.title'))
            ->assertSee(__('guide.sections.warehouse_operator.steps.cells.title'))
            ->assertSee(route('cells.index'), false)
            ->assertSee(route('cells.move'), false)
            ->set('section', 'general')
            ->assertSee(__('guide.sections.general.steps.price_tags.title'))
            ->assertSee(route('labels.print'), false)
            ->set('section', 'manager')
            ->assertSee(__('guide.sections.manager.steps.price_checkers.title'))
            ->assertSee(__('guide.sections.manager.steps.kb_articles.title'))
            ->assertDontSee(route('settings.price-checkers'), false)
            ->assertDontSee(route('settings.label-templates'), false)
            ->assertDontSee(route('assistant.articles'), false);

        foreach (['manager', 'admin'] as $role) {
            Livewire::actingAs(User::factory()->{$role}()->create())->test(Guide::class)
                ->assertSet('section', $role)
                ->assertSee(__("guide.sections.{$role}.steps.price_checker_qr.title"))
                ->assertSee(route('settings.label-templates'), false)
                ->assertSee(route('settings.price-checkers'), false)
                ->assertSee(route('settings.price-checker-design'), false)
                ->assertSee(route('assistant.articles'), false)
                ->assertSee(route('assistant.gaps'), false)
                ->assertSee(route('assistant.directory'), false);
        }

        Livewire::actingAs(User::factory()->operator()->create())->test(Guide::class)
            ->assertSee(__('guide.sections.operator.steps.assistant.title'))
            ->assertDontSee(route('assistant.articles'), false);
    }

    public function test_menu_paths_in_the_guide_name_the_current_sidebar_sections(): void
    {
        foreach (['uz', 'ru', 'en'] as $locale) {
            $this->assertStringStartsWith(__('nav.overview', [], $locale).' > '.__('nav.reports', [], $locale), __('guide.sections.manager.steps.reports.text', [], $locale));
            $this->assertStringStartsWith(
                __('nav.catalog_section', [], $locale).' > '.__('nav.price_checkers', [], $locale).' > '.__('nav.price_checker_devices', [], $locale),
                __('guide.sections.admin.steps.price_checkers.text', [], $locale),
            );
            $this->assertStringStartsWith(
                __('nav.catalog_section', [], $locale).' > '.__('nav.price_tags', [], $locale).' > '.__('nav.label_templates', [], $locale),
                __('guide.sections.manager.steps.label_templates.text', [], $locale),
            );
            $this->assertStringStartsWith(__('kb.nav.section', [], $locale).' > '.__('kb.nav.gaps', [], $locale), __('guide.sections.admin.steps.kb_gaps.text', [], $locale));
            $this->assertStringStartsWith(__('nav.warehouse_section', [], $locale).' > '.__('nav.cell_moves', [], $locale), __('guide.sections.warehouse_operator.steps.cell_moves.text', [], $locale));
            $this->assertStringContainsString(
                __('nav.administration', [], $locale).' > '.__('nav.settings', [], $locale).' > '.__('nav.reference_lists', [], $locale),
                __('guide.sections.manager.steps.reference_lists.text', [], $locale),
            );
        }
    }

    public function test_guide_text_keeps_the_pull_only_1c_wording(): void
    {
        foreach (['uz', 'ru', 'en'] as $locale) {
            $text = mb_strtolower((string) json_encode(trans('guide', [], $locale), JSON_UNESCAPED_UNICODE));
            $this->assertStringNotContainsString('sent to 1c', $text);
            $this->assertStringNotContainsString('push to 1c', $text);
        }
    }
}
