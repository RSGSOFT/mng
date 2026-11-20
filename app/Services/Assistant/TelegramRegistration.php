<?php

namespace App\Services\Assistant;

use App\Enums\Locale;
use App\Enums\TelegramRegistrationState;
use App\Models\Contact;
use App\Models\Lead;
use App\Models\Partner;
use App\Models\TelegramContact;
use App\Models\User;
use App\Services\Telegram\Exceptions\TelegramException;
use App\Services\Telegram\TelegramClient;

/**
 * Registration of a person who writes to the bot in a private chat, before the assistant talks
 * to them: 1) the language (buttons), 2) their own phone number, shared with Telegram's contact
 * button so Telegram guarantees it belongs to the account. With `assistant.private.require_known_phone`
 * the number must be known in the CRM (a customer contact, a customer or a lead; a linked portal
 * user counts as known); other people are told that a manager will contact them and stay on the
 * normal lead flow. A typed number is never accepted.
 */
class TelegramRegistration
{
    public function __construct(protected TelegramClient $client) {}

    /**
     * Handles one private message of a person who is not a staff user. Outcomes:
     * pass = nothing to do here (registered, or an unknown number: the normal lead flow);
     * prompted = the current step was asked (again), the text was not a registration answer;
     * consumed = the message was a registration answer;
     * registered = the earlier shared number is known now, the person is registered;
     * unknown_phone = the number was shared but is not known in the CRM.
     *
     * @param  array<string, mixed>  $message
     * @return 'pass'|'prompted'|'consumed'|'registered'|'unknown_phone'
     */
    public function handle(TelegramContact $person, array $message, ?User $linkedUser = null): string
    {
        if ($person->mayChatPrivately() || $person->assistant_blocked_at !== null) {
            return 'pass';
        }

        $chatId = (int) data_get($message, 'chat.id');
        $text = trim((string) ($message['text'] ?? ''));

        if ($person->registration_state === TelegramRegistrationState::AwaitingLanguage && ($locale = $this->chosenLanguage($text)) !== null) {
            $person->forceFill(['locale' => $locale->value, 'registration_state' => TelegramRegistrationState::AwaitingPhone])->save();
            $this->askPhone($chatId, $locale->value);

            return 'consumed';
        }

        if ($person->registration_state === TelegramRegistrationState::AwaitingPhone) {
            return $this->phoneStep($person, $chatId, $message, $linkedUser);
        }

        $person->forceFill(['registration_state' => TelegramRegistrationState::AwaitingLanguage])->save();
        $this->send($chatId, __('telegram.assistant.choose_language'), [
            'keyboard' => [array_map(fn (Locale $locale): array => ['text' => $locale->label()], Locale::available())],
            'resize_keyboard' => true,
            'one_time_keyboard' => true,
        ]);

        return 'prompted';
    }

    /**
     * @param  array<string, mixed>  $message
     * @return 'pass'|'prompted'|'consumed'|'registered'|'unknown_phone'
     */
    protected function phoneStep(TelegramContact $person, int $chatId, array $message, ?User $linkedUser): string
    {
        $locale = $this->locale($person);

        // The number was shared earlier but was not known then: it may have been added to the CRM since.
        if ($person->phone_verified_at !== null && ! isset($message['contact'])) {
            if ($this->known((string) $person->phone, $linkedUser)['known']) {
                $this->complete($person, (string) $person->phone, $linkedUser);

                return 'registered';
            }

            return 'pass';
        }

        if (! isset($message['contact'])) {
            $this->askPhone($chatId, $locale);

            return 'prompted';
        }

        $contact = (array) $message['contact'];
        $digits = (string) preg_replace('/\D/', '', (string) ($contact['phone_number'] ?? ''));

        // Only the person's own number: Telegram sets contact.user_id to the owner of the number.
        if ((int) ($contact['user_id'] ?? 0) !== $person->telegram_user_id || strlen($digits) < 9) {
            $this->send($chatId, __('telegram.assistant.own_number', [], $locale), $this->phoneKeyboard($locale));

            return 'consumed';
        }

        $phone = mb_substr('+'.$digits, 0, 20);
        $person->forceFill(['phone' => $phone, 'phone_verified_at' => now()])->save();

        if (! AssistantSettings::requireKnownPhone() || $this->known($phone, $linkedUser)['known']) {
            $this->complete($person, $phone, $linkedUser);
            $this->send($chatId, __('telegram.assistant.registered', ['app' => (string) config('crm.name')], $locale), ['remove_keyboard' => true]);

            return 'consumed';
        }

        $this->send($chatId, __('telegram.assistant.unknown_phone', [], $locale), ['remove_keyboard' => true]);

        return 'unknown_phone';
    }

    protected function complete(TelegramContact $person, string $phone, ?User $linkedUser): void
    {
        $person->forceFill([
            'registration_state' => TelegramRegistrationState::Registered,
            'registered_at' => now(),
            'contact_id' => $person->contact_id ?? $this->known($phone, $linkedUser)['contact_id'],
        ])->save();
    }

    /**
     * Is the number in the CRM: a customer contact, a customer (partner) or a lead. A linked,
     * active portal user is known by their account.
     *
     * @return array{known: bool, contact_id: int|null}
     */
    protected function known(string $phone, ?User $linkedUser): array
    {
        $digits = (string) preg_replace('/\D/', '', $phone);
        $candidates = ['+'.$digits, $digits];

        if (strlen($digits) === 12 && str_starts_with($digits, '998')) {
            $candidates[] = substr($digits, 3);
        }

        $contactId = Contact::query()->whereIn('phone', $candidates)->orderBy('id')->value('id');

        return [
            'known' => $contactId !== null
                || ($linkedUser !== null && $linkedUser->isPortal() && $linkedUser->is_active)
                || Partner::query()->whereIn('phone', $candidates)->exists()
                || Lead::query()->whereIn('contact_phone', $candidates)->exists(),
            'contact_id' => $contactId !== null ? (int) $contactId : null,
        ];
    }

    protected function chosenLanguage(string $text): ?Locale
    {
        $text = mb_strtolower(trim($text));

        foreach (Locale::available() as $locale) {
            if ($text === $locale->value || $text === mb_strtolower($locale->label())) {
                return $locale;
            }
        }

        return null;
    }

    protected function askPhone(int $chatId, string $locale): void
    {
        $this->send($chatId, __('telegram.assistant.share_phone_prompt', [], $locale), $this->phoneKeyboard($locale));
    }

    /**
     * @return array<string, mixed>
     */
    protected function phoneKeyboard(string $locale): array
    {
        return ['keyboard' => [[['text' => __('telegram.share_phone', [], $locale), 'request_contact' => true]]], 'resize_keyboard' => true, 'one_time_keyboard' => true];
    }

    protected function locale(TelegramContact $person): string
    {
        return (Locale::fromAvailable($person->locale) ?? Locale::fromAvailable(mb_strtolower(substr((string) $person->language_code, 0, 2))) ?? Locale::default())->value;
    }

    /**
     * @param  array<string, mixed>|null  $keyboard
     */
    protected function send(int $chatId, string $text, ?array $keyboard = null): void
    {
        try {
            $this->client->sendMessage($chatId, e($text), $keyboard);
        } catch (TelegramException) {
            // The person blocked the bot or Telegram is down; the client has logged and alerted.
        }
    }
}
