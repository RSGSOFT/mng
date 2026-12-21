<?php

namespace Tests\Feature\Telegram;

use App\Enums\AssistantConversationStatus;
use App\Enums\AssistantRole;
use App\Enums\AssistantRunStatus;
use App\Enums\TelegramRegistrationState;
use App\Models\ActivityLog;
use App\Models\AssistantConversation;
use App\Models\AssistantMessage;
use App\Models\AssistantRun;
use App\Models\CompanyLocation;
use App\Models\Contact;
use App\Models\Item;
use App\Models\KbArticle;
use App\Models\KbGap;
use App\Models\Lead;
use App\Models\Setting;
use App\Models\TelegramChat;
use App\Models\TelegramContact;
use App\Models\User;
use App\Notifications\AssistantHandoff;
use App\Services\Assistant\AssistantException;
use App\Services\Assistant\ClaudeClient;
use App\Services\Assistant\ClaudeReply;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use RuntimeException;
use Tests\TestCase;
use Throwable;

/**
 * The Telegram assistant: in a customer group it answers people who are not our employees from
 * the knowledge base, keeps quiet after an employee writes and hands over to a manager; in a
 * private chat it talks only after registration (language, own phone number known in the CRM).
 * Claude is replaced by a scripted fake; no request leaves the application.
 */
class AssistantBotTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'webhook-secret-for-tests-0123456789abcdef';

    private const GROUP = -1005001;

    private int $updateId = 3000;

    private ScriptedClaude $claude;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 9001]])]);
        Setting::putMany([
            'telegram.enabled' => '1',
            'telegram.bot_token' => Crypt::encryptString('123456:'.str_repeat('A', 35)),
            'telegram.bot_username' => 'crm_test_bot',
            'telegram.webhook_secret' => self::SECRET,
        ]);
        $this->claude = new ScriptedClaude;
        $this->app->instance(ClaudeClient::class, $this->claude);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function group(int $fromId, string $text, array $extra = []): void
    {
        $this->deliver(['message_id' => ++$this->updateId, 'chat' => ['id' => self::GROUP, 'type' => 'supergroup', 'title' => 'Acme support'], 'from' => ['id' => $fromId, 'first_name' => 'Aziz', 'language_code' => 'ru'], 'text' => $text, ...$extra]);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function direct(int $fromId, ?string $text, array $extra = []): void
    {
        $message = ['message_id' => ++$this->updateId, 'chat' => ['id' => $fromId, 'type' => 'private'], 'from' => ['id' => $fromId, 'first_name' => 'Dilshod', 'language_code' => 'ru'], ...$extra];

        if ($text !== null) {
            $message['text'] = $text;
        }

        $this->deliver($message);
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function deliver(array $message): void
    {
        $this->postJson(route('telegram.webhook'), ['update_id' => $this->updateId, 'message' => $message], ['X-Telegram-Bot-Api-Secret-Token' => self::SECRET])->assertOk();
    }

    private function enableGroup(): TelegramChat
    {
        return TelegramChat::query()->create(['chat_id' => self::GROUP, 'type' => 'supergroup', 'title' => 'Acme support', 'assistant_enabled' => true, 'first_seen_at' => now()]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function decision(string $action, string $reply = '', array $overrides = []): ClaudeReply
    {
        return new ClaudeReply(text: (string) json_encode([
            'action' => $action, 'reply' => $reply, 'language' => 'ru', 'article_ids' => [], 'unanswered_question' => '', 'handoff_reason' => '', ...$overrides,
        ]), inputTokens: 1200, outputTokens: 80);
    }

    /**
     * @return list<string>
     */
    private function sentTexts(int $chatId): array
    {
        return Http::recorded(fn (HttpRequest $request): bool => str_contains($request->url(), 'sendMessage') && (int) $request['chat_id'] === $chatId)
            ->map(fn (array $pair): string => (string) $pair[0]['text'])->values()->all();
    }

    private function registered(int $telegramUserId): TelegramContact
    {
        return TelegramContact::query()->create([
            'telegram_user_id' => $telegramUserId, 'first_name' => 'Dilshod', 'locale' => 'ru', 'phone' => '+998901112233',
            'registration_state' => TelegramRegistrationState::Registered, 'phone_verified_at' => now(), 'registered_at' => now(),
        ]);
    }

    public function test_in_an_enabled_group_a_customer_question_is_answered_from_the_knowledge_base(): void
    {
        $this->enableGroup();
        $article = KbArticle::factory()->published()->create(['title' => 'Требования к онлайн-кассе', 'body' => 'Нужны фискальный модуль и интернет.']);
        KbArticle::factory()->published()->internal()->create(['title' => 'Внутренняя наценка', 'body' => 'Секретная наценка 30%.']);
        KbArticle::factory()->create(['title' => 'Черновик', 'body' => 'Не опубликовано.']);
        CompanyLocation::factory()->create(['names' => ['uz' => 'Bosh ofis', 'ru' => 'Главный офис'], 'addresses' => ['ru' => 'Ташкент, ул. Амира Темура, 1']]);
        CompanyLocation::factory()->hidden()->create(['names' => ['uz' => 'Yopiq ombor', 'ru' => 'Закрытый склад']]);
        $this->claude->queue[] = $this->decision('answer', 'Нужны фискальный модуль и интернет.', ['article_ids' => [$article->id]]);

        $this->group(7001, 'Что нужно для онлайн-кассы?');

        $this->assertSame(['Нужны фискальный модуль и интернет.'], $this->sentTexts(self::GROUP), 'Only the answer is sent, not the fixed lead acknowledgement.');
        Http::assertSent(fn (HttpRequest $request): bool => str_contains((string) ($request['reply_parameters'] ?? ''), '"message_id":'.$this->updateId));

        $conversation = AssistantConversation::query()->sole();
        $this->assertSame([AssistantRole::Customer, AssistantRole::Assistant], $conversation->messages->pluck('role')->all());
        $this->assertSame([['type' => 'kb_article', 'id' => $article->id]], $conversation->messages->last()->sources);
        $run = AssistantRun::query()->sole();
        $this->assertSame(AssistantRunStatus::Succeeded, $run->status);
        $this->assertSame(1200, $run->input_tokens);
        $this->assertSame(1, $article->fresh()->usage_count);
        $this->assertSame(1, Lead::query()->count(), 'The message is still lead work.');

        $system = implode("\n", array_column($this->claude->calls[0]['system'], 'text'));
        $this->assertStringContainsString('Требования к онлайн-кассе', $system);
        $this->assertStringContainsString('Главный офис', $system);
        $this->assertStringNotContainsString('Секретная наценка', $system);
        $this->assertStringNotContainsString('Не опубликовано', $system);
        $this->assertStringNotContainsString('Закрытый склад', $system);
        $this->assertStringContainsString('Что нужно для онлайн-кассы?', (string) $this->claude->calls[0]['messages'][0]['content']);
    }

    public function test_a_group_without_the_switch_keeps_the_plain_acknowledgement(): void
    {
        TelegramChat::query()->create(['chat_id' => self::GROUP, 'type' => 'supergroup', 'title' => 'Acme support', 'first_seen_at' => now()]);

        $this->group(7001, 'Что нужно для онлайн-кассы?');

        $this->assertSame([], $this->claude->calls);
        $this->assertSame([__('telegram.lead.ack', ['app' => config('crm.name')], 'ru')], $this->sentTexts(self::GROUP));
        $this->assertSame(0, AssistantConversation::query()->count());
    }

    public function test_an_employee_is_never_answered_and_pauses_the_assistant_in_the_group(): void
    {
        $chat = $this->enableGroup();
        TelegramContact::query()->create(['telegram_user_id' => 7100, 'first_name' => 'Manager', 'user_id' => User::factory()->operator()->create()->id]);

        $this->group(7100, 'Здравствуйте, я ваш менеджер, чем помочь?');
        $this->group(7001, 'Какой у вас адрес?');

        $this->assertSame([], $this->claude->calls, 'Neither the employee nor the customer right after them is sent to Claude.');
        $this->assertSame([], $this->sentTexts(self::GROUP));
        $this->assertTrue($chat->fresh()->assistant_paused_until->isFuture());
        $this->assertSame([AssistantRole::Staff, AssistantRole::Customer], AssistantMessage::query()->orderBy('id')->get()->pluck('role')->all());

        $this->travel(31)->minutes();
        $this->claude->queue[] = $this->decision('answer', 'Ташкент, ул. Амира Темура, 1.');
        $this->group(7001, 'Так какой адрес?');

        $this->assertSame(['Ташкент, ул. Амира Темура, 1.'], $this->sentTexts(self::GROUP));
        $this->assertStringContainsString('[company employee]', (string) $this->claude->calls[0]['messages'][0]['content']);
    }

    public function test_a_silent_decision_sends_nothing(): void
    {
        $this->enableGroup();
        $this->claude->queue[] = $this->decision('silent');

        $this->group(7001, 'Спасибо, Азиз!');

        $this->assertCount(1, $this->claude->calls);
        $this->assertSame([], $this->sentTexts(self::GROUP));
        $this->assertSame(AssistantRunStatus::Succeeded, AssistantRun::query()->sole()->status);
    }

    public function test_a_handoff_tells_the_customer_notifies_the_owner_and_keeps_the_bot_quiet(): void
    {
        Notification::fake();
        $sales = User::factory()->operator()->create();
        $this->enableGroup();
        $this->claude->queue[] = $this->decision('handoff', '', ['handoff_reason' => 'Клиент просит цену на 5 касс.', 'unanswered_question' => 'Сколько стоит касса?']);

        $this->group(7001, 'Сколько стоят 5 касс?');

        $this->assertSame([__('telegram.assistant.handoff', [], 'ru')], $this->sentTexts(self::GROUP));
        $conversation = AssistantConversation::query()->sole();
        $this->assertSame(AssistantConversationStatus::HandedOff, $conversation->status);
        $lead = Lead::query()->sole();
        $this->assertSame($lead->id, $conversation->lead_id);
        Notification::assertSentTo($sales, AssistantHandoff::class, fn (AssistantHandoff $notification): bool => $notification->reason === 'Клиент просит цену на 5 касс.');
        $this->assertTrue(ActivityLog::query()->where('subject_type', 'lead')->where('subject_id', $lead->id)->get()->contains(fn ($row): bool => str_contains((string) ($row->properties['text'] ?? ''), 'Клиент просит цену на 5 касс.')));
        $this->assertSame('Сколько стоит касса?', KbGap::query()->sole()->question);

        $this->group(7001, 'Алло?');
        $this->assertCount(1, $this->claude->calls, 'A handed-off conversation is not sent to Claude again.');
        $this->assertSame(AssistantRunStatus::Succeeded, AssistantRun::query()->sole()->status);
    }

    public function test_the_same_unanswered_question_is_counted_not_duplicated(): void
    {
        KbGap::query()->create(['question' => 'Сколько стоит касса?', 'locale' => 'ru']);
        $this->enableGroup();
        $this->claude->queue[] = $this->decision('handoff', '', ['unanswered_question' => 'Сколько стоит касса?']);

        $this->group(7001, 'Сколько стоит касса?');

        $this->assertSame(2, KbGap::query()->sole()->occurrences);
    }

    public function test_private_chat_asks_language_then_the_own_phone_and_answers_only_after_a_known_number(): void
    {
        Contact::factory()->create(['phone' => '+998901112233']);

        $this->direct(8001, 'Нужна касса для магазина');
        $person = TelegramContact::query()->where('telegram_user_id', 8001)->sole();
        $this->assertSame(TelegramRegistrationState::AwaitingLanguage, $person->registration_state);
        $this->assertSame([__('telegram.assistant.choose_language')], $this->sentTexts(8001), 'The language question replaces the lead acknowledgement.');
        $this->assertStringContainsString('Нужна касса', Lead::query()->sole()->need);
        $this->assertSame([], $this->claude->calls);

        $this->direct(8001, 'Русский');
        $this->assertSame(TelegramRegistrationState::AwaitingPhone, $person->fresh()->registration_state);
        $this->assertSame('ru', $person->fresh()->locale);
        Http::assertSent(fn (HttpRequest $request): bool => str_contains((string) ($request['reply_markup'] ?? ''), 'request_contact'));

        $this->direct(8001, '+998901112233');
        $this->assertFalse($person->fresh()->mayChatPrivately(), 'A typed number is not accepted.');

        $this->direct(8001, null, ['contact' => ['phone_number' => '998901112233', 'user_id' => 9999]]);
        $this->assertFalse($person->fresh()->mayChatPrivately(), 'Another person\'s contact is not accepted.');
        $this->assertContains(__('telegram.assistant.own_number', [], 'ru'), $this->sentTexts(8001));

        $this->direct(8001, null, ['contact' => ['phone_number' => '998901112233', 'user_id' => 8001]]);
        $person->refresh();
        $this->assertTrue($person->mayChatPrivately());
        $this->assertSame('+998901112233', $person->phone);
        $this->assertNotNull($person->contact_id);
        $this->assertSame([], $this->claude->calls);

        $this->claude->queue[] = $this->decision('answer', 'Для магазина нужна онлайн-касса с фискальным модулем.');
        $this->direct(8001, 'Что нужно для магазина?');

        $this->assertSame('Для магазина нужна онлайн-касса с фискальным модулем.', last($this->sentTexts(8001)));
        $this->assertNotContains(__('telegram.lead.ack_more', ['app' => config('crm.name')], 'ru'), $this->sentTexts(8001));
        $this->assertSame(1, Lead::query()->count());
    }

    public function test_an_unknown_number_is_not_registered_and_goes_to_a_manager(): void
    {
        TelegramContact::query()->create(['telegram_user_id' => 8002, 'locale' => 'ru', 'registration_state' => TelegramRegistrationState::AwaitingPhone]);

        $this->direct(8002, null, ['contact' => ['phone_number' => '+998 93 555 44 33', 'user_id' => 8002]]);

        $person = TelegramContact::query()->where('telegram_user_id', 8002)->sole();
        $this->assertFalse($person->mayChatPrivately());
        $this->assertSame('+998935554433', $person->phone);
        $this->assertSame([__('telegram.assistant.unknown_phone', [], 'ru')], $this->sentTexts(8002));
        $this->assertStringContainsString('+998935554433', Lead::query()->sole()->need);

        $this->direct(8002, 'Есть кто-нибудь?');
        $this->assertSame([], $this->claude->calls);
        $this->assertContains(__('telegram.lead.ack_more', ['app' => config('crm.name')], 'ru'), $this->sentTexts(8002), 'The person stays on the normal lead flow.');

        Contact::factory()->create(['phone' => '+998935554433']);
        $this->claude->queue[] = $this->decision('answer', 'Здравствуйте! Чем помочь?');
        $this->direct(8002, 'Здравствуйте');

        $this->assertTrue($person->fresh()->mayChatPrivately(), 'Once the number is in the CRM the next message registers the person.');
        $this->assertSame('Здравствуйте! Чем помочь?', last($this->sentTexts(8002)));
    }

    public function test_any_own_number_registers_when_a_known_number_is_not_required(): void
    {
        config(['assistant.private.require_known_phone' => false]);
        TelegramContact::query()->create(['telegram_user_id' => 8003, 'locale' => 'uz', 'registration_state' => TelegramRegistrationState::AwaitingPhone]);

        $this->direct(8003, null, ['contact' => ['phone_number' => '998977770000', 'user_id' => 8003]]);

        $this->assertTrue(TelegramContact::query()->where('telegram_user_id', 8003)->sole()->mayChatPrivately());
        $this->assertSame([__('telegram.assistant.registered', ['app' => config('crm.name')], 'uz')], $this->sentTexts(8003));
    }

    public function test_claude_can_search_the_catalog_and_prices_stay_hidden_by_default(): void
    {
        $this->registered(8004);
        Item::factory()->create(['name' => 'Thermal printer XP-80', 'sale_price_minor' => 150000000, 'sale_currency' => 'UZS']);
        Item::factory()->create(['name' => 'Old printer XP-58', 'is_active' => false]);
        $this->claude->queue[] = new ClaudeReply(text: '', stopReason: 'tool_use', toolCalls: [['id' => 'toolu_1', 'name' => 'search_products', 'input' => ['query' => 'printer']]], content: ['raw-assistant-turn'], inputTokens: 1200);
        $this->claude->queue[] = $this->decision('answer', 'Есть термопринтер XP-80.');

        $this->direct(8004, 'Какие у вас принтеры?');

        $this->assertCount(2, $this->claude->calls);
        $followUp = $this->claude->calls[1]['messages'];
        $this->assertSame(['raw-assistant-turn'], $followUp[1]['content']);
        $result = (string) $followUp[2]['content'][0]['content'];
        $this->assertSame('toolu_1', $followUp[2]['content'][0]['toolUseID']);
        $this->assertStringContainsString('Thermal printer XP-80', $result);
        $this->assertStringNotContainsString('XP-58', $result, 'Inactive items are not offered.');
        $this->assertStringNotContainsString('1500000', $result);
        $this->assertSame('Есть термопринтер XP-80.', last($this->sentTexts(8004)));
        $this->assertSame(2400, AssistantRun::query()->sole()->input_tokens, 'Token usage of every round is added up.');
    }

    public function test_an_outage_is_retried_and_ends_with_the_manager_fallback(): void
    {
        $this->registered(8005);
        $this->claude->queue = [new AssistantException('api_529', true), new AssistantException('api_529', true), new AssistantException('api_529', true)];

        $this->direct(8005, 'Какой у вас адрес?');

        $run = AssistantRun::query()->sole();
        $this->assertSame(AssistantRunStatus::Failed, $run->status);
        $this->assertSame(3, $run->attempts);
        $this->assertSame([__('telegram.assistant.fallback', [], 'ru')], $this->sentTexts(8005));
    }

    public function test_an_unusable_answer_fails_the_run_without_sending_it(): void
    {
        $this->registered(8006);
        $this->claude->queue[] = new ClaudeReply(text: 'Sure! Here is a poem about cats.');

        $this->direct(8006, 'Напиши стих про котов');

        $this->assertSame(AssistantRunStatus::Failed, AssistantRun::query()->sole()->status);
        $this->assertSame([__('telegram.assistant.fallback', [], 'ru')], $this->sentTexts(8006));
    }

    public function test_without_an_api_key_the_bot_behaves_as_before(): void
    {
        $this->claude->on = false;

        $this->direct(8007, 'Нужна касса');

        $this->assertSame([__('telegram.lead.ack', ['app' => config('crm.name')], 'ru')], $this->sentTexts(8007));
        $this->assertSame(TelegramRegistrationState::None, TelegramContact::query()->where('telegram_user_id', 8007)->sole()->registration_state);
        $this->assertSame(0, AssistantRun::query()->count());
    }
}

/**
 * Claude replaced by a script: each call takes the next queued reply (or throws the queued error).
 */
class ScriptedClaude extends ClaudeClient
{
    public bool $on = true;

    /** @var list<ClaudeReply|Throwable> */
    public array $queue = [];

    /** @var list<array{system: list<array<string, mixed>>, messages: list<array<string, mixed>>, tools: list<array<string, mixed>>}> */
    public array $calls = [];

    public function configured(): bool
    {
        return $this->on;
    }

    public function model(): string
    {
        return 'claude-test';
    }

    public function send(array $system, array $messages, array $tools = [], ?array $schema = null, array $options = []): ClaudeReply
    {
        $this->calls[] = ['system' => $system, 'messages' => $messages, 'tools' => $tools];
        $next = array_shift($this->queue);

        if ($next instanceof Throwable) {
            throw $next;
        }

        return $next ?? throw new RuntimeException('No scripted Claude reply left.');
    }
}
