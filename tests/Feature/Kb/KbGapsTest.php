<?php

namespace Tests\Feature\Kb;

use App\Livewire\Assistant\KbArticleForm;
use App\Livewire\Assistant\KbGaps;
use App\Models\KbArticle;
use App\Models\KbGap;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Telegram assistant > Unanswered questions: the open list, writing the article that answers a
 * question, and dismissing a question.
 */
class KbGapsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_sales_rep_cannot_open_or_dismiss_unanswered_questions(): void
    {
        $gap = KbGap::query()->create(['question' => 'Do you deliver to Nukus?', 'locale' => 'en']);
        $page = Livewire::actingAs(User::factory()->manager()->create())->test(KbGaps::class);

        $this->actingAs(User::factory()->operator()->create());

        $this->get(route('assistant.gaps'))->assertForbidden();
        Livewire::test(KbGaps::class)->assertForbidden();
        $page->call('dismiss', $gap->id)->assertForbidden();
        $this->assertSame(KbGap::STATUS_OPEN, $gap->refresh()->status);
    }

    public function test_open_questions_are_listed_most_frequent_first(): void
    {
        KbGap::query()->create(['question' => 'Rare question', 'locale' => 'en', 'occurrences' => 1]);
        KbGap::query()->create(['question' => 'Frequent question', 'locale' => 'ru', 'occurrences' => 9]);
        KbGap::query()->create(['question' => 'Closed question', 'status' => KbGap::STATUS_DISMISSED, 'occurrences' => 50]);
        KbGap::query()->create(['question' => 'Answered question', 'status' => KbGap::STATUS_ANSWERED, 'occurrences' => 60]);

        $this->actingAs(User::factory()->manager()->create())->get(route('assistant.gaps'))
            ->assertOk()
            ->assertSeeInOrder(['Frequent question', 'Rare question'])
            ->assertDontSee('Closed question')
            ->assertDontSee('Answered question');
    }

    public function test_writing_an_article_from_a_question_resolves_it(): void
    {
        $manager = User::factory()->manager()->create();
        $gap = KbGap::query()->create(['question' => 'Какая гарантия на сканер?', 'locale' => 'ru', 'occurrences' => 4]);
        $other = KbGap::query()->create(['question' => 'Another question', 'locale' => 'en']);

        Livewire::actingAs($manager)->withQueryParams(['gap' => $gap->id])->test(KbArticleForm::class)
            ->assertSet('title', 'Какая гарантия на сканер?')
            ->assertSet('locale', 'ru')
            ->assertSee('Какая гарантия на сканер?')
            ->set('body', 'Гарантия 12 месяцев.')
            ->call('publish')
            ->assertHasNoErrors()
            ->assertRedirect(route('assistant.gaps'));

        $article = KbArticle::query()->sole();
        $gap->refresh();

        $this->assertSame([KbGap::STATUS_ANSWERED, $article->id, $manager->id], [$gap->status, $gap->kb_article_id, $gap->resolved_by]);
        $this->assertNotNull($gap->resolved_at);
        $this->assertSame(KbGap::STATUS_OPEN, $other->refresh()->status);
    }

    public function test_a_failed_save_leaves_the_question_open(): void
    {
        $gap = KbGap::query()->create(['question' => 'Do you repair printers?', 'locale' => 'en']);

        Livewire::actingAs(User::factory()->manager()->create())->withQueryParams(['gap' => $gap->id])->test(KbArticleForm::class)
            ->call('saveDraft')
            ->assertHasErrors(['body']);

        $this->assertSame(KbGap::STATUS_OPEN, $gap->refresh()->status);
        $this->assertSame(0, KbArticle::query()->count());
    }

    public function test_a_closed_question_is_not_linked_to_a_new_article(): void
    {
        $gap = KbGap::query()->create(['question' => 'Old question', 'locale' => 'en', 'status' => KbGap::STATUS_DISMISSED]);

        Livewire::actingAs(User::factory()->manager()->create())->withQueryParams(['gap' => $gap->id])->test(KbArticleForm::class)
            ->assertSet('title', '')
            ->assertSet('gapId', null);
    }

    public function test_dismissing_a_question_closes_it_without_an_article(): void
    {
        $manager = User::factory()->manager()->create();
        $gap = KbGap::query()->create(['question' => 'What is the weather?', 'locale' => 'en']);

        Livewire::actingAs($manager)->test(KbGaps::class)
            ->assertSee('What is the weather?')
            ->call('dismiss', $gap->id)
            ->assertDontSee('What is the weather?');

        $gap->refresh();

        $this->assertSame([KbGap::STATUS_DISMISSED, null, $manager->id], [$gap->status, $gap->kb_article_id, $gap->resolved_by]);
        $this->assertNotNull($gap->resolved_at);
    }
}
