<?php

namespace Tests\Feature\Telegram;

use App\Enums\TelegramChatPurpose;
use App\Enums\TelegramChatType;
use App\Enums\UserRole;
use App\Livewire\Telegram\ChatsIndex;
use App\Models\TelegramChat;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Telegram chats list: the assistant switch per customer group (`assistant_enabled`), refused for
 * internal notification groups, private chats and users who may not manage the chat.
 */
class ChatAssistantToggleTest extends TestCase
{
    use RefreshDatabase;

    private function chat(TelegramChatType $type = TelegramChatType::Supergroup, TelegramChatPurpose $purpose = TelegramChatPurpose::Customer): TelegramChat
    {
        return TelegramChat::query()->create(['chat_id' => $type === TelegramChatType::Private ? 70001 : -100900100, 'type' => $type, 'title' => 'Acme group', 'purpose' => $purpose, 'last_message_at' => now()]);
    }

    public function test_a_manager_switches_the_assistant_on_and_off_for_a_customer_group(): void
    {
        $manager = User::factory()->manager()->create();
        $chat = $this->chat();

        $page = Livewire::actingAs($manager)->test(ChatsIndex::class)
            ->assertSee('data-assistant="off"', false)
            ->assertSee('data-action="toggle-assistant"', false)
            ->call('toggleAssistant', $chat->id)
            ->assertSee('data-assistant="on"', false);

        $this->assertTrue($chat->refresh()->assistant_enabled);
        $this->assertDatabaseHas('activity_log', ['subject_type' => $chat->getMorphClass(), 'subject_id' => $chat->id, 'causer_id' => $manager->id, 'event' => 'telegram_assistant_enabled']);

        $page->call('toggleAssistant', $chat->id)->assertSee('data-assistant="off"', false);

        $this->assertFalse($chat->refresh()->assistant_enabled);
        $this->assertDatabaseHas('activity_log', ['subject_id' => $chat->id, 'event' => 'telegram_assistant_disabled']);
    }

    public function test_the_assistant_cannot_be_switched_on_in_an_internal_notification_group(): void
    {
        $chat = $this->chat(purpose: TelegramChatPurpose::InternalNotifications);

        Livewire::actingAs(User::factory()->manager()->create())->test(ChatsIndex::class)
            ->assertDontSee('data-action="toggle-assistant"', false)
            ->call('toggleAssistant', $chat->id)
            ->assertForbidden();

        $this->assertFalse($chat->refresh()->assistant_enabled);
        $this->assertDatabaseMissing('activity_log', ['event' => 'telegram_assistant_enabled']);
    }

    public function test_the_assistant_cannot_be_switched_on_in_a_private_chat(): void
    {
        $chat = $this->chat(TelegramChatType::Private);

        Livewire::actingAs(User::factory()->manager()->create())->test(ChatsIndex::class)
            ->call('toggleAssistant', $chat->id)
            ->assertForbidden();

        $this->assertFalse($chat->refresh()->assistant_enabled);
    }

    /** With both roles a person has the rights of both. */
    public function test_an_admin_who_is_also_a_manager_switches_the_assistant_like_a_manager(): void
    {
        $chat = $this->chat();

        Livewire::actingAs(User::factory()->roles(UserRole::Admin, UserRole::Manager)->create())->test(ChatsIndex::class)
            ->assertSee('Acme group')
            ->assertSee('data-assistant="off"', false)
            ->assertSee('data-action="toggle-assistant"', false)
            ->call('toggleAssistant', $chat->id)
            ->assertSee('data-assistant="on"', false);

        $this->assertTrue($chat->refresh()->assistant_enabled);
    }

    public function test_a_user_without_lead_rights_cannot_switch_it(): void
    {
        $chat = $this->chat();

        Livewire::actingAs(User::factory()->financist()->create())->test(ChatsIndex::class)
            ->assertForbidden();

        $this->assertFalse($chat->refresh()->assistant_enabled);
    }
}
