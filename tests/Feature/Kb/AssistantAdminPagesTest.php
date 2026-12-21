<?php

namespace Tests\Feature\Kb;

use App\Enums\AssistantRole;
use App\Enums\AssistantRunPurpose;
use App\Livewire\Assistant\Settings;
use App\Livewire\Assistant\Usage;
use App\Models\ActivityLog;
use App\Models\AssistantConversation;
use App\Models\AssistantMessage;
use App\Models\AssistantRun;
use App\Models\Item;
use App\Models\Setting;
use App\Models\TelegramChat;
use App\Models\User;
use App\Services\Assistant\AssistantKnowledge;
use App\Services\Assistant\AssistantSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Spec 03 section 25: AI assistant > Settings (admins; stored values win over .env and are read
 * through AssistantSettings), AI assistant > Usage (from assistant_runs only) and the daily purge
 * of staff conversations.
 */
class AssistantAdminPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_admin_saves_the_switches_they_override_config_and_the_change_is_audited(): void
    {
        config(['services.anthropic.key' => 'sk-ant-secret-value-1234', 'services.anthropic.model' => 'claude-test-model']);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('assistant.settings'))->assertOk()
            ->assertSee(__('kb.settings.key_set'))->assertSee('claude-test-model')
            ->assertDontSee('sk-ant-secret-value-1234');

        Livewire::actingAs($admin)->test(Settings::class)
            ->assertSet('staffEnabled', true)->assertSet('dailyRunsLimit', '1500')
            ->set('staffEnabled', false)->set('groupTrigger', 'mention')->set('staffDailyRunsLimit', '7')->set('sharePrices', true)
            ->call('save')->assertHasNoErrors();

        $this->assertSame('0', Setting::get('assistant.staff.enabled'));
        $this->assertSame($admin->id, Setting::query()->where('key', 'assistant.staff.enabled')->value('updated_by'));
        $this->assertFalse(AssistantSettings::staffEnabled(), 'The stored value wins over config (true).');
        $this->assertSame('mention', AssistantSettings::groupTrigger());
        $this->assertSame(7, AssistantSettings::staffDailyRunsLimit());
        $this->assertTrue(AssistantSettings::sharePrices());

        $log = ActivityLog::query()->where('event', 'assistant_settings_changed')->sole();
        $this->assertSame(['from' => '1', 'to' => '0'], $log->properties['changes']['assistant.staff.enabled']);
        $this->assertSame(['from' => '300', 'to' => '7'], $log->properties['changes']['assistant.staff.daily_runs_limit']);
        $this->assertArrayNotHasKey('assistant.daily_runs_limit', $log->properties['changes'], 'Only changed values are logged.');

        Livewire::actingAs($admin)->test(Settings::class)->set('staffRatePerHour', '0')->set('groupTrigger', 'everyone')->call('save')
            ->assertHasErrors(['staffRatePerHour', 'groupTrigger']);
    }

    public function test_the_sidebar_shows_usage_to_knowledge_managers_and_settings_to_admins_only(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get(route('dashboard'))->assertOk()
            ->assertSeeInOrder([__('kb.nav.section'), 'href="'.route('assistant.directory').'"', 'href="'.route('assistant.usage').'"', 'href="'.route('assistant.settings').'"'], false);

        $this->actingAs(User::factory()->manager()->create())->get(route('dashboard'))->assertOk()
            ->assertSee('href="'.route('assistant.usage').'"', false)
            ->assertDontSee('href="'.route('assistant.settings').'"', false);
    }

    public function test_the_page_shows_a_missing_key(): void
    {
        config(['services.anthropic.key' => null]);

        $this->actingAs(User::factory()->admin()->create())->get(route('assistant.settings'))->assertOk()->assertSee(__('kb.settings.key_not_set'));
    }

    public function test_only_admins_open_or_save_the_settings(): void
    {
        $manager = User::factory()->manager()->create();

        $this->actingAs($manager)->get(route('assistant.settings'))->assertForbidden();
        $this->actingAs(User::factory()->operator()->create())->get(route('assistant.settings'))->assertForbidden();
        Livewire::actingAs($manager)->test(Settings::class)->assertForbidden();
        $this->assertSame(0, Setting::query()->where('key', 'like', 'assistant.%')->count());
    }

    public function test_the_share_prices_override_reaches_the_customer_product_search(): void
    {
        Item::factory()->create(['name' => 'Thermal printer XP-80', 'sale_price_minor' => 150000000, 'sale_currency' => 'UZS']);
        config(['assistant.share_prices' => false]);

        $this->assertStringNotContainsString('1500000', app(AssistantKnowledge::class)->searchProducts('printer'));

        Setting::putMany(['assistant.share_prices' => '1']);

        $this->assertStringContainsString('price: 1500000.00 UZS', app(AssistantKnowledge::class)->searchProducts('printer'));
    }

    public function test_usage_shows_runs_per_day_by_audience_from_the_run_log_only(): void
    {
        AssistantRun::factory()->create(['input_tokens' => 1000, 'latency_ms' => 2000]);
        AssistantRun::factory()->failed('api_529')->create(['input_tokens' => 1000, 'latency_ms' => 2000]);
        AssistantRun::factory()->staff()->create(['input_tokens' => 1000, 'output_tokens' => 50, 'cache_read_tokens' => 400, 'latency_ms' => 4000]);
        AssistantRun::factory()->failed('QueryException: select secret_customer_name from partners')->create();
        AssistantRun::factory()->create(['input_tokens' => 500, 'created_at' => now()->subDays(3)]);
        AssistantRun::factory()->create(['created_at' => now()->subDays(40)]);
        AssistantRun::factory()->create(['purpose' => AssistantRunPurpose::OfferAdvice]);

        $manager = User::factory()->manager()->create();
        $component = Livewire::actingAs($manager)->test(Usage::class);
        $days = collect($component->instance()->days())->keyBy('date');

        $this->assertCount(30, $days);
        $today = $days[now()->toDateString()];
        $this->assertSame(3, $today['customer'], 'Offer advice and other purposes are not chat replies.');
        $this->assertSame(1, $today['staff']);
        $this->assertSame(2, $today['failed']);
        $this->assertSame(4000, $today['input']);
        $this->assertSame(400, $today['cache_read']);
        $this->assertSame(2500, $today['avg_ms']);
        $this->assertSame(1, $days[now()->subDays(3)->toDateString()]['customer']);
        $this->assertSame(500, $days[now()->subDays(3)->toDateString()]['input']);

        $this->assertEqualsCanonicalizing([['reason' => 'api_529', 'count' => 1], ['reason' => 'QueryException', 'count' => 1]], $component->instance()->failures());
        $component->assertSee(__('kb.usage.used_of', ['used' => 3, 'limit' => 1500]))
            ->assertSee(__('kb.usage.used_of', ['used' => 1, 'limit' => 300]))
            ->assertDontSee('secret_customer_name');

        $this->actingAs($manager)->get(route('assistant.usage'))->assertOk();
        $this->actingAs(User::factory()->operator()->create())->get(route('assistant.usage'))->assertForbidden();
    }

    public function test_the_purge_removes_old_staff_conversations_and_keeps_recent_and_customer_ones_and_the_runs(): void
    {
        $chat = TelegramChat::query()->create(['chat_id' => 9001, 'type' => 'private', 'first_seen_at' => now()]);
        $old = $this->conversation($chat, AssistantConversation::TOPIC_STAFF, now()->subDays(31));
        $recent = $this->conversation($chat, AssistantConversation::TOPIC_STAFF, now()->subDays(10));
        $customer = $this->conversation($chat, null, now()->subDays(40));
        $run = AssistantRun::factory()->staff()->create(['assistant_conversation_id' => $old->id]);

        $this->artisan('assistant:prune-staff')->assertSuccessful();

        $this->assertNull(AssistantConversation::query()->find($old->id));
        $this->assertSame(0, AssistantMessage::query()->where('assistant_conversation_id', $old->id)->count());
        $this->assertNotNull(AssistantConversation::query()->find($recent->id));
        $this->assertNotNull(AssistantConversation::query()->find($customer->id), 'Customer conversations follow telegram:prune.');
        $this->assertSame(2, AssistantMessage::query()->count());
        $this->assertNull($run->fresh()->assistant_conversation_id, 'The run stays (it holds no text).');

        config(['assistant.staff.retention_days' => 5]);
        $this->artisan('assistant:prune-staff')->assertSuccessful();
        $this->assertNull(AssistantConversation::query()->find($recent->id));
    }

    private function conversation(TelegramChat $chat, ?string $topic, \DateTimeInterface $lastMessageAt): AssistantConversation
    {
        $conversation = AssistantConversation::query()->create(['telegram_chat_id' => $chat->id, 'topic' => $topic, 'last_message_at' => $lastMessageAt]);
        AssistantMessage::query()->create(['assistant_conversation_id' => $conversation->id, 'role' => $topic === null ? AssistantRole::Customer : AssistantRole::Staff, 'body' => 'text', 'created_at' => $lastMessageAt]);

        return $conversation;
    }
}
