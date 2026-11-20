<?php

namespace Tests\Feature;

use App\Enums\AssistantRole;
use App\Enums\TelegramRegistrationState;
use App\Models\AssistantConversation;
use App\Models\AssistantMessage;
use App\Models\CompanyContact;
use App\Models\CompanyLocation;
use App\Models\KbArticle;
use App\Models\SolutionTemplate;
use App\Models\SolutionTemplateLine;
use App\Models\TelegramContact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Data foundation of the Telegram assistant (conversations, knowledge base, public company
 * locations and contacts, POS solution templates) and the shared-hosting scheduler entry points.
 */
class AssistantFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_published_customer_articles_that_have_not_expired_are_answerable(): void
    {
        $answerable = KbArticle::factory()->published()->create();
        KbArticle::factory()->create();
        KbArticle::factory()->published()->internal()->create();
        KbArticle::factory()->published()->create(['valid_until' => now()->subDay()->toDateString()]);

        $this->assertSame([$answerable->id], KbArticle::query()->answerable()->pluck('id')->all());
    }

    public function test_only_public_active_locations_and_contacts_are_answerable(): void
    {
        $location = CompanyLocation::factory()->create(['names' => ['uz' => 'Bosh ofis', 'ru' => 'Главный офис']]);
        CompanyLocation::factory()->hidden()->create();
        CompanyLocation::factory()->create(['is_active' => false]);
        $contact = CompanyContact::factory()->create(['company_location_id' => $location->id]);
        CompanyContact::factory()->hidden()->create();

        $this->assertSame([$location->id], CompanyLocation::query()->answerable()->pluck('id')->all());
        $this->assertSame([$contact->id], CompanyContact::query()->answerable()->pluck('id')->all());
        $this->assertSame('Главный офис', $location->name('ru'));
        $this->assertSame('Bosh ofis', $location->name('en'), 'A missing language falls back to Uzbek.');
    }

    public function test_a_solution_template_lists_its_lines_in_order(): void
    {
        $template = SolutionTemplate::factory()->create();
        $second = SolutionTemplateLine::factory()->optional()->create(['solution_template_id' => $template->id, 'sort_order' => 2]);
        $first = SolutionTemplateLine::factory()->create(['solution_template_id' => $template->id, 'sort_order' => 1]);

        $this->assertSame([$first->id, $second->id], $template->lines->pluck('id')->all());
    }

    public function test_private_chat_needs_a_registered_contact_with_a_verified_phone(): void
    {
        $contact = TelegramContact::query()->create(['telegram_user_id' => 5001, 'first_name' => 'Ali']);
        $this->assertFalse($contact->fresh()->mayChatPrivately());

        $contact->update(['registration_state' => TelegramRegistrationState::AwaitingPhone, 'locale' => 'uz']);
        $this->assertFalse($contact->fresh()->mayChatPrivately());

        $contact->update(['registration_state' => TelegramRegistrationState::Registered, 'phone_verified_at' => now(), 'registered_at' => now()]);
        $this->assertTrue($contact->fresh()->mayChatPrivately());

        $contact->update(['assistant_blocked_at' => now()]);
        $this->assertFalse($contact->fresh()->mayChatPrivately());
    }

    public function test_a_contact_linked_to_a_staff_user_is_an_employee(): void
    {
        $staff = TelegramContact::query()->create(['telegram_user_id' => 5002, 'user_id' => User::factory()->create()->id]);
        $outsider = TelegramContact::query()->create(['telegram_user_id' => 5003]);

        $this->assertTrue($staff->isEmployee());
        $this->assertFalse($outsider->isEmployee());
    }

    public function test_telegram_prune_removes_old_assistant_conversations_with_their_messages(): void
    {
        $chat = DB::table('telegram_chats')->insertGetId(['chat_id' => -1001, 'type' => 'group', 'first_seen_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $old = AssistantConversation::query()->create(['telegram_chat_id' => $chat, 'last_message_at' => now()->subDays(400)]);
        $recent = AssistantConversation::query()->create(['telegram_chat_id' => $chat, 'last_message_at' => now()->subDays(10)]);

        foreach ([$old, $recent] as $conversation) {
            AssistantMessage::query()->create(['assistant_conversation_id' => $conversation->id, 'role' => AssistantRole::Customer, 'body' => 'Kassa uchun nima kerak?']);
        }

        Artisan::call('telegram:prune');

        $this->assertSame([$recent->id], AssistantConversation::query()->pluck('id')->all());
        $this->assertSame([$recent->id], AssistantMessage::query()->pluck('assistant_conversation_id')->all());
    }

    public function test_web_cron_does_not_exist_without_a_token_and_rejects_a_wrong_one(): void
    {
        config(['operations.scheduler.web_token' => null]);
        $this->get('/api/cron/anything')->assertNotFound();

        config(['operations.scheduler.web_token' => 'correct-horse-battery-staple']);
        $this->get('/api/cron/wrong')->assertNotFound();
    }

    public function test_web_cron_runs_the_scheduler_with_the_right_token(): void
    {
        config(['operations.scheduler.web_token' => 'correct-horse-battery-staple']);

        $this->get('/api/cron/correct-horse-battery-staple')->assertOk()->assertJson(['ok' => true, 'ran' => true]);
    }
}
