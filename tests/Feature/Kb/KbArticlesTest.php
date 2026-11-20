<?php

namespace Tests\Feature\Kb;

use App\Enums\DepartmentRole;
use App\Enums\KbArticleKind;
use App\Enums\KbArticleStatus;
use App\Livewire\Assistant\KbArticleForm;
use App\Livewire\Assistant\KbArticles;
use App\Models\KbArticle;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Telegram assistant > Knowledge base: who may open it, writing, publishing, archiving and
 * removing articles, and the list filters.
 */
class KbArticlesTest extends TestCase
{
    use RefreshDatabase;

    public function test_sales_reps_and_accountants_cannot_open_the_knowledge_base(): void
    {
        $article = KbArticle::factory()->create();

        foreach ([User::factory()->sales()->create(), User::factory()->accountant()->create()] as $user) {
            $this->actingAs($user);

            $this->get(route('assistant.articles'))->assertForbidden();
            $this->get(route('assistant.articles.create'))->assertForbidden();
            $this->get(route('assistant.articles.edit', $article))->assertForbidden();
            Livewire::test(KbArticles::class)->assertForbidden();
            Livewire::test(KbArticleForm::class)->assertForbidden();
        }
    }

    public function test_admins_managers_and_sales_heads_open_the_knowledge_base(): void
    {
        $article = KbArticle::factory()->create(['title' => 'Fiscal module warranty']);
        $users = [
            User::factory()->admin()->create(),
            User::factory()->manager()->create(),
            User::factory()->sales()->inDepartment('sales', DepartmentRole::Head)->create(),
        ];

        foreach ($users as $user) {
            $this->actingAs($user)->get(route('assistant.articles'))->assertOk()->assertSee('Fiscal module warranty');
            $this->get(route('assistant.articles.edit', $article))->assertOk();
        }
    }

    public function test_an_article_is_saved_as_a_draft_with_its_author(): void
    {
        $manager = User::factory()->manager()->create();

        Livewire::actingAs($manager)->test(KbArticleForm::class)
            ->set('kind', KbArticleKind::Troubleshooting->value)
            ->set('locale', 'ru')
            ->set('audience', KbArticle::AUDIENCE_INTERNAL)
            ->set('title', 'Принтер не печатает')
            ->set('body', 'Проверьте бумагу и кабель.')
            ->set('keywords', 'принтер, чек')
            ->set('valid_until', '2030-01-31')
            ->call('saveDraft')
            ->assertHasNoErrors()
            ->assertRedirect(route('assistant.articles'));

        $article = KbArticle::query()->sole();

        $this->assertSame(KbArticleKind::Troubleshooting, $article->kind);
        $this->assertSame(KbArticleStatus::Draft, $article->status);
        $this->assertSame(['ru', KbArticle::AUDIENCE_INTERNAL, 'Принтер не печатает', 'принтер, чек'], [$article->locale, $article->audience, $article->title, $article->keywords]);
        $this->assertSame('2030-01-31', $article->valid_until->toDateString());
        $this->assertSame([$manager->id, $manager->id, null, null], [$article->created_by, $article->updated_by, $article->published_by, $article->published_at]);
    }

    public function test_title_and_body_are_required_and_unknown_choices_are_refused(): void
    {
        Livewire::actingAs(User::factory()->manager()->create())->test(KbArticleForm::class)
            ->set('kind', 'gossip')
            ->set('locale', 'de')
            ->set('audience', 'everyone')
            ->call('publish')
            ->assertHasErrors(['kind', 'locale', 'audience', 'title', 'body']);

        $this->assertSame(0, KbArticle::query()->count());
    }

    public function test_publishing_from_the_form_records_who_published_and_when(): void
    {
        $author = User::factory()->manager()->create();
        $publisher = User::factory()->admin()->create();
        $article = KbArticle::factory()->create(['created_by' => $author->id]);

        Livewire::actingAs($publisher)->test(KbArticleForm::class, ['article' => $article])
            ->assertSet('title', $article->title)
            ->set('body', 'Updated answer')
            ->call('publish')
            ->assertHasNoErrors();

        $article->refresh();

        $this->assertSame(KbArticleStatus::Published, $article->status);
        $this->assertSame('Updated answer', $article->body);
        $this->assertSame([$author->id, $publisher->id, $publisher->id], [$article->created_by, $article->updated_by, $article->published_by]);
        $this->assertNotNull($article->published_at);
        $this->assertSame([$article->id], KbArticle::query()->answerable()->pluck('id')->all());
    }

    public function test_the_list_publishes_archives_and_removes_articles(): void
    {
        $manager = User::factory()->manager()->create();
        $article = KbArticle::factory()->create();
        $list = Livewire::actingAs($manager)->test(KbArticles::class);

        $list->call('publish', $article->id);
        $article->refresh();
        $this->assertSame(KbArticleStatus::Published, $article->status);
        $this->assertSame($manager->id, $article->published_by);
        $this->assertNotNull($article->published_at);

        $list->call('archive', $article->id);
        $this->assertSame(KbArticleStatus::Archived, $article->refresh()->status);
        $this->assertSame(0, KbArticle::query()->answerable()->count());

        $list->call('delete', $article->id)->assertDontSee($article->title);
        $this->assertSoftDeleted($article);
    }

    public function test_the_list_filters_by_status_kind_language_and_title(): void
    {
        KbArticle::factory()->published()->create(['title' => 'Alpha scanner', 'kind' => KbArticleKind::Product, 'locale' => 'ru']);
        KbArticle::factory()->create(['title' => 'Beta returns', 'kind' => KbArticleKind::Policy, 'locale' => 'uz']);

        Livewire::actingAs(User::factory()->manager()->create())->test(KbArticles::class)
            ->assertSee('Alpha scanner')->assertSee('Beta returns')
            ->set('status', 'published')->assertSee('Alpha scanner')->assertDontSee('Beta returns')
            ->set('status', '')->set('kind', 'policy')->assertSee('Beta returns')->assertDontSee('Alpha scanner')
            ->set('kind', '')->set('locale', 'ru')->assertSee('Alpha scanner')->assertDontSee('Beta returns')
            ->set('locale', '')->set('search', 'returns')->assertSee('Beta returns')->assertDontSee('Alpha scanner');
    }

    public function test_a_sales_rep_cannot_change_articles_through_the_list_actions(): void
    {
        $article = KbArticle::factory()->create();
        $manager = User::factory()->manager()->create();
        $rep = User::factory()->sales()->create();

        foreach (['publish', 'archive', 'delete'] as $action) {
            $list = Livewire::actingAs($manager)->test(KbArticles::class);

            $this->actingAs($rep);
            $list->call($action, $article->id)->assertForbidden();
        }

        $this->assertSame(KbArticleStatus::Draft, $article->refresh()->status);
        $this->assertNotSoftDeleted($article);
    }

    public function test_an_article_with_a_gap_left_to_fill_cannot_be_published(): void
    {
        $manager = User::factory()->manager()->create();
        $draft = KbArticle::factory()->create(['body' => 'We work [ПРОВЕРИТЬ: часы работы] on weekdays.']);

        Livewire::actingAs($manager)->test(KbArticles::class)->call('publish', $draft->id);
        $this->assertSame(KbArticleStatus::Draft, $draft->fresh()->status);

        Livewire::actingAs($manager)->test(KbArticleForm::class, ['article' => $draft])
            ->set('body', 'Delivery costs [check : price] in the city.')
            ->call('publish')
            ->assertHasErrors('body');
        $this->assertSame(KbArticleStatus::Draft, $draft->fresh()->status);

        Livewire::actingAs($manager)->test(KbArticleForm::class, ['article' => $draft])
            ->set('body', 'We work from 9:00 to 18:00 on weekdays.')
            ->call('publish')
            ->assertHasNoErrors();
        $this->assertSame(KbArticleStatus::Published, $draft->fresh()->status);
        $this->assertTrue(KbArticle::hasOpenPlaceholder(null, 'Ish vaqti: [TEKSHIRING: ish vaqti]'));
        $this->assertFalse(KbArticle::hasOpenPlaceholder('Check your order [link]'));
    }
}
